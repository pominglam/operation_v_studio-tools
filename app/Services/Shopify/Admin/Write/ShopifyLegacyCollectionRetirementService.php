<?php

declare(strict_types=1);

namespace App\Services\Shopify\Admin\Write;

use App\Contracts\Shopify\ShopifyAdminGraphQlClientInterface;
use App\Exceptions\Shopify\ShopifyGraphQlException;
use App\Services\Shopify\Admin\GraphQl\ShopifyAdminGraphQlMutations;
use App\Services\Shopify\Admin\GraphQl\ShopifyAdminGraphQlQueries;

final class ShopifyLegacyCollectionRetirementService
{
    /**
     * Handles not in {@see \App\Support\Products\Storefront\ModelKitShelfCatalog} — Shopify-only orphans.
     *
     * @var array<string, string> legacy handle => canonical handle
     */
    public const RETIREMENT_MAP = [
        '30mm' => '30-minutes-missions',
        '30ms' => '30-minutes-sisters',
        '30mm-armored-core' => '30-minutes-armored-core',
    ];

    public function __construct(
        private readonly ShopifyAdminGraphQlClientInterface $client,
        private readonly ShopifyWriteScopeGuard $scopeGuard,
    ) {}

    /**
     * @return array{handle: string, gid: string|null, title: string|null, product_count: int|null}
     */
    public function snapshotByHandle(string $handle): array
    {
        $response = $this->client->query(ShopifyAdminGraphQlQueries::COLLECTION_BY_HANDLE, [
            'handle' => $handle,
        ]);
        $collection = is_array($response['data']['collectionByHandle'] ?? null)
            ? $response['data']['collectionByHandle']
            : null;

        if ($collection === null) {
            return [
                'handle' => $handle,
                'gid' => null,
                'title' => null,
                'product_count' => null,
            ];
        }

        $count = $collection['productsCount']['count'] ?? null;

        return [
            'handle' => $handle,
            'gid' => is_string($collection['id'] ?? null) ? $collection['id'] : null,
            'title' => is_string($collection['title'] ?? null) ? $collection['title'] : null,
            'product_count' => is_int($count) ? $count : (is_numeric($count) ? (int) $count : null),
        ];
    }

    public function ensureRedirect(string $legacyHandle, string $canonicalHandle): string
    {
        $this->scopeGuard->assertWriteOnlineStoreNavigationScope();

        $path = '/collections/'.$legacyHandle;
        $target = '/collections/'.$canonicalHandle;

        $response = $this->client->query(ShopifyAdminGraphQlMutations::URL_REDIRECT_CREATE, [
            'urlRedirect' => [
                'path' => $path,
                'target' => $target,
            ],
        ]);

        $payload = is_array($response['data']['urlRedirectCreate'] ?? null)
            ? $response['data']['urlRedirectCreate']
            : null;
        if ($payload === null) {
            throw new ShopifyGraphQlException('urlRedirectCreate returned no payload.');
        }

        /** @var list<array{message?: mixed}> $userErrors */
        $userErrors = is_array($payload['userErrors'] ?? null) ? $payload['userErrors'] : [];
        if ($userErrors !== []) {
            $messages = array_filter(array_map(
                static fn (array $error): string => is_string($error['message'] ?? null) ? trim($error['message']) : '',
                $userErrors,
            ));
            $joined = $messages !== [] ? implode('; ', $messages) : 'urlRedirectCreate user errors.';
            if (str_contains(strtolower($joined), 'already') || str_contains(strtolower($joined), 'taken')) {
                return 'exists';
            }

            throw new ShopifyGraphQlException($joined);
        }

        $redirect = is_array($payload['urlRedirect'] ?? null) ? $payload['urlRedirect'] : null;
        $id = is_string($redirect['id'] ?? null) ? $redirect['id'] : '';

        return $id !== '' ? $id : 'created';
    }

    public function deleteCollectionByGid(string $collectionGid): void
    {
        $this->scopeGuard->assertWriteProductsScope();

        $response = $this->client->query(ShopifyAdminGraphQlMutations::COLLECTION_DELETE, [
            'input' => [
                'id' => $collectionGid,
            ],
        ]);

        $payload = is_array($response['data']['collectionDelete'] ?? null)
            ? $response['data']['collectionDelete']
            : null;
        if ($payload === null) {
            throw new ShopifyGraphQlException('collectionDelete returned no payload.');
        }

        /** @var list<array{message?: mixed}> $userErrors */
        $userErrors = is_array($payload['userErrors'] ?? null) ? $payload['userErrors'] : [];
        if ($userErrors !== []) {
            $messages = array_filter(array_map(
                static fn (array $error): string => is_string($error['message'] ?? null) ? trim($error['message']) : '',
                $userErrors,
            ));
            throw new ShopifyGraphQlException(
                $messages !== [] ? implode('; ', $messages) : 'collectionDelete user errors.',
            );
        }
    }
}
