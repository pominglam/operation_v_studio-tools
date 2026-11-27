<?php

declare(strict_types=1);

namespace App\Services\MerchantCenter\DirectFeed;

use Illuminate\Support\Facades\DB;

/**
 * Local Shopify mirror read for bulk eligibility scans (feed generation still uses live Admin GraphQL).
 */
final class MerchantCenterDirectFeedMirrorSnapshotService
{
    /**
     * @return array{
     *   title: string,
     *   handle: string,
     *   vendor: string,
     *   status: string,
     *   tags: list<string>,
     *   image_url: string,
     *   image_width: int|null,
     *   image_height: int|null,
     *   price: float,
     *   barcode: string,
     *   inventory_quantity: int,
     * }|null
     */
    public function snapshotForSku(string $sku): ?array
    {
        $sku = trim($sku);
        if ($sku === '') {
            return null;
        }

        $row = DB::table('shopify_product_variants as sv')
            ->join('shopify_products as sp', 'sp.gid', '=', 'sv.product_gid')
            ->where('sv.sku', '=', $sku)
            ->select([
                'sp.title',
                'sp.handle',
                'sp.vendor',
                'sp.status',
                'sp.payload_json as product_payload',
                'sv.barcode',
                'sv.payload_json as variant_payload',
                'sv.inventory_quantity',
            ])
            ->first();

        if ($row === null) {
            return null;
        }

        /** @var array<string, mixed>|null $productPayload */
        $productPayload = is_string($row->product_payload ?? null)
            ? json_decode($row->product_payload, true)
            : null;

        [$imageUrl, $imageWidth, $imageHeight] = $this->extractFeaturedImage($productPayload);

        return [
            'title' => is_string($row->title ?? null) ? trim($row->title) : '',
            'handle' => is_string($row->handle ?? null) ? trim($row->handle) : '',
            'vendor' => is_string($row->vendor ?? null) ? trim($row->vendor) : '',
            'status' => is_string($row->status ?? null) ? trim($row->status) : '',
            'tags' => $this->extractTags($productPayload),
            'image_url' => $imageUrl,
            'image_width' => $imageWidth,
            'image_height' => $imageHeight,
            'price' => $this->extractVariantPrice($row->variant_payload),
            'barcode' => is_string($row->barcode ?? null) ? trim($row->barcode) : '',
            'inventory_quantity' => is_numeric($row->inventory_quantity ?? null)
                ? (int) $row->inventory_quantity
                : 0,
        ];
    }

    /**
     * @param  array<string, mixed>|null  $payload
     * @return array{0: string, 1: int|null, 2: int|null}
     */
    private function extractFeaturedImage(?array $payload): array
    {
        if ($payload === null) {
            return ['', null, null];
        }

        $candidates = [
            $payload['featuredMedia']['preview']['image'] ?? null,
            $payload['featuredImage'] ?? null,
            $payload['featured_image'] ?? null,
            $payload['image'] ?? null,
        ];

        foreach ($candidates as $node) {
            if (! is_array($node)) {
                continue;
            }
            $url = is_string($node['url'] ?? null) ? trim($node['url']) : '';
            if ($url === '' && is_string($node['src'] ?? null)) {
                $url = trim($node['src']);
            }
            if ($url === '') {
                continue;
            }
            $width = is_numeric($node['width'] ?? null) ? (int) $node['width'] : null;
            $height = is_numeric($node['height'] ?? null) ? (int) $node['height'] : null;

            return [$url, $width, $height];
        }

        return ['', null, null];
    }

    /** @return list<string> */
    private function extractTags(?array $payload): array
    {
        if ($payload === null) {
            return [];
        }
        $tags = $payload['tags'] ?? [];
        if (is_string($tags)) {
            return array_values(array_filter(array_map('trim', explode(',', $tags))));
        }

        return is_array($tags) ? array_map('strval', $tags) : [];
    }

    private function extractVariantPrice(mixed $variantPayload): float
    {
        if (! is_string($variantPayload) || $variantPayload === '') {
            return 0.0;
        }
        /** @var array<string, mixed>|null $payload */
        $payload = json_decode($variantPayload, true);
        if (! is_array($payload)) {
            return 0.0;
        }
        $price = $payload['price'] ?? null;
        if (is_string($price) || is_numeric($price)) {
            return (float) $price;
        }

        return 0.0;
    }
}
