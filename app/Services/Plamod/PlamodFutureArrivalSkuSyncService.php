<?php

declare(strict_types=1);

namespace App\Services\Plamod;

use App\Models\PlamodFutureArrivalSku;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class PlamodFutureArrivalSkuSyncService
{
    /**
     * Replace current Future Arrivals SKU membership with this check's scrape.
     *
     * @param  list<array{batch_key: string, offer_id: string|null, skus: list<string>}>  $batchSkuRows
     * @return array{sku_count: int, batch_count: int}
     */
    public function replaceMembership(array $batchSkuRows, Carbon $seenAt): array
    {
        $rows = [];
        $seenSkus = [];

        foreach ($batchSkuRows as $batch) {
            $batchKey = trim((string) ($batch['batch_key'] ?? ''));
            if ($batchKey === '') {
                continue;
            }
            $offerId = isset($batch['offer_id']) && trim((string) $batch['offer_id']) !== ''
                ? trim((string) $batch['offer_id'])
                : null;
            foreach ($batch['skus'] ?? [] as $rawSku) {
                $sku = trim((string) $rawSku);
                if ($sku === '') {
                    continue;
                }
                $dedupe = $sku.'|'.$batchKey;
                if (isset($seenSkus[$dedupe])) {
                    continue;
                }
                $seenSkus[$dedupe] = true;
                $rows[] = [
                    'sku' => $sku,
                    'batch_key' => $batchKey,
                    'offer_id' => $offerId,
                    'last_seen_at' => $seenAt,
                    'created_at' => $seenAt,
                    'updated_at' => $seenAt,
                ];
            }
        }

        DB::transaction(function () use ($rows): void {
            PlamodFutureArrivalSku::query()->delete();
            foreach (array_chunk($rows, 200) as $chunk) {
                PlamodFutureArrivalSku::query()->insert($chunk);
            }
        });

        return [
            'sku_count' => count($rows),
            'batch_count' => count($batchSkuRows),
        ];
    }

    /**
     * @return array<string, true>
     */
    public function activeSkuSet(): array
    {
        $set = [];
        foreach (PlamodFutureArrivalSku::query()->pluck('sku') as $sku) {
            $set[(string) $sku] = true;
        }

        return $set;
    }
}
