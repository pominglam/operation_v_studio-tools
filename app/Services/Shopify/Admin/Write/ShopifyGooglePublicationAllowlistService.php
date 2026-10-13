<?php

declare(strict_types=1);

namespace App\Services\Shopify\Admin\Write;

use App\Contracts\Shopify\ShopifyAdminGraphQlClientInterface;
use App\Exceptions\Shopify\ShopifyGraphQlException;
use App\Services\Shopify\Admin\GraphQl\ShopifyAdminGraphQlMutations;
use App\Services\Shopify\Admin\GraphQl\ShopifyAdminGraphQlQueries;
use Illuminate\Support\Facades\Log;

/**
 * Publishes only explicitly approved products to the Google & YouTube publication.
 */
final class ShopifyGooglePublicationAllowlistService
{
    public function __construct(
        private readonly ShopifyAdminGraphQlClientInterface $client,
        private readonly ShopifyWriteScopeGuard $scopeGuard,
        private readonly ShopifyPublicationScopeFilter $scopeFilter,
    ) {}

    public function googlePublicationId(): ?string
    {
        $targetName = $this->scopeFilter->googlePublicationName();
        $after = null;
        do {
            $response = $this->client->query(ShopifyAdminGraphQlQueries::PUBLICATIONS_PAGE, [
                'first' => 50,
                'after' => $after,
            ]);
            $conn = is_array($response['data']['publications'] ?? null)
                ? $response['data']['publications']
                : null;
            if ($conn === null) {
                break;
            }
            foreach (is_array($conn['nodes'] ?? null) ? $conn['nodes'] : [] as $node) {
                if (! is_array($node)) {
                    continue;
                }
                $name = is_string($node['name'] ?? null) ? trim($node['name']) : '';
                $id = is_string($node['id'] ?? null) ? trim($node['id']) : '';
                if ($name === $targetName && $id !== '') {
                    return $id;
                }
            }
            $pageInfo = is_array($conn['pageInfo'] ?? null) ? $conn['pageInfo'] : [];
            $after = ($pageInfo['hasNextPage'] ?? false) === true
                && is_string($pageInfo['endCursor'] ?? null)
                ? $pageInfo['endCursor']
                : null;
        } while ($after !== null);

        return null;
    }

    public function publishProductGid(string $shopifyProductGid, string $skuForLog = ''): void
    {
        $this->scopeGuard->assertWritePublicationsScope();
        $publicationId = $this->googlePublicationId();
        if ($publicationId === null) {
            throw new ShopifyGraphQlException('Google & YouTube publication not found.');
        }

        Log::channel('shopify')->info('shopify.write.publish_google_allowlist.start', [
            'sku' => $skuForLog,
            'product_gid' => $shopifyProductGid,
            'publication_id' => $publicationId,
        ]);

        $response = $this->client->query(ShopifyAdminGraphQlMutations::PUBLISHABLE_PUBLISH, [
            'id' => $shopifyProductGid,
            'input' => [['publicationId' => $publicationId]],
        ]);

        $payload = is_array($response['data']['publishablePublish'] ?? null)
            ? $response['data']['publishablePublish']
            : null;
        if ($payload === null) {
            throw new ShopifyGraphQlException('Shopify publishablePublish returned no payload.');
        }

        /** @var array<int, array{message?: mixed}> $userErrors */
        $userErrors = is_array($payload['userErrors'] ?? null) ? $payload['userErrors'] : [];
        if ($userErrors !== []) {
            $messages = array_filter(array_map(
                static fn (array $error): string => is_string($error['message'] ?? null) ? trim($error['message']) : '',
                $userErrors,
            ));
            throw new ShopifyGraphQlException(
                $messages !== [] ? implode('; ', $messages) : 'Shopify publishablePublish returned user errors.',
            );
        }
    }

    public function unpublishProductGid(string $shopifyProductGid, string $skuForLog = ''): void
    {
        $this->scopeGuard->assertWritePublicationsScope();
        $publicationId = $this->googlePublicationId();
        if ($publicationId === null) {
            throw new ShopifyGraphQlException('Google & YouTube publication not found.');
        }

        Log::channel('shopify')->info('shopify.write.unpublish_google_allowlist.start', [
            'sku' => $skuForLog,
            'product_gid' => $shopifyProductGid,
            'publication_id' => $publicationId,
        ]);

        $response = $this->client->query(ShopifyAdminGraphQlMutations::PUBLISHABLE_UNPUBLISH, [
            'id' => $shopifyProductGid,
            'input' => [['publicationId' => $publicationId]],
        ]);

        $payload = is_array($response['data']['publishableUnpublish'] ?? null)
            ? $response['data']['publishableUnpublish']
            : null;
        if ($payload === null) {
            throw new ShopifyGraphQlException('Shopify publishableUnpublish returned no payload.');
        }

        /** @var array<int, array{message?: mixed}> $userErrors */
        $userErrors = is_array($payload['userErrors'] ?? null) ? $payload['userErrors'] : [];
        if ($userErrors !== []) {
            $messages = array_filter(array_map(
                static fn (array $error): string => is_string($error['message'] ?? null) ? trim($error['message']) : '',
                $userErrors,
            ));
            throw new ShopifyGraphQlException(
                $messages !== [] ? implode('; ', $messages) : 'Shopify publishableUnpublish returned user errors.',
            );
        }
    }
}
