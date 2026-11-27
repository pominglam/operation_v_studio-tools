<?php

declare(strict_types=1);

namespace App\Services\PurchaseOrders;

use App\DAL\Inventory\InventoryRepository;
use App\DAL\PurchaseOrders\PurchaseOrderRepository;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Services\Products\ProductLatestCostCacheService;
use App\Services\PurchaseOrders\Exceptions\PurchaseOrderItemDeleteException;
use Illuminate\Support\Facades\DB;

final class PurchaseOrderItemDeleteService
{
    public function __construct(
        private readonly PurchaseOrderRepository $purchaseOrders,
        private readonly InventoryRepository $inventory,
        private readonly ProductLatestCostCacheService $latestCosts,
        private readonly PurchaseOrderDerivedTotalsService $derivedTotals,
    ) {}

    public function delete(int $purchaseOrderItemId): PurchaseOrder
    {
        return DB::transaction(function () use ($purchaseOrderItemId): PurchaseOrder {
            $item = $this->purchaseOrders->findItemByIdOrFail($purchaseOrderItemId);
            $item->loadMissing('purchaseOrder');
            $po = $item->purchaseOrder;
            if ($po === null) {
                throw new PurchaseOrderItemDeleteException('Purchase order not found for this line.');
            }

            if ($this->purchaseOrders->hasCombinedPayment((int) $po->id)) {
                throw new PurchaseOrderItemDeleteException(
                    'Cannot delete a line on a purchase order linked to a combined payment.',
                );
            }

            $this->assertDeletable($item);

            $sku = trim((string) $item->sku);
            $poId = (int) $po->id;
            $item->delete();

            $po = PurchaseOrder::query()->with('items')->findOrFail($poId);
            $this->derivedTotals->recompute($po);
            if ($sku !== '') {
                $this->latestCosts->recomputeForSkus([$sku]);
            }

            return $po;
        });
    }

    private function assertDeletable(PurchaseOrderItem $item): void
    {
        if ((int) ($item->qty_received ?? 0) > 0) {
            throw new PurchaseOrderItemDeleteException(
                'Cannot delete a line that has received quantity. Clear receiving first or adjust the PO instead.',
            );
        }

        if ((int) ($item->qty_applied_to_inventory ?? 0) > 0) {
            throw new PurchaseOrderItemDeleteException(
                'Cannot delete a line that has inventory already applied from receiving.',
            );
        }

        if ($this->inventory->countLotsForPurchaseOrderItems([$item->id]) > 0) {
            throw new PurchaseOrderItemDeleteException(
                'Cannot delete a line linked to inventory lots.',
            );
        }
    }
}
