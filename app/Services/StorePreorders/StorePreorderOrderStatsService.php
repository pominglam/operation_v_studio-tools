<?php

declare(strict_types=1);

namespace App\Services\StorePreorders;

use App\DTOs\StorePreorders\StorePreorderOrderStats;
use App\Models\Shopify\ShopifyOrderLineItem;
use App\Models\StorePreorder;
use App\Services\Shopify\Admin\Orders\ShopifyOrderDemandEligibility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

final class StorePreorderOrderStatsService
{
    public function __construct(
        private readonly ShopifyOrderDemandEligibility $eligibility,
    ) {}

    public function totals(): StorePreorderOrderStats
    {
        /** @var Collection<int, StorePreorder> $offers */
        $offers = StorePreorder::query()->get([
            'id',
            'product_id',
            'plamod_sku',
            'opened_at',
            'closed_at',
        ]);
        if ($offers->isEmpty()) {
            return new StorePreorderOrderStats(0, 0);
        }
        $lines = $this->matchingLines($offers->all());
        $orderGids = [];
        $lineIds = [];
        $unitQty = 0;

        foreach ($offers as $offer) {
            foreach ($lines as $line) {
                if (! $this->lineCountsForOffer($line, $offer) || isset($lineIds[$line->id])) {
                    continue;
                }
                $lineIds[$line->id] = true;
                $orderGids[(string) $line->order_gid] = true;
                $unitQty += max(0, (int) $line->quantity);
            }
        }

        return new StorePreorderOrderStats(count($orderGids), $unitQty);
    }

    /**
     * @param  iterable<int, mixed>  $offers
     */
    public function attachToOffers(iterable $offers): void
    {
        $list = [];
        foreach ($offers as $offer) {
            if ($offer instanceof StorePreorder) {
                $list[] = $offer;
            }
        }
        if ($list === []) {
            return;
        }

        $lines = $this->matchingLines($list);
        foreach ($list as $offer) {
            $stats = $this->statsForOffer($offer, $lines);
            $offer->setAttribute('order_count', $stats->orderCount);
            $offer->setAttribute('unit_qty', $stats->unitQty);
        }
    }

    /**
     * @param  list<StorePreorder>  $offers
     * @return Collection<int, ShopifyOrderLineItem>
     */
    private function matchingLines(array $offers): Collection
    {
        $productIds = [];
        $skus = [];
        foreach ($offers as $offer) {
            $productId = (int) $offer->product_id;
            if ($productId > 0) {
                $productIds[] = $productId;
            }
            $sku = trim((string) $offer->plamod_sku);
            if ($sku !== '') {
                $skus[] = $sku;
            }
        }

        $query = ShopifyOrderLineItem::query()
            ->storePreorder()
            ->with(['order:gid,ordered_at_shop_tz'])
            ->where(function (Builder $inner) use ($productIds, $skus): void {
                if ($productIds !== []) {
                    $inner->whereIn('product_id', array_values(array_unique($productIds)));
                }
                if ($skus !== []) {
                    $method = $productIds !== [] ? 'orWhereIn' : 'whereIn';
                    $inner->{$method}('sku', array_values(array_unique($skus)));
                }
            });
        $this->eligibility->scopeDemandEligibleLineItems($query);

        return $query->get(['id', 'order_gid', 'line_gid', 'sku', 'product_id', 'quantity']);
    }

    /**
     * @param  Collection<int, ShopifyOrderLineItem>  $lines
     */
    private function statsForOffer(StorePreorder $offer, Collection $lines): StorePreorderOrderStats
    {
        $orderGids = [];
        $unitQty = 0;
        foreach ($lines as $line) {
            if (! $this->lineCountsForOffer($line, $offer)) {
                continue;
            }
            $orderGids[(string) $line->order_gid] = true;
            $unitQty += max(0, (int) $line->quantity);
        }

        return new StorePreorderOrderStats(count($orderGids), $unitQty);
    }

    private function lineCountsForOffer(ShopifyOrderLineItem $line, StorePreorder $offer): bool
    {
        if (! $this->lineMatchesOffer($line, $offer)) {
            return false;
        }

        $orderedAt = $line->order?->ordered_at_shop_tz;

        if ($orderedAt === null || $orderedAt->lessThan($offer->opened_at)) {
            return false;
        }

        return $offer->closed_at === null || $orderedAt->lessThanOrEqualTo($offer->closed_at);
    }

    private function lineMatchesOffer(ShopifyOrderLineItem $line, StorePreorder $offer): bool
    {
        $productId = (int) $offer->product_id;
        if ($productId > 0 && (int) $line->product_id === $productId) {
            return true;
        }

        $sku = trim((string) $offer->plamod_sku);

        return $sku !== '' && trim((string) $line->sku) === $sku;
    }
}
