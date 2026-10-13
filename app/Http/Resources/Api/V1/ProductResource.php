<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\Product;
use App\Support\Products\ProductExternalAssetUrlBuilder;
use App\Support\Products\Storefront\ProductStorefrontClassifier;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @extends JsonResource<Product> */
final class ProductResource extends JsonResource
{
    private function nullableDateYmd(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if ($value instanceof \Carbon\CarbonInterface) {
            return $value->toDateString();
        }
        $s = trim((string) $value);
        if ($s === '') {
            return null;
        }

        return substr($s, 0, 10);
    }

    private function money2(string|int|float|null $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim((string) $value);
        if ($trimmed === '') {
            return null;
        }
        $clean = preg_replace('/[^0-9\.\-]/', '', $trimmed) ?? '';
        if ($clean === '' || ! is_numeric($clean)) {
            return $trimmed;
        }

        return number_format((float) $clean, 2, '.', '');
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Product $product */
        $product = $this->resource;

        return [
            'id' => $product->uuid,
            'sku' => $product->sku,
            'barcode' => $product->barcode,
            'description' => $product->description,
            'handle' => $product->handle,
            'main_type' => $product->main_type,
            'type' => $product->type,
            'department' => $product->department,
            'manufacturer' => $product->manufacturer,
            'franchise' => $product->franchise,
            'product_line' => $product->product_line,
            'subline' => $product->subline,
            'grade' => $product->grade,
            'series' => $product->series,
            'scale' => $product->scale,
            'yen_price' => $product->yen_price,
            'bandai_launch_date' => optional($product->bandai_launch_date)->toDateString(),
            'vendor' => $product->vendor,
            'brand' => $product->brand,
            'published_on_shopify' => (bool) $product->published_on_shopify,
            'archived_at' => optional($product->archived_at)->toISOString(),
            'is_archived' => $product->archived_at !== null,
            'store_preorder_status' => $this->nullableStatus($product->getAttribute('store_preorder_status')),
            'is_ready' => (bool) $product->is_ready,
            'latest_arrival' => (bool) $product->latest_arrival,
            'is_critical' => (bool) $product->is_critical,
            'is_urgent' => (bool) $product->is_urgent,
            'is_discontinued' => (bool) $product->is_discontinued,
            'is_hazardous_shipment' => (bool) $product->is_hazardous_shipment,
            'shipment_method' => $product->shipment_method,
            'latest_unit_cost' => $this->money2($product->latest_unit_cost),
            'latest_landed_unit_cost' => $this->money2($product->latest_landed_unit_cost),
            'received_date' => $this->nullableDateYmd($product->getAttribute('latest_po_received_date')),
            'selling_price' => $this->money2($product->sellingPrice?->selling_price),
            'pdp' => [
                'has_description' => $this->hasExternalDescription($product),
                'plamod_image_count' => (int) ($product->plamod_image_assets_count ?? 0),
            ],
            'thumbnail_url' => $this->thumbnailUrl($product),
            'order' => $product->order_qty,
            'filled' => $product->filled_qty,
            'total_ordered' => max(0, (int) ($product->getAttribute('total_ordered_qty') ?? 0)),
            'available' => $product->available_qty,
            'hold' => max(0, (int) ($product->hold_qty ?? 0)),
            'additional_hold' => max(0, (int) ($product->additional_hold_qty ?? 0)),
            'site_holds' => $product->loadedSiteHolds,
            'maintain' => $product->maintain_qty,
            'sold_4w' => max(0, (int) ($product->getAttribute('sold_4w') ?? 0)),
            'shopify_orders_count' => max(0, (int) ($product->getAttribute('shopify_orders_count') ?? 0)),
            'not_arrived' => max(0, (int) ($product->getAttribute('inbound_open_po_qty') ?? 0)),
            'reorder' => max(0, (int) ($product->getAttribute('reorder_qty') ?? 0)),
            'extended' => $this->money2($product->extended),
            'po_total_cost' => $this->money2($product->getAttribute('po_total_cost')),
            'storefront_classification' => app(ProductStorefrontClassifier::class)->classify($product)->toArray(),
            'created_at' => optional($product->created_at)->toISOString(),
            'updated_at' => optional($product->updated_at)->toISOString(),
        ];
    }

    private function nullableStatus(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function thumbnailUrl(Product $product): ?string
    {
        $id = $product->getAttribute('list_thumbnail_asset_id');
        if (! is_numeric($id)) {
            return null;
        }

        return ProductExternalAssetUrlBuilder::thumbUrl((int) $id);
    }

    private function hasExternalDescription(Product $product): bool
    {
        $computed = $product->getAttribute('pdp_has_description');
        if ($computed !== null) {
            return (bool) $computed;
        }

        $hlj = $product->hljExternalContent?->description_html;
        if (is_string($hlj) && trim($hlj) !== '') {
            return true;
        }

        $plamod = $product->plamodExternalContent?->description_html;
        if (is_string($plamod) && trim($plamod) !== '') {
            return true;
        }

        // If other sources were eager-loaded, consider them as well (avoid extra DB queries).
        $contents = $product->externalContents?->all() ?? [];
        foreach ($contents as $c) {
            if (! $c instanceof \App\Models\ProductExternalContent) {
                continue;
            }
            if (! is_string($c->description_html) || trim($c->description_html) === '') {
                continue;
            }

            return true;
        }

        return false;
    }
}
