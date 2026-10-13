<?php

declare(strict_types=1);

namespace App\Services\PurchaseOrders;

use App\DAL\PurchaseOrders\PurchaseOrderRepository;
use App\Models\Product;
use Illuminate\Support\Facades\DB;

final class PurchaseOrderApplyReceivedToAvailableService
{
    public function __construct(
        private readonly PurchaseOrderRepository $purchaseOrders,
        private readonly PurchaseOrderWorkflowPrepareInventoryService $prepareInventory,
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
     *   skipped_non_positive_qty:int
     * }
     */
    public function apply(string $purchaseOrderUuid): array
    {
        $this->prepareInventory->validateReceivedQuantities($purchaseOrderUuid);

        return DB::transaction(function () use ($purchaseOrderUuid): array {
            $po = $this->purchaseOrders->findByUuidOrFail($purchaseOrderUuid, true);
            $items = $this->purchaseOrders->itemsForPurchaseOrderId((int) $po->id, true);
            $plan = $this->buildApplicationPlan($items);
            $applied = $this->applyPlan($plan['by_product_id']);

            return [...$plan['summary'], ...$applied];
        });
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
     * @return array{products_updated:int, total_added:int}
     */
    private function applyPlan(array $byProductId): array
    {
        $productsUpdated = 0;
        $totalAdded = 0;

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

            $productsUpdated++;
            $totalAdded += $productDelta;
        }

        return ['products_updated' => $productsUpdated, 'total_added' => $totalAdded];
    }
}
