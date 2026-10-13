<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Contracts\Inventory\InventorySkuShopifySyncContract;

final class InventoryCheckApplyService
{
    public function __construct(
        private readonly EmployeeInventoryCountService $inventoryCounts,
        private readonly InventorySkuShopifySyncContract $shopifySync,
    ) {}

    /**
     * @param  array<int, int>|null  $lineIds
     * @return array{
     *   applied: int,
     *   skipped: int,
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
    ): array {
        $eligibleSkus = $this->inventoryCounts->listEligibleApplySkus(
            $sessionUuid,
            $lineIds,
            $applyQuantity,
            $applyName,
        );

        $pull = null;
        if ($pullShopify && $eligibleSkus !== []) {
            $pull = $this->shopifySync->pullSkus($eligibleSkus, $progressToken);
        }

        $apply = $this->inventoryCounts->applySessionQuantities(
            $sessionUuid,
            $lineIds,
            $applyQuantity,
            $applyName,
            $applyQuantityMode,
        );

        $affectedSkus = is_array($apply['affected_skus'] ?? null) ? $apply['affected_skus'] : [];
        $push = null;
        if ($pushShopify && $affectedSkus !== []) {
            $push = $this->shopifySync->pushSkus($affectedSkus, $progressToken);
        }

        return [
            'applied' => (int) ($apply['applied'] ?? 0),
            'skipped' => (int) ($apply['skipped'] ?? 0),
            'affected_skus' => $affectedSkus,
            'session' => is_array($apply['session'] ?? null) ? $apply['session'] : [],
            'shopify' => [
                'pull' => $pull,
                'push' => $push,
            ],
        ];
    }
}
