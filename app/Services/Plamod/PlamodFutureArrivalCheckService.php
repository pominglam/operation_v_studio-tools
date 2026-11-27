<?php

declare(strict_types=1);

namespace App\Services\Plamod;

use App\DTOs\Plamod\PlamodFutureArrivalCheckResult;
use App\Models\PlamodFutureArrivalBatch;
use App\Services\Products\Http\PlamodScraper;
use App\Support\Plamod\PlamodFutureArrivalBatchKey;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

final class PlamodFutureArrivalCheckService
{
    public function __construct(
        private readonly PlamodScraper $scraper,
        private readonly PlamodFutureArrivalNotifyService $notify,
        private readonly PlamodInstockDispatchService $instockDispatch,
        private readonly PlamodScraperHealthService $health,
        private readonly PlamodFutureArrivalSkuSyncService $skuSync,
    ) {}

    public function runScheduledCheck(): PlamodFutureArrivalCheckResult
    {
        $ready = $this->health->assertFutureArrivalsReady();
        if (($ready['ok'] ?? false) !== true) {
            return new PlamodFutureArrivalCheckResult(
                0,
                0,
                0,
                false,
                [],
                [(string) ($ready['error_message'] ?? 'Plamod scraper is not ready for future arrivals.')],
            );
        }

        $payload = $this->scraper->listFutureArrivals();
        if (($payload['ok'] ?? false) !== true) {
            $message = (string) ($payload['error_message'] ?? 'Plamod future arrivals list failed');

            return new PlamodFutureArrivalCheckResult(0, 0, 0, false, [], [$message]);
        }

        /** @var list<array<string, mixed>> $rows */
        $rows = is_array($payload['batches'] ?? null) ? $payload['batches'] : [];
        $now = Carbon::now();
        /** @var Collection<int, PlamodFutureArrivalBatch> $newForNotify */
        $newForNotify = collect();
        $errors = [];
        /** @var list<array{batch_key: string, offer_id: string|null, skus: list<string>}> $skuBatches */
        $skuBatches = [];

        foreach ($rows as $row) {
            $processed = $this->upsertBatchRow($row, $now);
            if ($processed['error'] !== null) {
                $errors[] = $processed['error'];

                continue;
            }
            if ($processed['batch'] instanceof PlamodFutureArrivalBatch) {
                $skuBatches[] = [
                    'batch_key' => $processed['batch']->batch_key,
                    'offer_id' => $processed['batch']->offer_id,
                    'skus' => $this->normalizeSkus($row['skus'] ?? null),
                ];
                if ($processed['is_new']) {
                    $newForNotify->push($processed['batch']);
                }
            }
        }

        $skuSyncResult = $this->skuSync->replaceMembership($skuBatches, $now);
        Log::info('plamod_future_arrivals.sku_membership_synced', $skuSyncResult);

        $notified = 0;
        $refreshQueued = false;
        if ($newForNotify->isNotEmpty()) {
            if ($this->notify->notifyNewBatches($newForNotify)) {
                $notified = $newForNotify->count();
                $this->markNotified($newForNotify, $now);
            }

            $dispatch = $this->instockDispatch->dispatch(skipIfActive: true);
            $refreshQueued = ($dispatch['ok'] ?? false) === true;
            if (! $refreshQueued && ($dispatch['skipped'] ?? false) !== true) {
                $errors[] = (string) ($dispatch['error_message'] ?? 'Failed to queue in-stock refresh');
            }

            Log::info('plamod_future_arrivals.new_batches', [
                'count' => $newForNotify->count(),
                'bandai' => $newForNotify->where('is_bandai_hobby', true)->count(),
                'refresh_queued' => $refreshQueued,
                'keys' => $newForNotify->pluck('batch_key')->values()->all(),
            ]);
        }

        return new PlamodFutureArrivalCheckResult(
            count($rows),
            $newForNotify->count(),
            $notified,
            $refreshQueued,
            $newForNotify->map(static fn (PlamodFutureArrivalBatch $b): array => [
                'batch_key' => $b->batch_key,
                'name' => $b->name,
            ])->values()->all(),
            $errors,
        );
    }

    /**
     * @return list<string>
     */
    private function normalizeSkus(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $out = [];
        $seen = [];
        foreach ($raw as $value) {
            $sku = trim((string) $value);
            if ($sku === '' || isset($seen[$sku])) {
                continue;
            }
            $seen[$sku] = true;
            $out[] = $sku;
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{batch: PlamodFutureArrivalBatch|null, is_new: bool, error: string|null}
     */
    private function upsertBatchRow(array $row, Carbon $now): array
    {
        $name = trim((string) ($row['name'] ?? ''));
        if ($name === '') {
            return ['batch' => null, 'is_new' => false, 'error' => 'Scraper returned a batch without a name'];
        }

        $offerId = isset($row['offer_id']) && trim((string) $row['offer_id']) !== ''
            ? trim((string) $row['offer_id'])
            : null;
        $arrivalDate = isset($row['arrival_date']) && trim((string) $row['arrival_date']) !== ''
            ? trim((string) $row['arrival_date'])
            : null;
        $productCount = isset($row['product_count']) && is_numeric($row['product_count'])
            ? (int) $row['product_count']
            : null;
        $sourceUrl = isset($row['url']) && trim((string) $row['url']) !== ''
            ? trim((string) $row['url'])
            : null;
        $isBandai = array_key_exists('is_bandai_hobby', $row)
            ? (bool) $row['is_bandai_hobby']
            : PlamodFutureArrivalBatchKey::isBandaiHobby($name);

        $key = PlamodFutureArrivalBatchKey::make($offerId, $name, $arrivalDate);
        $existing = PlamodFutureArrivalBatch::query()->where('batch_key', $key)->first();
        $isNew = $existing === null || $existing->notified_at === null;

        $attrs = [
            'offer_id' => $offerId,
            'name' => $name,
            'arrival_date' => $arrivalDate,
            'product_count' => $productCount,
            'is_bandai_hobby' => $isBandai,
            'source_url' => $sourceUrl,
            'last_seen_at' => $now,
        ];

        if ($existing === null) {
            $batch = PlamodFutureArrivalBatch::query()->create([
                ...$attrs,
                'batch_key' => $key,
                'first_seen_at' => $now,
            ]);
        } else {
            $existing->fill($attrs);
            $existing->save();
            $batch = $existing;
        }

        return ['batch' => $batch, 'is_new' => $isNew, 'error' => null];
    }

    /**
     * @param  Collection<int, PlamodFutureArrivalBatch>  $batches
     */
    private function markNotified(Collection $batches, Carbon $now): void
    {
        $ids = $batches->pluck('id')->filter()->values()->all();
        if ($ids === []) {
            return;
        }

        PlamodFutureArrivalBatch::query()
            ->whereIn('id', $ids)
            ->whereNull('notified_at')
            ->update(['notified_at' => $now]);
    }
}
