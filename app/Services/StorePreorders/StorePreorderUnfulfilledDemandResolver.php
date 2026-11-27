<?php

declare(strict_types=1);

namespace App\Services\StorePreorders;

use App\Models\PurchaseOrderItem;
use App\Models\Shopify\ShopifyOrderLineItem;
use App\Services\Shopify\Admin\Orders\ShopifyOrderDemandEligibility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Unfulfilled store-preorder unit demand by SKU / product for PO arrival triage. */
final class StorePreorderUnfulfilledDemandResolver
{
    public function __construct(
        private readonly ShopifyOrderDemandEligibility $eligibility,
    ) {}

    /**
     * @param  Collection<int, PurchaseOrderItem>  $items
     */
    public function attachToPurchaseOrderItems(Collection $items): void
    {
        if ($items->isEmpty()) {
            return;
        }

        [$skus, $productIds] = $this->collectKeys($items);
        [$qtyBySku, $qtyByProductId] = $this->loadTotals($skus, $productIds);

        foreach ($items as $item) {
            $item->setAttribute(
                'store_preorder_unfulfilled_qty',
                $this->qtyForItem($item, $qtyBySku, $qtyByProductId),
            );
        }
    }

    /**
     * @param  Collection<int, PurchaseOrderItem>  $items
     * @return array{0: list<string>, 1: list<int>}
     */
    private function collectKeys(Collection $items): array
    {
        $skus = [];
        $productIds = [];
        foreach ($items as $item) {
            foreach ([trim((string) $item->sku), trim((string) ($item->product?->sku ?? ''))] as $sku) {
                if ($sku !== '') {
                    $skus[] = $sku;
                }
            }
            $productId = (int) ($item->product_id ?? 0);
            if ($productId > 0) {
                $productIds[] = $productId;
            }
        }

        return [array_values(array_unique($skus)), array_values(array_unique($productIds))];
    }

    /**
     * @param  list<string>  $skus
     * @param  list<int>  $productIds
     * @return array{0: array<string, int>, 1: array<int, int>}
     */
    private function loadTotals(array $skus, array $productIds): array
    {
        if ($skus === [] && $productIds === []) {
            return [[], []];
        }

        $query = $this->unfulfilledStorePreorderLinesQuery()
            ->where(function (Builder $inner) use ($skus, $productIds): void {
                if ($skus !== []) {
                    $inner->whereIn('sku', $skus);
                }
                if ($productIds !== []) {
                    $method = $skus !== [] ? 'orWhereIn' : 'whereIn';
                    $inner->{$method}('product_id', $productIds);
                }
            });

        $qtyBySku = [];
        $qtyByProductId = [];
        foreach ($query->get(['id', 'sku', 'product_id', 'quantity']) as $line) {
            $qty = max(0, (int) $line->quantity);
            $sku = trim((string) $line->sku);
            if ($sku !== '') {
                $qtyBySku[$sku] = ($qtyBySku[$sku] ?? 0) + $qty;
            }
            $productId = (int) $line->product_id;
            if ($productId > 0) {
                $qtyByProductId[$productId] = ($qtyByProductId[$productId] ?? 0) + $qty;
            }
        }

        return [$qtyBySku, $qtyByProductId];
    }

    /**
     * Unfulfilled eligible store-preorder lines for the given SKUs / product ids (FIFO by sold_on, id).
     *
     * @param  list<string>  $skus
     * @param  list<int>  $productIds
     * @return Collection<int, ShopifyOrderLineItem>
     */
    public function unfulfilledLinesForKeys(array $skus, array $productIds): Collection
    {
        $skus = array_values(array_unique(array_filter(array_map(
            static fn (mixed $sku): string => trim((string) $sku),
            $skus,
        ), static fn (string $sku): bool => $sku !== '')));
        $productIds = array_values(array_unique(array_filter(
            array_map(static fn (mixed $id): int => (int) $id, $productIds),
            static fn (int $id): bool => $id > 0,
        )));

        if ($skus === [] && $productIds === []) {
            return collect();
        }

        return $this->unfulfilledStorePreorderLinesQuery()
            ->with(['order'])
            ->where(function (Builder $inner) use ($skus, $productIds): void {
                if ($skus !== []) {
                    $inner->whereIn('sku', $skus);
                }
                if ($productIds !== []) {
                    $method = $skus !== [] ? 'orWhereIn' : 'whereIn';
                    $inner->{$method}('product_id', $productIds);
                }
            })
            ->orderBy('sold_on')
            ->orderBy('id')
            ->get();
    }

    /**
     * @return Builder<ShopifyOrderLineItem>
     */
    private function unfulfilledStorePreorderLinesQuery(): Builder
    {
        $query = ShopifyOrderLineItem::query()->storePreorder();
        $this->eligibility->scopeDemandEligibleLineItems($query);
        $query->whereHas('order', function (Builder $orderQuery): void {
            $orderQuery->where(function (Builder $fulfillment): void {
                // Literals (not bound ?) so SQLite nested whereHas + whereIn bindings stay aligned.
                $fulfillment
                    ->whereNull('display_fulfillment_status')
                    ->orWhereRaw("UPPER(COALESCE(display_fulfillment_status, '')) != 'FULFILLED'");
            });
        });

        return $query;
    }

    /**
     * @param  array<string, int>  $qtyBySku
     * @param  array<int, int>  $qtyByProductId
     */
    private function qtyForItem(
        PurchaseOrderItem $item,
        array $qtyBySku,
        array $qtyByProductId,
    ): int {
        $productId = (int) ($item->product_id ?? 0);
        if ($productId > 0 && isset($qtyByProductId[$productId])) {
            return $qtyByProductId[$productId];
        }

        $sku = trim((string) $item->sku);
        if ($sku !== '' && isset($qtyBySku[$sku])) {
            return $qtyBySku[$sku];
        }

        $productSku = trim((string) ($item->product?->sku ?? ''));
        if ($productSku !== '' && isset($qtyBySku[$productSku])) {
            return $qtyBySku[$productSku];
        }

        return 0;
    }
}
