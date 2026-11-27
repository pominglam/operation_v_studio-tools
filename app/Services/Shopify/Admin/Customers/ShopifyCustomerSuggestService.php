<?php

declare(strict_types=1);

namespace App\Services\Shopify\Admin\Customers;

use App\Contracts\Shopify\ShopifyAdminGraphQlClientInterface;
use App\Exceptions\Shopify\ShopifyGraphQlException;
use App\Services\Shopify\Admin\GraphQl\ShopifyAdminGraphQlQueries;
use App\Services\Shopify\Admin\Support\ShopifyGraphQlNodeParser;

final class ShopifyCustomerSuggestService
{
    public function __construct(
        private readonly ShopifyAdminGraphQlClientInterface $client,
    ) {}

    /**
     * Live Shopify Admin search (no local customer mirror refresh).
     *
     * @return list<array{gid: string, display_name: string|null, email: string|null, legacy_numeric_id: string|null}>
     */
    public function suggest(string $query, int $limit = 8): array
    {
        $query = trim($query);
        if ($query === '') {
            return [];
        }

        $limit = max(1, min(20, $limit));
        $shopifyQuery = $this->shopifySearchQuery($query);

        $response = $this->client->query(ShopifyAdminGraphQlQueries::CUSTOMERS_SEARCH, [
            'first' => $limit,
            'query' => $shopifyQuery,
        ]);

        $nodes = $response['data']['customers']['nodes'] ?? null;
        if (! is_array($nodes)) {
            throw new ShopifyGraphQlException('Shopify customers search response missing nodes.');
        }

        $items = [];
        foreach ($nodes as $node) {
            if (! is_array($node)) {
                continue;
            }

            $mapped = $this->mapNode($node);
            if ($mapped !== null) {
                $items[] = $mapped;
            }
        }

        return $items;
    }

    private function shopifySearchQuery(string $query): string
    {
        if (str_contains($query, '@')) {
            return 'email:'.str_replace('"', '\\"', $query);
        }

        $parts = preg_split('/\s+/', $query) ?: [];
        $parts = array_values(array_filter(array_map('trim', $parts), static fn (string $p): bool => $p !== ''));
        if (count($parts) === 1) {
            return $parts[0];
        }

        return implode(' ', array_map(static fn (string $p): string => str_replace('"', '\\"', $p), $parts));
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array{gid: string, display_name: string|null, email: string|null, legacy_numeric_id: string|null}|null
     */
    private function mapNode(array $node): ?array
    {
        $gid = isset($node['id']) && is_string($node['id']) ? trim($node['id']) : '';
        if ($gid === '') {
            return null;
        }

        $email = null;
        $dea = $node['defaultEmailAddress'] ?? null;
        if (is_array($dea) && isset($dea['emailAddress']) && is_string($dea['emailAddress'])) {
            $email = trim($dea['emailAddress']);
        }

        return [
            'gid' => $gid,
            'display_name' => isset($node['displayName']) && is_string($node['displayName'])
                ? trim($node['displayName'])
                : null,
            'email' => $email !== '' ? $email : null,
            'legacy_numeric_id' => ShopifyGraphQlNodeParser::legacyString($node['legacyResourceId'] ?? null),
        ];
    }
}
