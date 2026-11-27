<?php

declare(strict_types=1);

namespace App\Services\Shopify\Admin\Media;

use App\DTOs\Shopify\ShopifyProductPushOptionsDTO;
use App\Services\Products\ProductsBulkPushShopifyService;
use Illuminate\Support\Facades\Cache;

final class ShopifyProductMediaRepairQueueService
{
    public const string BATCH_NAME = 'shopify_media_health_repair';

    private const string COOLDOWN_CACHE_PREFIX = 'shopify:media_health_repair:cooldown:';

    public function __construct(
        private readonly ProductsBulkPushShopifyService $bulkPush,
    ) {}

    /**
     * @param  list<string>  $productUuids
     * @return array{queued: int, batch_id: string, skipped_cooldown: int}
     */
    public function queueImagesOnlyRepair(array $productUuids, bool $ignoreCooldown = false): array
    {
        $uuids = $this->filterForRepair($productUuids, $ignoreCooldown);
        $skippedCooldown = count($productUuids) - count($uuids);
        if ($uuids === []) {
            return ['queued' => 0, 'batch_id' => '', 'skipped_cooldown' => $skippedCooldown];
        }

        $options = new ShopifyProductPushOptionsDTO(
            info: false,
            images: true,
            quantities: false,
            price: false,
            publishStatus: false,
            salesChannels: false,
        );

        $result = $this->bulkPush->pushSelected($uuids, $options);

        foreach ($uuids as $uuid) {
            $this->markCooldown($uuid);
        }

        return [
            'queued' => $result->queued,
            'batch_id' => $result->batchId,
            'skipped_cooldown' => $skippedCooldown,
        ];
    }

    /**
     * @param  list<string>  $productUuids
     * @return list<string>
     */
    public function filterForRepair(array $productUuids, bool $ignoreCooldown): array
    {
        $uuids = array_values(array_unique(array_filter(array_map('trim', $productUuids), static fn (string $v): bool => $v !== '')));
        if ($ignoreCooldown) {
            return $uuids;
        }

        $cooldownHours = (int) config('shopify.media_health.repair_cooldown_hours', 6);

        return array_values(array_filter(
            $uuids,
            fn (string $uuid): bool => ! Cache::has(self::COOLDOWN_CACHE_PREFIX.$uuid),
        ));
    }

    public function markCooldown(string $productUuid): void
    {
        $hours = (int) config('shopify.media_health.repair_cooldown_hours', 6);
        Cache::put(self::COOLDOWN_CACHE_PREFIX.$productUuid, 1, now()->addHours($hours));
    }

    /**
     * @param  list<string>  $productUuids
     * @return list<string>
     */
    public function applyHourlyCap(array $productUuids): array
    {
        return $this->applyCap($productUuids, (int) config('shopify.media_health.hourly_repair_cap', 25));
    }

    /**
     * @param  list<string>  $productUuids
     * @return list<string>
     */
    public function applyDailyCap(array $productUuids): array
    {
        return $this->applyCap($productUuids, (int) config('shopify.media_health.daily_repair_cap', 100));
    }

    /**
     * @param  list<string>  $productUuids
     * @return list<string>
     */
    private function applyCap(array $productUuids, int $cap): array
    {
        $cap = max(1, $cap);
        if (count($productUuids) <= $cap) {
            return $productUuids;
        }

        return array_slice($productUuids, 0, $cap);
    }
}
