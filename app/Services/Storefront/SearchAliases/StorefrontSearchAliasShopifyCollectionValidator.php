<?php

declare(strict_types=1);

namespace App\Services\Storefront\SearchAliases;

use App\Contracts\Shopify\ShopifyAdminGraphQlClientInterface;
use App\Contracts\Storefront\StorefrontSearchAliasCollectionValidatorInterface;
use App\Services\Shopify\Admin\GraphQl\ShopifyAdminGraphQlQueries;
use App\Services\Storefront\SearchAliases\Exceptions\StorefrontSearchAliasValidationException;
use App\Support\Storefront\StorefrontSearchAliasCollectionHandle;
use Illuminate\Support\Facades\Http;

final class StorefrontSearchAliasShopifyCollectionValidator implements StorefrontSearchAliasCollectionValidatorInterface
{
    public function __construct(
        private readonly ShopifyAdminGraphQlClientInterface $client,
    ) {}

    public function assertCollectionAvailableOnOnlineStore(string $handle): void
    {
        $response = $this->client->query(ShopifyAdminGraphQlQueries::COLLECTION_BY_HANDLE, [
            'handle' => $handle,
        ]);

        $node = is_array($response['data']['collectionByHandle'] ?? null)
            ? $response['data']['collectionByHandle']
            : null;

        if ($node === null || ! isset($node['id'])) {
            throw new StorefrontSearchAliasValidationException(
                'Collection was not found in Shopify for handle "'.$handle.'".',
            );
        }

        $baseUrl = rtrim((string) config('storefront_classification.storefront_base_url', ''), '/');
        if ($baseUrl === '') {
            throw new StorefrontSearchAliasValidationException(
                'Storefront base URL is not configured; cannot verify Online Store availability.',
            );
        }

        $path = StorefrontSearchAliasCollectionHandle::collectionPath($handle);
        $storefrontResponse = Http::timeout(15)
            ->withOptions(['allow_redirects' => true])
            ->get($baseUrl.$path);

        if (! $storefrontResponse->successful()) {
            throw new StorefrontSearchAliasValidationException(
                'Collection "'.$handle.'" is not reachable on the Online Store ('.$path.').',
            );
        }
    }
}
