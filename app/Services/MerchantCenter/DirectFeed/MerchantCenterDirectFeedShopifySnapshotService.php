<?php

declare(strict_types=1);

namespace App\Services\MerchantCenter\DirectFeed;

use App\Contracts\Shopify\ShopifyAdminGraphQlClientInterface;
use App\Services\Shopify\Admin\Write\ShopifyProductMirrorBySkuResolver;

final class MerchantCenterDirectFeedShopifySnapshotService
{
    public function __construct(
        private readonly ShopifyAdminGraphQlClientInterface $client,
        private readonly ShopifyProductMirrorBySkuResolver $mirrorResolver,
    ) {}

    /**
     * @return array{
     *   title: string,
     *   handle: string,
     *   vendor: string,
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
        $mirror = $this->mirrorResolver->resolve($sku);
        if ($mirror === null) {
            return null;
        }

        $response = $this->client->query(MerchantCenterDirectFeedShopifyRowQuery::GRAPHQL, [
            'id' => $mirror['product_gid'],
        ]);
        $product = is_array($response['data']['product'] ?? null) ? $response['data']['product'] : null;
        if ($product === null) {
            return null;
        }

        $variant = is_array($product['variants']['nodes'][0] ?? null)
            ? $product['variants']['nodes'][0]
            : null;

        $imageNode = is_array($product['featuredMedia']['preview']['image'] ?? null)
            ? $product['featuredMedia']['preview']['image']
            : null;

        $imageUrl = is_array($imageNode) && is_string($imageNode['url'] ?? null)
            ? trim($imageNode['url'])
            : '';

        $imageWidth = is_array($imageNode) && is_numeric($imageNode['width'] ?? null)
            ? (int) $imageNode['width']
            : null;

        $imageHeight = is_array($imageNode) && is_numeric($imageNode['height'] ?? null)
            ? (int) $imageNode['height']
            : null;

        $price = is_string($variant['price'] ?? null) || is_numeric($variant['price'] ?? null)
            ? (float) $variant['price']
            : 0.0;

        $barcode = is_string($variant['barcode'] ?? null) ? trim($variant['barcode']) : '';

        return [
            'title' => is_string($product['title'] ?? null) ? trim($product['title']) : '',
            'handle' => is_string($product['handle'] ?? null) ? trim($product['handle']) : '',
            'vendor' => is_string($product['vendor'] ?? null) ? trim($product['vendor']) : '',
            'tags' => $this->parseTags($product['tags'] ?? null),
            'image_url' => $imageUrl,
            'image_width' => $imageWidth,
            'image_height' => $imageHeight,
            'price' => $price,
            'barcode' => $barcode,
            'inventory_quantity' => is_numeric($variant['inventoryQuantity'] ?? null)
                ? (int) $variant['inventoryQuantity']
                : 0,
        ];
    }

    /** @return list<string> */
    private function parseTags(mixed $tags): array
    {
        if (is_string($tags)) {
            return array_values(array_filter(array_map('trim', explode(',', $tags))));
        }

        return is_array($tags) ? array_map('strval', $tags) : [];
    }
}
