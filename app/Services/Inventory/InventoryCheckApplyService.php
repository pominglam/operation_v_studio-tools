<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Contracts\Inventory\InventorySkuShopifySyncContract;

final class InventoryCheckApplyService
{
    public function __construct(
        private readonly EmployeeInventoryCountService $inventoryCounts,
        private readonly InventoryCheckReconcileService $reconcile,
        private readonly InventorySkuShopifySyncContract $shopifySync,
    ) {}

    /**
     * @param  array<int, int>|null  $lineIds
     * @param  list<string>  $zeroProductIds
     * @return array{
     *   applied: int,
     *   skipped: int,
     *   zeroed: int,
     *   affected_skus: list<string>,
     *   session: array<string, mixed>,
     *   shopify: array{pull: array<string, mixed>|null, push: array<string, mixed>|null}
     * }
     */
    public function apply(
        string $sessionUuid,
        ?array $lineIds,
        bool $applyQuantity,
        bool $applyName,
        string $applyQuantityMode,
        bool $pullShopify,
        bool $pushShopify,
        ?string $progressToken,
        array $zeroProductIds = [],
    ): array {
        $mode = strtolower(trim($applyQuantityMode));
        $isReconcile = $mode === 'reconcile';
        $sessionMode = $isReconcile ? 'overwrite' : $mode;
        $zeroIds = $isReconcile && $applyQuantity ? array_values($zeroProductIds) : [];

        $eligibleSkus = $this->inventoryCounts->listEligibleApplySkus(
            $sessionUuid,
            $lineIds,
            $applyQuantity,
            $applyName,
        );
        if ($zeroIds !== []) {
            $eligibleSkus = array_values(array_unique(array_merge(
                $eligibleSkus,
                $this->reconcile->skusForProductUuids($zeroIds),
            )));
        }

        $pull = null;
        if ($pullShopify && $eligibleSkus !== []) {
            $pull = $this->shopifySync->pullSkus($eligibleSkus, $progressToken);
        }

        // Zero unscanned candidates before the session is marked applied.
        $zeroed = 0;
        $zeroSkus = [];
        if ($zeroIds !== []) {
            $zeroResult = $this->reconcile->zeroSelected($sessionUuid, $zeroIds);
            $zeroed = (int) ($zeroResult['zeroed'] ?? 0);
            $zeroSkus = is_array($zeroResult['affected_skus'] ?? null)
                ? $zeroResult['affected_skus']
                : [];
        }

        $apply = $this->inventoryCounts->applySessionQuantities(
            $sessionUuid,
            $lineIds,
            $applyQuantity,
            $applyName,
            $sessionMode,
        );

        $affectedSkus = array_values(array_unique(array_merge(
            $zeroSkus,
            is_array($apply['affected_skus'] ?? null) ? $apply['affected_skus'] : [],
        )));

        $push = null;
        if ($pushShopify && $affectedSkus !== []) {
            $push = $this->shopifySync->pushSkus($affectedSkus, $progressToken);
        }

        return [
            'applied' => (int) ($apply['applied'] ?? 0),
            'skipped' => (int) ($apply['skipped'] ?? 0),
            'zeroed' => $zeroed,
            'affected_skus' => $affectedSkus,
            'session' => is_array($apply['session'] ?? null) ? $apply['session'] : [],
            'shopify' => [
                'pull' => $pull,
                'push' => $push,
            ],
        ];
    }
}
