<?php

declare(strict_types=1);

namespace App\Services\PurchaseOrders;

use App\DAL\PurchaseOrders\PurchaseOrderRepository;
use App\Models\InventoryCheckItem;
use App\Models\PurchaseOrderInventoryCheckApplication;
use App\Models\PurchaseOrderItem;
use App\Services\Products\InventoryCheckQueryService;
use App\Services\Products\ProductLatestCostCacheService;
use App\Services\PurchaseOrders\Exceptions\PurchaseOrderInventoryCheckApplicationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class PurchaseOrderApplyInventoryCheckService
{
    public function __construct(
        private readonly PurchaseOrderRepository $purchaseOrders,
        private readonly InventoryCheckQueryService $inventoryChecks,
        private readonly ProductLatestCostCacheService $latestCosts,
    ) {}

    /**
     * @return array{
     *   lines_updated: int,
     *   total_received_added: int,
     *   already_applied: bool,
     *   prior_total_received_added: int,
     *   warnings: list<array<string, mixed>>,
     * }
     */
    public function apply(string $purchaseOrderUuid, string $inventoryCheckUuid): array
    {
        return DB::transaction(function () use ($purchaseOrderUuid, $inventoryCheckUuid): array {
            $po = $this->purchaseOrders->findByUuidOrFail($purchaseOrderUuid, true);
            $check = $this->inventoryChecks->findByUuidOrFail($inventoryCheckUuid);
            $check->loadMissing('items');

            $existing = PurchaseOrderInventoryCheckApplication::query()
                ->where('inventory_check_id', '=', (int) $check->id)
                ->first();
            if ($existing !== null) {
                return $this->alreadyAppliedResult((int) $po->id, $existing);
            }

            $items = $this->purchaseOrders->itemsForPurchaseOrderId((int) $po->id, true);
            $qtyBySku = $this->aggregateQuantitiesBySku($check->items);
            $poSkus = $this->nonEmptySkusOnPurchaseOrder($items);
            $warnings = $this->warningsForCheckSkusNotOnPurchaseOrder($qtyBySku, $poSkus);
            $result = $this->addQtyReceivedFromCheck($items, $qtyBySku, $warnings);

            if ($result['total_received_added'] <= 0) {
                throw new PurchaseOrderInventoryCheckApplicationException(
                    'The selected inventory check has no positive quantities matching this purchase order.',
                );
            }

            PurchaseOrderInventoryCheckApplication::query()->create([
                'purchase_order_id' => (int) $po->id,
                'inventory_check_id' => (int) $check->id,
                'total_received_added' => $result['total_received_added'],
            ]);

            $this->latestCosts->recomputeForSkus($result['touched_skus']);

            return [
                'lines_updated' => $result['lines_updated'],
                'total_received_added' => $result['total_received_added'],
                'already_applied' => false,
                'prior_total_received_added' => 0,
                'warnings' => $warnings,
            ];
        });
    }

    /**
     * @return array{
     *   lines_updated:int,
     *   total_received_added:int,
     *   already_applied:bool,
     *   prior_total_received_added:int,
     *   warnings:list<array<string, mixed>>
     * }
     */
    private function alreadyAppliedResult(
        int $purchaseOrderId,
        PurchaseOrderInventoryCheckApplication $application,
    ): array {
        if ((int) $application->purchase_order_id !== $purchaseOrderId) {
            throw new PurchaseOrderInventoryCheckApplicationException(
                'This inventory check has already been applied to another purchase order.',
            );
        }

        return [
            'lines_updated' => 0,
            'total_received_added' => 0,
            'already_applied' => true,
            'prior_total_received_added' => (int) $application->total_received_added,
            'warnings' => [],
        ];
    }

    /**
     * @param  array<string, int>  $qtyBySku
     * @param  array<string, true>  $poSkus
     * @return list<array<string, mixed>>
     */
    private function warningsForCheckSkusNotOnPurchaseOrder(array $qtyBySku, array $poSkus): array
    {
        $warnings = [];
        foreach (array_keys($qtyBySku) as $sku) {
            if (! isset($poSkus[$sku])) {
                $warnings[] = [
                    'kind' => 'check_sku_not_on_po',
                    'sku' => $sku,
                    'quantity_in_store' => $qtyBySku[$sku],
                ];
            }
        }

        return $warnings;
    }

    /**
     * @param  Collection<int, PurchaseOrderItem>  $items
     * @param  array<string, int>  $qtyBySku
     * @param  list<array<string, mixed>>  $warnings
     * @return array{
     *   lines_updated:int,
     *   total_received_added:int,
     *   touched_skus:list<string>
     * }
     */
    private function addQtyReceivedFromCheck(
        Collection $items,
        array $qtyBySku,
        array &$warnings,
    ): array {
        $linesUpdated = 0;
        $totalReceivedAdded = 0;
        $touchedSkus = [];

        foreach ($items as $item) {
            $sku = $this->normalizeSku((string) $item->sku);
            if ($sku === '') {
                $warnings[] = [
                    'kind' => 'po_line_empty_sku',
                    'purchase_order_item_id' => (int) $item->id,
                ];

                continue;
            }

            if (! isset($qtyBySku[$sku])) {
                continue;
            }

            $qtyToAdd = max(0, $qtyBySku[$sku]);
            if ($qtyToAdd <= 0) {
                continue;
            }

            $item->qty_received = (int) ($item->qty_received ?? 0) + $qtyToAdd;
            $this->purchaseOrders->saveItem($item);
            $linesUpdated++;
            $totalReceivedAdded += $qtyToAdd;
            $touchedSkus[] = $sku;
        }

        return [
            'lines_updated' => $linesUpdated,
            'total_received_added' => $totalReceivedAdded,
            'touched_skus' => array_values(array_unique($touchedSkus)),
        ];
    }

    /**
     * @param  Collection<int, InventoryCheckItem>  $items
     * @return array<string, int>
     */
    private function aggregateQuantitiesBySku(Collection $items): array
    {
        $out = [];
        foreach ($items as $line) {
            $sku = $this->normalizeSku((string) $line->sku);
            if ($sku === '') {
                continue;
            }
            $qty = max(0, (int) ($line->quantity_in_store ?? 0));
            $out[$sku] = ($out[$sku] ?? 0) + $qty;
        }

        return $out;
    }

    /**
     * @param  Collection<int, PurchaseOrderItem>  $items
     * @return array<string, true>
     */
    private function nonEmptySkusOnPurchaseOrder(Collection $items): array
    {
        $set = [];
        foreach ($items as $item) {
            $sku = $this->normalizeSku((string) $item->sku);
            if ($sku !== '') {
                $set[$sku] = true;
            }
        }

        return $set;
    }

    private function normalizeSku(string $sku): string
    {
        return trim($sku);
    }
}
