<?php

declare(strict_types=1);

namespace App\Services\Shopify\Admin\Write;

use App\DAL\StorePreorders\StorePreorderRepository;
use App\Models\Product;
use App\Services\StorePreorders\StorePreorderShopifyPushOverride;
use App\Services\StorePreorders\StorePreorderStorefrontEligibility;
use App\Support\Products\Storefront\ProductStorefrontClassifier;
use App\Support\Products\Storefront\StorefrontClassification;
use App\Support\Products\Storefront\StorefrontTag;
use Illuminate\Support\Facades\DB;

final class ShopifyProductPushTagsResolver
{
    public function __construct(
        private readonly ProductStorefrontClassifier $classifier,
        private readonly StorePreorderRepository $offers,
        private readonly StorePreorderStorefrontEligibility $storefrontEligibility,
    ) {}

    /**
     * Tags to send on productSet, or null when Shopify tags should be left unchanged.
     *
     * @return array<int, string>|null
     */
    public function tagsForProductSet(
        Product $product,
        ?string $productGid,
        bool $isUpdate,
        bool $isInfoPush,
    ): ?array {
        if ($isUpdate && ! $isInfoPush) {
            if ($this->shouldPatchBandaiPosModelKitTags($product, $productGid)) {
                $classification = $this->classifier->classify($product);
                $existing = $productGid !== null ? $this->existingTags($productGid) : [];
                $openStorePreorder = StorePreorderShopifyPushOverride::forProduct($product) !== null;

                return $this->withStorePreorderTag(
                    $product,
                    $this->mergeForPush($existing, $classification),
                    $openStorePreorder,
                );
            }

            return null;
        }

        $classification = $this->classifier->classify($product);
        $openStorePreorder = StorePreorderShopifyPushOverride::forProduct($product) !== null;

        if ($classification->storefrontTags === []) {
            if ($isInfoPush && $classification->shopifyTags !== []) {
                if (! $isUpdate) {
                    return $this->withStorePreorderTag($product, $classification->shopifyTags, $openStorePreorder);
                }

                $existing = $productGid !== null ? $this->existingTags($productGid) : [];

                return $this->withStorePreorderTag(
                    $product,
                    $this->mergeTagLists($existing, $classification->shopifyTags),
                    $openStorePreorder,
                );
            }

            if ($openStorePreorder || $this->storefrontEligibility->shouldExposeAsStorePreorder($product)) {
                $existing = $productGid !== null ? $this->existingTags($productGid) : [];

                return $this->mergeTagLists($existing, [StorefrontTag::STORE_PREORDER]);
            }

            if ($this->offers->existsForProductId((int) $product->id)) {
                $existing = $productGid !== null ? $this->existingTags($productGid) : [];

                return $this->withoutStorePreorderTag($existing);
            }

            return null;
        }

        $existing = $productGid !== null ? $this->existingTags($productGid) : [];

        return $this->withStorePreorderTag($product, $this->mergeForPush($existing, $classification), $openStorePreorder);
    }

    /**
     * @param  array<int, string>  $tags
     * @return array<int, string>
     */
    private function withStorePreorderTag(Product $product, array $tags, bool $forceOpenOfferTag = false): array
    {
        if ($forceOpenOfferTag || $this->storefrontEligibility->shouldExposeAsStorePreorder($product)) {
            return $this->mergeTagLists($tags, [StorefrontTag::STORE_PREORDER]);
        }

        return $this->withoutStorePreorderTag($tags);
    }

    /**
     * @param  array<int, string>  $tags
     * @return array<int, string>
     */
    private function withoutStorePreorderTag(array $tags): array
    {
        $needle = strtolower(StorefrontTag::STORE_PREORDER);

        return array_values(array_filter(
            $tags,
            static fn (string $tag): bool => strtolower(trim($tag)) !== $needle,
        ));
    }

    /**
     * @return array<int, string>
     */
    private function shouldPatchBandaiPosModelKitTags(Product $product, ?string $productGid): bool
    {
        if (! $this->isBandaiSpiritsModelKit($product)) {
            return false;
        }

        if ($productGid === null || trim($productGid) === '') {
            return true;
        }

        $existing = $this->existingTags($productGid);

        return ! $this->tagListContains($existing, StorefrontTag::POS_BANDAI_MODEL_KIT);
    }

    private function isBandaiSpiritsModelKit(Product $product): bool
    {
        if (mb_strtolower(trim((string) ($product->manufacturer ?? ''))) !== 'bandai spirits') {
            return false;
        }

        if (mb_strtolower(trim((string) ($product->department ?? ''))) === 'model kits') {
            return true;
        }

        return mb_strtolower(trim((string) $product->main_type)) === 'model kit';
    }

    /**
     * @param  array<int, string>  $tags
     */
    private function tagListContains(array $tags, string $needle): bool
    {
        $needleKey = strtolower(trim($needle));
        if ($needleKey === '') {
            return false;
        }

        foreach ($tags as $tag) {
            if (strtolower(trim((string) $tag)) === $needleKey) {
                return true;
            }
        }

        return false;
    }

    private function mergeForPush(array $existing, StorefrontClassification $classification): array
    {
        $legacyKeys = [];
        foreach ($classification->legacyTags as $tag) {
            $legacyKeys[strtolower(trim($tag))] = true;
        }

        $kept = [];
        foreach ($existing as $tag) {
            $tag = trim((string) $tag);
            if ($tag === '' || isset($legacyKeys[strtolower($tag)])) {
                continue;
            }

            if (str_starts_with(strtolower($tag), 'mk:')) {
                continue;
            }

            if (str_starts_with(strtolower($tag), 'misc:')) {
                continue;
            }

            $kept[] = $tag;
        }

        return $this->mergeTagLists($kept, $classification->shopifyTags);
    }

    /**
     * @return array<int, string>
     */
    private function existingTags(string $productGid): array
    {
        $raw = DB::table('shopify_products')
            ->where('gid', $productGid)
            ->value('payload_json');

        if (! is_string($raw) || trim($raw) === '') {
            return [];
        }

        $payload = json_decode($raw, true);
        if (! is_array($payload)) {
            return [];
        }

        $tags = $payload['tags'] ?? [];
        if (is_string($tags)) {
            $tags = array_map('trim', explode(',', $tags));
        }

        if (! is_array($tags)) {
            return [];
        }

        return array_values(array_filter(array_map(
            static fn (mixed $tag): string => trim((string) $tag),
            $tags,
        ), static fn (string $tag): bool => $tag !== ''));
    }

    /**
     * @param  array<int, string>  $base
     * @param  array<int, string>  $additional
     * @return array<int, string>
     */
    private function mergeTagLists(array $base, array $additional): array
    {
        $out = [];
        $seen = [];

        foreach ([...$base, ...$additional] as $tag) {
            $tag = trim((string) $tag);
            if ($tag === '') {
                continue;
            }

            $key = strtolower($tag);
            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $out[] = $tag;
        }

        return $out;
    }
}
