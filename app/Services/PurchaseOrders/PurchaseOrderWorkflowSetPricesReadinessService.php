<?php

declare(strict_types=1);

namespace App\Services\PurchaseOrders;

use App\Models\PurchaseOrder;
use App\Services\PurchaseOrders\Exceptions\PurchaseOrderWorkflowSetPricesException;
use App\Support\PurchaseOrders\PurchaseOrderItemCadUnitCostResolver;

final class PurchaseOrderWorkflowSetPricesReadinessService
{
    public function __construct(
        private readonly PurchaseOrderItemCadUnitCostResolver $cadUnitCosts,
    ) {}

    /**
     * @param  array<int, array<string, mixed>>  $skippedNoCostRows
     */
    public function assertReady(PurchaseOrder $po, array $skippedNoCostRows = []): void
    {
        $po->loadMissing('items');

        $this->assertShippingTotalEntered($po);
        $this->assertEveryLineHasCadUnitCost($po);
        $this->assertEveryProductHasLandedCost($skippedNoCostRows);
    }

    private function assertShippingTotalEntered(PurchaseOrder $po): void
    {
        $shipping = $po->shipping_total;
        if ($shipping !== null && trim((string) $shipping) !== '') {
            return;
        }

        throw new PurchaseOrderWorkflowSetPricesException(
            'Enter the PO shipping total (CAD) on Purchase Order detail → Edit, then save, before set/review prices. '
            .'Use pre-tax freight from the vendor invoice. Enter 0.00 only if freight was truly zero.',
        );
    }

    private function assertEveryLineHasCadUnitCost(PurchaseOrder $po): void
    {
        /** @var array<int, string> $missingSkus */
        $missingSkus = [];

        foreach ($po->items as $item) {
            if ($this->cadUnitCosts->resolve($item, $po) !== null) {
                continue;
            }

            $sku = trim((string) $item->sku);
            $missingSkus[] = $sku !== '' ? $sku : 'line #'.(int) $item->id;
        }

        if ($missingSkus === []) {
            return;
        }

        throw new PurchaseOrderWorkflowSetPricesException(
            $this->formatSkuListMessage(
                'Every line needs a unit cost (CAD) before set/review prices. Missing on: ',
                $missingSkus,
                ' Fill unit cost on the PO line grid or re-import the order.',
            ),
        );
    }

    /**
     * @param  array<int, array<string, mixed>>  $skippedNoCostRows
     */
    private function assertEveryProductHasLandedCost(array $skippedNoCostRows): void
    {
        if ($skippedNoCostRows === []) {
            return;
        }

        /** @var array<int, string> $skus */
        $skus = [];
        foreach ($skippedNoCostRows as $row) {
            $sku = trim((string) ($row['sku'] ?? ''));
            if ($sku !== '') {
                $skus[] = $sku;
            }
        }

        throw new PurchaseOrderWorkflowSetPricesException(
            $this->formatSkuListMessage(
                'Cannot compute shipping-costed landed cost for: ',
                $skus,
                ' Ensure this PO has shipping total and unit costs on every line, or enter shipping on an earlier PO that includes these products.',
            ),
        );
    }

    /**
     * @param  array<int, string>  $skus
     */
    private function formatSkuListMessage(string $prefix, array $skus, string $suffix): string
    {
        $skus = array_values(array_unique($skus));
        if ($skus === []) {
            return trim($prefix.$suffix);
        }

        $sample = array_slice($skus, 0, 5);
        $extra = count($skus) > 5 ? ' (and '.(count($skus) - 5).' more)' : '';

        return $prefix.implode(', ', $sample).$extra.$suffix;
    }
}
