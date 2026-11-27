<?php

declare(strict_types=1);

namespace App\Services\StorePreorders;

use App\Models\Product;
use App\Models\StorePreorder;
use App\Support\StorePreorders\StorePreorderStatus;
use Illuminate\Support\Facades\DB;

/**
 * Closed store-preorder shells stay on /collections/pre-orders until stock is received.
 * Once a PO has a received_date for the product, the listing graduates to normal retail
 * (no sp:store-preorder tag / deposit CTA) so in-stock qty is purchasable.
 */
final class StorePreorderStorefrontEligibility
{
    public function shouldExposeAsStorePreorder(Product $product): bool
    {
        $productId = (int) ($product->id ?? 0);
        if ($productId <= 0) {
            return false;
        }

        $offer = StorePreorder::query()
            ->where('product_id', $productId)
            ->orderByRaw('status = ? DESC', [StorePreorderStatus::OPEN])
            ->orderByDesc('id')
            ->first();

        if (! $offer instanceof StorePreorder) {
            return false;
        }

        return $this->shouldExposeOffer($offer, $productId);
    }

    public function shouldExposeOffer(StorePreorder $offer, ?int $productId = null): bool
    {
        if ($offer->isOpen()) {
            return true;
        }

        $id = $productId ?? (int) ($offer->product_id ?? 0);
        if ($id <= 0) {
            return true;
        }

        return ! $this->wasReceivedOnPo($id);
    }

    public function wasReceivedOnPo(int $productId): bool
    {
        if ($productId <= 0) {
            return false;
        }

        // Received date on any PO, or sellable units already applied from a PO line.
        return DB::table('purchase_order_items as poi')
            ->join('purchase_orders as po', 'po.id', '=', 'poi.purchase_order_id')
            ->where('poi.product_id', $productId)
            ->where(static function ($query): void {
                $query->whereNotNull('po.received_date')
                    ->orWhere('poi.qty_applied_to_inventory', '>', 0);
            })
            ->exists();
    }
}
