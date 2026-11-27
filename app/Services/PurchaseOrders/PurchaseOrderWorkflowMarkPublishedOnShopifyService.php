<?php

declare(strict_types=1);

namespace App\Services\PurchaseOrders;

use App\Services\Products\ProductBulkUpdateService;
use App\Services\StorePreorders\StorePreorderGraduateReceivedProductsService;

/**
 * Sets published_on_shopify on all PO products, and graduates closed+received
 * store-preorder shells off sp:store-preorder so in-stock qty is purchasable.
 */
final class PurchaseOrderWorkflowMarkPublishedOnShopifyService
{
    public function __construct(
        private readonly PurchaseOrderProductScopeService $scope,
        private readonly ProductBulkUpdateService $bulkUpdate,
        private readonly StorePreorderGraduateReceivedProductsService $graduateStorePreorders,
    ) {}

    /**
     * @return array{
     *     updated: int,
     *     store_preorders_untagged: int,
     *     store_preorders_skipped: int,
     *     store_preorders_failed: int,
     *     store_preorders_failures: list<string>
     * }
     */
    public function markForPo(string $purchaseOrderUuid): array
    {
        $uuids = $this->scope->productUuidsForPo($purchaseOrderUuid, false);
        if ($uuids === []) {
            return [
                'updated' => 0,
                'store_preorders_untagged' => 0,
                'store_preorders_skipped' => 0,
                'store_preorders_failed' => 0,
                'store_preorders_failures' => [],
            ];
        }

        $updated = $this->bulkUpdate->updateByUuids($uuids, [
            'published_on_shopify' => true,
        ]);

        $graduation = $this->graduateStorePreorders->graduateByProductIds(
            $this->scope->productIdsForPo($purchaseOrderUuid),
        );

        return [
            'updated' => $updated,
            'store_preorders_untagged' => $graduation['untagged'],
            'store_preorders_skipped' => $graduation['skipped'],
            'store_preorders_failed' => $graduation['failed'],
            'store_preorders_failures' => $graduation['failures'],
        ];
    }
}
