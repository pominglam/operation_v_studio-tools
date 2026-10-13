<?php

declare(strict_types=1);

namespace App\Services\Shopify\Admin\Write;

use App\Contracts\Shopify\ShopifyAdminGraphQlClientInterface;
use App\Exceptions\Shopify\ShopifyGraphQlException;
use App\Models\Product;
use App\Services\Shopify\Admin\GraphQl\ShopifyAdminGraphQlMutations;
use App\Services\Shopify\Admin\GraphQl\ShopifyAdminGraphQlQueries;
use App\Support\MerchantCenter\MerchantCenterLaunchEligibility;
use App\Support\Shopify\ShopifyProductPublicationContract;
use Illuminate\Support\Facades\Log;

final class ShopifyPublicVendorOnlyUpdateService
{
    public function __construct(
        private readonly ShopifyAdminGraphQlClientInterface $client,
        private readonly ShopifyWriteScopeGuard $scopeGuard,
        private readonly MerchantCenterLaunchEligibility $launchEligibility,
    ) {}

    /**
     * @return array<string, mixed>|null snapshot before update
     */
    public function fetchVerificationSnapshot(string $productGid): ?array
    {
        $response = $this->client->query(ShopifyAdminGraphQlQueries::PRODUCT_MERCHANT_VERIFY, [
            'id' => $productGid,
        ]);
        $product = is_array($response['data']['product'] ?? null) ? $response['data']['product'] : null;

        return is_array($product) ? $product : null;
    }

    public function updateVendorForBatchProduct(Product $product, string $productGid, string $approvedVendor): void
    {
        $this->scopeGuard->assertWriteProductsScope();

        if ($this->launchEligibility->isOpenStorePreorder((int) $product->id)) {
            throw new ShopifyGraphQlException("SKU {$product->sku} is an open store preorder.");
        }

        $resolved = $this->launchEligibility->proposedShopifyVendor($product);
        if ($resolved === null || $resolved !== $approvedVendor) {
            throw new ShopifyGraphQlException("SKU {$product->sku} resolver vendor mismatch.");
        }

        ShopifyProductPublicationContract::assertPublicVendor($approvedVendor, 'productUpdate.vendor');

        Log::channel('shopify')->info('shopify.write.public_vendor_only.start', [
            'sku' => $product->sku,
            'product_gid' => $productGid,
            'vendor' => $approvedVendor,
        ]);

        $response = $this->client->query(ShopifyAdminGraphQlMutations::PRODUCT_UPDATE, [
            'input' => [
                'id' => $productGid,
                'vendor' => $approvedVendor,
            ],
        ]);

        $payload = is_array($response['data']['productUpdate'] ?? null)
            ? $response['data']['productUpdate']
            : null;
        if ($payload === null) {
            throw new ShopifyGraphQlException('Shopify productUpdate returned no payload.');
        }

        /** @var array<int, array{message?: mixed}> $userErrors */
        $userErrors = is_array($payload['userErrors'] ?? null) ? $payload['userErrors'] : [];
        if ($userErrors !== []) {
            $messages = array_filter(array_map(
                static fn (array $error): string => is_string($error['message'] ?? null) ? trim($error['message']) : '',
                $userErrors,
            ));
            throw new ShopifyGraphQlException(
                $messages !== [] ? implode('; ', $messages) : 'Shopify productUpdate returned user errors.',
            );
        }
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public function assertOnlyVendorChanged(array $before, array $after, string $expectedVendor): void
    {
        if (($after['vendor'] ?? null) !== $expectedVendor) {
            throw new ShopifyGraphQlException('Vendor did not update to expected public brand.');
        }

        foreach (['handle', 'title', 'productType', 'descriptionHtml'] as $field) {
            if (($before[$field] ?? null) !== ($after[$field] ?? null)) {
                throw new ShopifyGraphQlException("Unexpected change to {$field} during vendor-only update.");
            }
        }

        $beforeTags = is_array($before['tags'] ?? null) ? $before['tags'] : [];
        $afterTags = is_array($after['tags'] ?? null) ? $after['tags'] : [];
        if ($beforeTags !== $afterTags) {
            throw new ShopifyGraphQlException('Unexpected tag change during vendor-only update.');
        }

        $beforeVariants = is_array($before['variants']['nodes'] ?? null) ? $before['variants']['nodes'] : [];
        $afterVariants = is_array($after['variants']['nodes'] ?? null) ? $after['variants']['nodes'] : [];
        if (count($beforeVariants) !== count($afterVariants)) {
            throw new ShopifyGraphQlException('Unexpected variant count change during vendor-only update.');
        }

        foreach ($beforeVariants as $index => $beforeVariant) {
            $afterVariant = is_array($afterVariants[$index] ?? null) ? $afterVariants[$index] : [];
            foreach (['sku', 'barcode', 'price', 'compareAtPrice', 'inventoryQuantity'] as $field) {
                if (($beforeVariant[$field] ?? null) !== ($afterVariant[$field] ?? null)) {
                    throw new ShopifyGraphQlException("Unexpected variant {$field} change during vendor-only update.");
                }
            }
        }
    }
}
