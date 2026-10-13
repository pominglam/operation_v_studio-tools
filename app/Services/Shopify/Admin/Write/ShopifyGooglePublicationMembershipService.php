<?php

declare(strict_types=1);

namespace App\Services\Shopify\Admin\Write;

use App\Contracts\Shopify\ShopifyAdminGraphQlClientInterface;
use App\Services\Shopify\Admin\GraphQl\ShopifyAdminGraphQlQueries;

final class ShopifyGooglePublicationMembershipService
{
    public function __construct(
        private readonly ShopifyAdminGraphQlClientInterface $client,
    ) {}

    /**
     * @return list<array{
     *   product_gid: string,
     *   handle: string,
     *   vendor: string,
     *   title: string,
     *   skus: list<string>,
     * }>
     */
    public function fetchAllProductNodes(string $publicationGid): array
    {
        $nodes = [];
        $after = null;
        do {
            $response = $this->client->query(ShopifyAdminGraphQlQueries::PUBLICATION_PRODUCTS_PAGE, [
                'pubId' => $publicationGid,
                'first' => 100,
                'after' => $after,
            ]);
            $publication = is_array($response['data']['publication'] ?? null)
                ? $response['data']['publication']
                : null;
            if ($publication === null) {
                break;
            }
            $products = is_array($publication['products'] ?? null) ? $publication['products'] : [];
            foreach (is_array($products['nodes'] ?? null) ? $products['nodes'] : [] as $node) {
                if (! is_array($node)) {
                    continue;
                }
                $gid = is_string($node['id'] ?? null) ? trim($node['id']) : '';
                if ($gid === '') {
                    continue;
                }
                $skus = [];
                $variants = is_array($node['variants']['nodes'] ?? null) ? $node['variants']['nodes'] : [];
                foreach ($variants as $variant) {
                    if (is_array($variant) && is_string($variant['sku'] ?? null) && trim($variant['sku']) !== '') {
                        $skus[] = trim($variant['sku']);
                    }
                }
                $nodes[] = [
                    'product_gid' => $gid,
                    'handle' => is_string($node['handle'] ?? null) ? trim($node['handle']) : '',
                    'vendor' => is_string($node['vendor'] ?? null) ? trim($node['vendor']) : '',
                    'title' => is_string($node['title'] ?? null) ? trim($node['title']) : '',
                    'skus' => $skus,
                ];
            }
            $pageInfo = is_array($products['pageInfo'] ?? null) ? $products['pageInfo'] : [];
            $after = ($pageInfo['hasNextPage'] ?? false) === true
                && is_string($pageInfo['endCursor'] ?? null)
                ? $pageInfo['endCursor']
                : null;
        } while ($after !== null);

        return $nodes;
    }
}
