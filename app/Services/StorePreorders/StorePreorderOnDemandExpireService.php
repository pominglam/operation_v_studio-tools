<?php

declare(strict_types=1);

namespace App\Services\StorePreorders;

use App\DAL\StorePreorders\StorePreorderRepository;
use App\DTOs\StorePreorders\StorePreorderOnDemandExpireResult;
use App\Models\PlamodInstockItem;
use App\Models\StorePreorder;
use App\Services\StorePreorders\Exceptions\StorePreorderCloseException;
use App\Support\StorePreorders\StorePreorderCloseMode;
use Illuminate\Support\Carbon;

final class StorePreorderOnDemandExpireService
{
    public function __construct(
        private readonly StorePreorderRepository $offers,
        private readonly StorePreorderCloseService $close,
        private readonly StorePreorderShopifyShelfPushService $shopify,
    ) {}

    public function reconcileAfterFullInstockSync(?string $onYmd = null): StorePreorderOnDemandExpireResult
    {
        $today = $this->torontoDay($onYmd);
        $offers = $this->offers->listOpenUntilSold();
        if ($offers->isEmpty()) {
            return new StorePreorderOnDemandExpireResult(0, 0, 0, 0, 0, 0, []);
        }

        $present = $this->presentSkus($offers);
        $toClose = $this->markPresence($offers, $present, $today);
        if ($toClose === []) {
            return new StorePreorderOnDemandExpireResult(
                $offers->count(),
                count($present),
                $offers->count() - count($present),
                0,
                0,
                0,
                [],
            );
        }

        return $this->closeMissing($offers->count(), $present, $toClose);
    }

    /**
     * @param  \Illuminate\Support\Collection<int, StorePreorder>  $offers
     * @return array<string, true>
     */
    private function presentSkus($offers): array
    {
        $skus = $offers
            ->map(static fn (StorePreorder $offer): string => trim((string) $offer->plamod_sku))
            ->filter(static fn (string $sku): bool => $sku !== '')
            ->unique()
            ->values()
            ->all();
        if ($skus === []) {
            return [];
        }

        $present = [];
        foreach (PlamodInstockItem::query()->whereIn('sku', $skus)->pluck('sku') as $sku) {
            $present[trim((string) $sku)] = true;
        }

        return $present;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, StorePreorder>  $offers
     * @param  array<string, true>  $present
     * @return list<StorePreorder>
     */
    private function markPresence($offers, array $present, string $today): array
    {
        $toClose = [];
        foreach ($offers as $offer) {
            if (! $offer instanceof StorePreorder) {
                continue;
            }
            $checked = $offer->on_demand_checked_on?->toDateString();
            if ($checked === $today) {
                continue;
            }
            $sku = trim((string) $offer->plamod_sku);
            if (isset($present[$sku])) {
                $this->offers->update($offer, [
                    'on_demand_missing_count' => 0,
                    'on_demand_checked_on' => $today,
                ]);

                continue;
            }

            $misses = ((int) $offer->on_demand_missing_count) + 1;
            $this->offers->update($offer, [
                'on_demand_missing_count' => $misses,
                'on_demand_checked_on' => $today,
            ]);
            if ($misses >= StorePreorderCloseMode::ON_DEMAND_MISS_LIMIT) {
                $toClose[] = $offer->fresh() ?? $offer;
            }
        }

        return $toClose;
    }

    /**
     * @param  array<string, true>  $present
     * @param  list<StorePreorder>  $toClose
     */
    private function closeMissing(int $checked, array $present, array $toClose): StorePreorderOnDemandExpireResult
    {
        $uuids = [];
        foreach ($toClose as $offer) {
            $uuid = trim((string) $offer->uuid);
            if ($uuid !== '') {
                $uuids[] = $uuid;
            }
        }
        $push = $this->pushWhileStillOpen($uuids);
        $closed = 0;
        $errors = $push['errors'];
        foreach ($toClose as $offer) {
            try {
                $this->close->close((string) $offer->uuid);
                $closed++;
            } catch (StorePreorderCloseException $exception) {
                $errors[] = [
                    'sku' => trim((string) ($offer->product?->sku ?? $offer->plamod_sku)),
                    'message' => $exception->getMessage(),
                ];
            }
        }

        return new StorePreorderOnDemandExpireResult(
            $checked,
            count($present),
            $checked - count($present),
            $closed,
            $push['pushed'],
            $push['failed'],
            $errors,
        );
    }

    /**
     * @param  list<string>  $uuids
     * @return array{pushed: int, failed: int, errors: list<array{sku: string, message: string}>}
     */
    private function pushWhileStillOpen(array $uuids): array
    {
        if ($uuids === []) {
            return ['pushed' => 0, 'failed' => 0, 'errors' => []];
        }

        try {
            $result = $this->shopify->pushOpenBeforeClose($uuids);
        } catch (\Throwable $exception) {
            return [
                'pushed' => 0,
                'failed' => count($uuids),
                'errors' => [['sku' => '', 'message' => $exception->getMessage()]],
            ];
        }

        return [
            'pushed' => $result->pushed,
            'failed' => $result->failed,
            'errors' => $result->errors,
        ];
    }

    private function torontoDay(?string $onYmd): string
    {
        $trimmed = substr(trim((string) $onYmd), 0, 10);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed) === 1) {
            return $trimmed;
        }

        return Carbon::now('America/Toronto')->toDateString();
    }
}
