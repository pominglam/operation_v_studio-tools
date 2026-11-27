<?php

declare(strict_types=1);

namespace App\Services\Storefront;

use App\Contracts\Shopify\ShopifyAdminGraphQlClientInterface;
use App\Services\Shopify\Admin\GraphQl\ShopifyAdminGraphQlQueries;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Fills missing MK index image URLs from Admin GraphQL and patches skinny mirror payloads.
 */
final class ModelKitStorefrontIndexImageAdminBackfill
{
    private const int PAGE_SIZE = 100;

    public function __construct(
        private readonly ShopifyAdminGraphQlClientInterface $client,
    ) {}

    /**
     * @param  array<int, string>  $missingSkus
     * @return array<string, string> SKU → https CDN URL
     */
    public function urlsBySku(array $missingSkus): array
    {
        $wanted = [];
        foreach ($missingSkus as $sku) {
            $sku = trim($sku);
            if ($sku !== '') {
                $wanted[$sku] = true;
            }
        }
        if ($wanted === []) {
            return [];
        }

        $found = [];
        $payloadPatches = [];
        $after = null;

        do {
            $response = $this->client->query(ShopifyAdminGraphQlQueries::PRODUCTS_FEATURED_IMAGES_PAGE, [
                'first' => self::PAGE_SIZE,
                'after' => $after,
            ]);
            $connection = is_array($response['data']['products'] ?? null)
                ? $response['data']['products']
                : [];
            $nodes = is_array($connection['nodes'] ?? null) ? $connection['nodes'] : [];
            foreach ($nodes as $node) {
                if (! is_array($node)) {
                    continue;
                }
                $this->absorbNode($node, $wanted, $found, $payloadPatches);
            }
            $pageInfo = is_array($connection['pageInfo'] ?? null) ? $connection['pageInfo'] : [];
            $hasNext = ($pageInfo['hasNextPage'] ?? false) === true;
            $after = is_string($pageInfo['endCursor'] ?? null) ? $pageInfo['endCursor'] : null;
        } while ($hasNext && $after !== null && count($found) < count($wanted));

        $this->persistFeaturedImages($payloadPatches);

        Log::info('storefront.mk_index.image_admin_backfill', [
            'wanted' => count($wanted),
            'found' => count($found),
            'patched_payloads' => count($payloadPatches),
        ]);

        return $found;
    }

    /**
     * @param  array<string, mixed>  $node
     * @param  array<string, true>  $wanted
     * @param  array<string, string>  $found
     * @param  array<string, string>  $payloadPatches  product GID → image URL
     */
    private function absorbNode(array $node, array $wanted, array &$found, array &$payloadPatches): void
    {
        if (strtoupper((string) ($node['status'] ?? '')) !== 'ACTIVE') {
            return;
        }
        $url = $this->normalizeUrl($node['featuredImage']['url'] ?? null);
        if ($url === '') {
            return;
        }
        $gid = is_string($node['id'] ?? null) ? $node['id'] : '';
        if ($gid !== '') {
            $payloadPatches[$gid] = $url;
        }
        $variants = is_array($node['variants']['nodes'] ?? null) ? $node['variants']['nodes'] : [];
        foreach ($variants as $variant) {
            if (! is_array($variant)) {
                continue;
            }
            $sku = trim((string) ($variant['sku'] ?? ''));
            if ($sku === '' || ! isset($wanted[$sku]) || isset($found[$sku])) {
                continue;
            }
            $found[$sku] = $url;
        }
    }

    private function normalizeUrl(mixed $url): string
    {
        if (! is_string($url) || $url === '') {
            return '';
        }
        if (str_starts_with($url, '//')) {
            $url = 'https:'.$url;
        }

        return str_starts_with($url, 'https://') ? $url : '';
    }

    /**
     * @param  array<string, string>  $gidToUrl
     */
    private function persistFeaturedImages(array $gidToUrl): void
    {
        if ($gidToUrl === []) {
            return;
        }

        $rows = DB::table('shopify_products')
            ->whereIn('gid', array_keys($gidToUrl))
            ->get(['gid', 'payload_json']);

        foreach ($rows as $row) {
            $gid = (string) $row->gid;
            $url = $gidToUrl[$gid] ?? '';
            if ($url === '') {
                continue;
            }
            $payload = json_decode((string) $row->payload_json, true);
            if (! is_array($payload)) {
                $payload = [];
            }
            $existing = is_array($payload['featuredImage'] ?? null)
                ? (string) ($payload['featuredImage']['url'] ?? '')
                : '';
            if ($existing === $url) {
                continue;
            }
            $payload['featuredImage'] = ['url' => $url];
            DB::table('shopify_products')
                ->where('gid', '=', $gid)
                ->update(['payload_json' => json_encode($payload, JSON_UNESCAPED_SLASHES)]);
        }
    }
}
