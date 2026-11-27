<?php

declare(strict_types=1);

namespace App\Services\PurchaseOrders;

use App\Contracts\Inventory\InventorySkuShopifySyncContract;
use App\DAL\PurchaseOrders\PurchaseOrderRepository;
use App\DTOs\Shopify\ShopifyProductPushOptionsDTO;
use App\Models\Product;
use App\Models\PurchaseOrderItem;
use App\Services\PurchaseOrders\Exceptions\PurchaseOrderOpenStorePreordersRequireConfirmException;
use App\Services\Shopify\Admin\Write\ShopifyProductPushBySkusService;
use App\Services\StorePreorders\StorePreorderGraduateReceivedProductsService;
use App\Support\Products\ProductHoldQty;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class PurchaseOrderApplyReceivedToAvailableService
{
    public function __construct(
        private readonly PurchaseOrderRepository $purchaseOrders,
        private readonly PurchaseOrderWorkflowPrepareInventoryService $prepareInventory,
        private readonly InventorySkuShopifySyncContract $shopifySync,
        private readonly PurchaseOrderProductScopeService $productScope,
        private readonly StorePreorderGraduateReceivedProductsService $graduateStorePreorders,
        private readonly PurchaseOrderOpenStorePreorderOffersService $openStorePreorders,
        private readonly ShopifyProductPushBySkusService $productPush,
    ) {}

    /**
     * @return array{
     *   products_updated:int,
     *   total_added:int,
     *   total_damaged:int,
     *   total_already_applied:int,
     *   lines_considered:int,
     *   lines_newly_applied:int,
     *   lines_already_fully_applied:int,
     *   skipped_missing_product_id:int,
     *   skipped_non_positive_qty:int,
     *   affected_skus:list<string>,
     *   store_preorders_closed:int,
     *   shopify: array{pull: array<string, mixed>|null, push: array<string, mixed>|null, retail_listing: array<string, mixed>|null}
     * }
     */
    public function apply(
        string $purchaseOrderUuid,
        bool $pullShopify = false,
        bool $pushShopify = false,
        ?string $progressToken = null,
        bool $closeOpenStorePreorders = false,
    ): array {
        $this->prepareInventory->validateReceivedQuantities($purchaseOrderUuid);
        $this->assertOpenStorePreordersConfirmed($purchaseOrderUuid, $closeOpenStorePreorders);

        $poSkus = $this->listUniqueSkusForPurchaseOrder($purchaseOrderUuid);
        $pull = null;
        if ($pullShopify && $poSkus !== []) {
            $pull = $this->shopifySync->pullSkus($poSkus, $progressToken);
        }

        $result = DB::transaction(function () use ($purchaseOrderUuid): array {
            $po = $this->purchaseOrders->findByUuidOrFail($purchaseOrderUuid, true);
            $items = $this->purchaseOrders->itemsForPurchaseOrderId((int) $po->id, true);
            $plan = $this->buildApplicationPlan($items);
            $applied = $this->applyPlan($plan['by_product_id']);

            return [...$plan['summary'], ...$applied];
        });

        $closedSkus = [];
        $storePreordersClosed = 0;
        if ($closeOpenStorePreorders) {
            $closeResult = $this->openStorePreorders->closeOpenPreservingQty($purchaseOrderUuid);
            $storePreordersClosed = (int) ($closeResult['closed'] ?? 0);
            $closedSkus = is_array($closeResult['skus'] ?? null) ? $closeResult['skus'] : [];
        }

        $this->graduateStorePreordersAfterApply($purchaseOrderUuid);
        $retailListing = $this->retailPushClosedStorePreorders($closedSkus);
        $affectedSkus = is_array($result['affected_skus'] ?? null) ? $result['affected_skus'] : [];
        $push = $this->maybePushInventory(
            $purchaseOrderUuid,
            $pushShopify,
            $pullShopify,
            $affectedSkus,
            $progressToken,
        );

        return [
            ...$result,
            'store_preorders_closed' => $storePreordersClosed,
            'shopify' => [
                'pull' => $pull,
                'push' => $push,
                'retail_listing' => $retailListing,
            ],
        ];
    }

    /**
     * @param  list<string>  $affectedSkus
     * @return array<string, mixed>|null
     */
    private function maybePushInventory(
        string $purchaseOrderUuid,
        bool $pushShopify,
        bool $pullShopify,
        array $affectedSkus,
        ?string $progressToken,
    ): ?array {
        if (! $pushShopify || $affectedSkus === []) {
            return null;
        }

        $sellableBySku = $this->sellableQuantitiesBySku($affectedSkus);
        Log::channel('shopify')->info('shopify.write.inventory_push.triggered', [
            'trigger' => 'po_apply_received',
            'purchase_order_uuid' => $purchaseOrderUuid,
            'pull_shopify' => $pullShopify,
            'lines' => $sellableBySku,
        ]);
        $push = $this->shopifySync->pushSkus($affectedSkus, $progressToken);
        Log::channel('shopify')->info('shopify.write.inventory_push.finished', [
            'trigger' => 'po_apply_received',
            'purchase_order_uuid' => $purchaseOrderUuid,
            'pushed' => (int) ($push['pushed'] ?? 0),
            'failed' => (int) ($push['failed'] ?? 0),
            'missing_mirror' => (int) ($push['missing_mirror'] ?? 0),
        ]);

        return $push;
    }

    private function assertOpenStorePreordersConfirmed(
        string $purchaseOrderUuid,
        bool $closeOpenStorePreorders,
    ): void {
        $open = $this->openStorePreorders->listOpenForPurchaseOrder($purchaseOrderUuid);
        if ($open === []) {
            return;
        }
        if ($closeOpenStorePreorders) {
            return;
        }

        throw new PurchaseOrderOpenStorePreordersRequireConfirmException($open);
    }

    /**
     * @param  list<string>  $skus
     * @return array<string, mixed>|null
     */
    private function retailPushClosedStorePreorders(array $skus): ?array
    {
        if ($skus === []) {
            return null;
        }

        $rows = $this->productPush->push($skus, new ShopifyProductPushOptionsDTO(
            info: true,
            images: false,
            quantities: false,
            price: true,
            publishStatus: false,
            salesChannels: false,
        ));

        return ['skus' => $skus, 'rows' => $rows];
    }

    private function graduateStorePreordersAfterApply(string $purchaseOrderUuid): void
    {
        $result = $this->graduateStorePreorders->graduateByProductIds(
            $this->productScope->productIdsForPo($purchaseOrderUuid),
        );

        if (($result['untagged'] ?? 0) > 0 || ($result['failed'] ?? 0) > 0) {
            Log::channel('shopify')->info('store_preorder.graduate_on_po_apply_received', [
                'purchase_order_uuid' => $purchaseOrderUuid,
                'untagged' => (int) ($result['untagged'] ?? 0),
                'skipped' => (int) ($result['skipped'] ?? 0),
                'failed' => (int) ($result['failed'] ?? 0),
                'failures' => $result['failures'] ?? [],
            ]);
        }
    }

    /**
     * @return list<string>
     */
    private function listUniqueSkusForPurchaseOrder(string $purchaseOrderUuid): array
    {
        $po = $this->purchaseOrders->findByUuidOrFail($purchaseOrderUuid);
        /** @var Collection<int, PurchaseOrderItem> $items */
        $items = $this->purchaseOrders->itemsForPurchaseOrderId((int) $po->id);
        $skus = [];
        foreach ($items as $item) {
            $sku = trim((string) $item->sku);
            if ($sku !== '') {
                $skus[] = $sku;
            }
        }

        return array_values(array_unique($skus));
    }

    /**
     * @param  \Illuminate\Support\Collection<int, \App\Models\PurchaseOrderItem>  $items
     * @return array{
     *   by_product_id:array<int, list<array{item:\App\Models\PurchaseOrderItem, delta:int}>>,
     *   summary:array<string, int>
     * }
     */
    private function buildApplicationPlan(\Illuminate\Support\Collection $items): array
    {
        $byProductId = [];
        $summary = [
            'total_damaged' => 0,
            'total_already_applied' => 0,
            'lines_considered' => count($items),
            'lines_newly_applied' => 0,
            'lines_already_fully_applied' => 0,
            'skipped_missing_product_id' => 0,
            'skipped_non_positive_qty' => 0,
        ];

        foreach ($items as $item) {
            $received = (int) ($item->qty_received ?? 0);
            $damaged = (int) ($item->qty_damaged ?? 0);
            $alreadyApplied = (int) ($item->qty_applied_to_inventory ?? 0);
            $sellable = max(0, $received - $damaged);
            $delta = max(0, $sellable - $alreadyApplied);
            $productId = (int) ($item->product_id ?? 0);
            $summary['total_damaged'] += $damaged;
            $summary['total_already_applied'] += $alreadyApplied;

            if ($productId <= 0) {
                $summary['skipped_missing_product_id']++;
            } elseif ($sellable <= 0) {
                $summary['skipped_non_positive_qty']++;
            } elseif ($delta <= 0) {
                $summary['lines_already_fully_applied']++;
            } else {
                $byProductId[$productId][] = ['item' => $item, 'delta' => $delta];
                $summary['lines_newly_applied']++;
            }
        }

        return ['by_product_id' => $byProductId, 'summary' => $summary];
    }

    /**
     * @param  array<int, list<array{item:\App\Models\PurchaseOrderItem, delta:int}>>  $byProductId
     * @return array{products_updated:int, total_added:int, affected_skus:list<string>}
     */
    private function applyPlan(array $byProductId): array
    {
        $productsUpdated = 0;
        $totalAdded = 0;
        $affectedSkus = [];

        foreach ($byProductId as $productId => $linePlans) {
            /** @var Product|null $product */
            $product = Product::query()->lockForUpdate()->find($productId);
            if ($product === null) {
                continue;
            }

            $productDelta = array_sum(array_column($linePlans, 'delta'));
            $product->available_qty = (int) ($product->available_qty ?? 0) + $productDelta;
            $product->save();

            foreach ($linePlans as $linePlan) {
                $item = $linePlan['item'];
                $item->qty_applied_to_inventory =
                    (int) ($item->qty_applied_to_inventory ?? 0) + $linePlan['delta'];
                $this->purchaseOrders->saveItem($item);
            }

            $sku = trim((string) $product->sku);
            if ($sku !== '') {
                $affectedSkus[] = $sku;
            }

            $productsUpdated++;
            $totalAdded += $productDelta;
        }

        return [
            'products_updated' => $productsUpdated,
            'total_added' => $totalAdded,
            'affected_skus' => array_values(array_unique($affectedSkus)),
        ];
    }

    /**
     * @param  list<string>  $skus
     * @return list<array{sku: string, sellable_qty: int}>
     */
    private function sellableQuantitiesBySku(array $skus): array
    {
        $normalized = array_values(array_unique(array_filter(
            array_map(static fn (string $sku): string => strtoupper(trim($sku)), $skus),
            static fn (string $sku): bool => $sku !== '',
        )));
        if ($normalized === []) {
            return [];
        }

        $rows = [];
        foreach (Product::query()->whereIn('sku', $normalized)->get() as $product) {
            if (! $product instanceof Product) {
                continue;
            }
            $rows[] = [
                'sku' => (string) $product->sku,
                'sellable_qty' => ProductHoldQty::sellableForProduct($product),
            ];
        }

        return $rows;
    }
}
