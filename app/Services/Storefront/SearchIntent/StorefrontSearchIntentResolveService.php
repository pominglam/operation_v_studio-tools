<?php

declare(strict_types=1);

namespace App\Services\Storefront\SearchIntent;

use App\Services\Storefront\SearchAliases\StorefrontSearchQueryNormalizeService;
use App\Support\Storefront\StorefrontSearchAliasKey;
use App\Support\Storefront\StorefrontSearchGradeKitQuery;
use App\Support\Storefront\StorefrontSearchGradeOnlyBrowse;
use App\Support\Storefront\StorefrontSearchMsSynonymCatalog;
use App\Support\Storefront\StorefrontSearchProductTitleGuard;
use App\Support\Storefront\StorefrontSearchProductTokenQuery;
use App\Support\Storefront\StorefrontSearchResolverMode;
use App\Support\Storefront\StorefrontSearchSublineKitQuery;
use App\Support\Storefront\StorefrontSearchTaxonomyOnlyHop;

final class StorefrontSearchIntentResolveService
{
    public function __construct(
        private readonly StorefrontSearchQueryNormalizeService $normalize,
        private readonly StorefrontSearchIntentLexiconBuilder $lexiconBuilder,
        private readonly StorefrontSearchTaxonomyIndexBuilder $taxonomyIndex,
    ) {}

    /**
     * @param  array<string, string|array{canonical_query?: string, exact_destination?: string}>  $aliasEntries
     * @return array{
     *     original_query: string,
     *     canonical_query: string,
     *     matched_alias: string|null,
     *     exact_destination: string|null,
     *     phrase_shaped: bool,
     *     resolver_strategy: string,
     *     resolver_payload: array<string, mixed>
     * }
     */
    public function resolve(
        string $rawQuery,
        array $aliasEntries,
        StorefrontSearchResolverMode $mode = StorefrontSearchResolverMode::LegacyV2,
    ): array {
        if ($mode === StorefrontSearchResolverMode::ShopifyNative) {
            return $this->enrich([
                'original_query' => $rawQuery,
                'canonical_query' => trim($rawQuery),
                'matched_alias' => null,
                'exact_destination' => null,
                'phrase_shaped' => false,
            ], 'shopify_native', []);
        }

        if ($mode === StorefrontSearchResolverMode::TaxonomyV3) {
            return $this->resolveTaxonomyV3($rawQuery, $aliasEntries);
        }

        return $this->resolveLegacyV2($rawQuery, $aliasEntries);
    }

    /**
     * @param  array<string, string|array{canonical_query?: string, exact_destination?: string}>  $aliasEntries
     * @return array<string, mixed>
     */
    private function resolveLegacyV2(string $rawQuery, array $aliasEntries): array
    {
        $phraseKey = StorefrontSearchProductTokenQuery::normalizePhraseKey(trim($rawQuery));
        if ($phraseKey === '') {
            $phraseKey = StorefrontSearchAliasKey::fromAlias(trim($rawQuery));
        }

        if ($this->shouldUseMsProductTokenSearch($phraseKey, trim($rawQuery))) {
            $filterKey = StorefrontSearchProductTokenQuery::filterPhraseKey($phraseKey);
            $kitQuery = StorefrontSearchProductTokenQuery::shopifyKitQuery($filterKey);

            return $this->enrich([
                'original_query' => $rawQuery,
                'canonical_query' => $kitQuery,
                'matched_alias' => null,
                'exact_destination' => null,
                'phrase_shaped' => true,
            ], 'product_token_search', [
                'phrase_key' => $phraseKey,
                'display_query' => trim($rawQuery),
                'filter_phrase_key' => $filterKey,
            ]);
        }

        // Algorithm v2: taxonomy-only → collection hop (types / brand+type combos with known shelves).
        $taxonomyHop = StorefrontSearchTaxonomyOnlyHop::destinationForPhraseKey($phraseKey);
        if ($taxonomyHop !== null) {
            return $this->enrich([
                'original_query' => $rawQuery,
                'canonical_query' => trim($rawQuery),
                'matched_alias' => null,
                'exact_destination' => $taxonomyHop,
                'phrase_shaped' => false,
            ], 'taxonomy_only_hop', [
                'phrase_key' => $phraseKey,
                'destination' => $taxonomyHop,
            ]);
        }

        $gradeOnly = StorefrontSearchGradeOnlyBrowse::mkGradeForPhraseKey($phraseKey);
        if ($gradeOnly !== null) {
            return $this->enrich([
                'original_query' => $rawQuery,
                'canonical_query' => StorefrontSearchGradeOnlyBrowse::shopifyBootstrapQuery($gradeOnly),
                'matched_alias' => null,
                'exact_destination' => null,
                'phrase_shaped' => false,
            ], 'grade_only_search', [
                'phrase_key' => $phraseKey,
                'display_query' => trim($rawQuery),
                'mk_grade' => $gradeOnly,
            ]);
        }

        if (StorefrontSearchProductTitleGuard::isTitleGuardStrategyPhraseKey($phraseKey)
            || StorefrontSearchProductTitleGuard::isTitleGuardStrategyPhraseKey(StorefrontSearchAliasKey::fromAlias(trim($rawQuery)))) {
            $shaped = $this->normalize->applyPhraseShape(trim($rawQuery));

            return $this->enrich([
                'original_query' => $rawQuery,
                'canonical_query' => $shaped['query'],
                'matched_alias' => null,
                'exact_destination' => null,
                'phrase_shaped' => $shaped['shaped'],
            ], 'product_title_guard', ['phrase_key' => $phraseKey]);
        }

        $base = $this->normalize->resolve($rawQuery, $aliasEntries);
        if ($base['matched_alias'] !== null) {
            return $this->enrich($base, 'alias', ['alias_key' => $base['matched_alias']]);
        }

        if (StorefrontSearchSublineKitQuery::isMixedSublineKitQuery($phraseKey)) {
            $kitQuery = StorefrontSearchSublineKitQuery::shopifyKitQuery($phraseKey);

            return $this->enrich([
                'original_query' => $base['original_query'],
                'canonical_query' => $kitQuery,
                'matched_alias' => null,
                'exact_destination' => null,
                'phrase_shaped' => false,
            ], 'subline_kit_search', [
                'phrase_key' => $phraseKey,
                'display_query' => trim($rawQuery),
                'filter_phrase_key' => StorefrontSearchSublineKitQuery::filterPhraseKey($phraseKey),
            ]);
        }

        if (StorefrontSearchGradeKitQuery::isMixedGradeKitQuery($phraseKey)) {
            $kitQuery = StorefrontSearchGradeKitQuery::shopifyKitQuery($phraseKey);

            return $this->enrich([
                'original_query' => $base['original_query'],
                'canonical_query' => $kitQuery,
                'matched_alias' => null,
                'exact_destination' => null,
                'phrase_shaped' => false,
            ], 'grade_kit_search', [
                'phrase_key' => $phraseKey,
                'display_query' => trim($rawQuery),
                'filter_phrase_key' => StorefrontSearchGradeKitQuery::filterPhraseKey($phraseKey),
            ]);
        }

        $lexicon = $this->lexiconBuilder->buildPayload();
        $entry = $this->matchLexiconEntry($phraseKey, $lexicon['entries']);
        if ($entry !== null && $this->shouldRouteEntryToCollection($entry, $phraseKey) && ! StorefrontSearchProductTitleGuard::isGuardedPhraseKey($phraseKey)) {
            return $this->enrich([
                'original_query' => $base['original_query'],
                'canonical_query' => $entry['title'],
                'matched_alias' => null,
                'exact_destination' => $entry['collection'],
                'phrase_shaped' => false,
            ], 'compositional_shelf', [
                'slot' => $entry['slot'],
                'handle' => $entry['handle'],
                'matched_key' => $phraseKey,
            ]);
        }

        if ($entry !== null) {
            $rewrite = $entry['title'];
            $shaped = $this->normalize->applyPhraseShape($rewrite);

            return $this->enrich([
                'original_query' => $base['original_query'],
                'canonical_query' => $shaped['query'],
                'matched_alias' => null,
                'exact_destination' => null,
                'phrase_shaped' => $shaped['shaped'],
            ], 'compositional_rewrite', [
                'slot' => $entry['slot'],
                'handle' => $entry['handle'],
            ]);
        }

        if ($base['phrase_shaped']) {
            return $this->enrich($base, 'phrase_shape', []);
        }

        if (StorefrontSearchProductTokenQuery::isProductTokenQuery($phraseKey)) {
            $kitQuery = StorefrontSearchProductTokenQuery::shopifyKitQuery($phraseKey);

            return $this->enrich([
                'original_query' => $base['original_query'],
                'canonical_query' => $kitQuery,
                'matched_alias' => null,
                'exact_destination' => null,
                'phrase_shaped' => true,
            ], 'product_token_search', [
                'phrase_key' => $phraseKey,
                'display_query' => trim($rawQuery),
                'filter_phrase_key' => StorefrontSearchProductTokenQuery::filterPhraseKey($phraseKey),
            ]);
        }

        return $this->enrich($base, 'passthrough', []);
    }

    /**
     * @param  array<string, string|array{canonical_query?: string, exact_destination?: string}>  $aliasEntries
     * @return array<string, mixed>
     */
    private function resolveTaxonomyV3(string $rawQuery, array $aliasEntries): array
    {
        $phraseKey = StorefrontSearchProductTokenQuery::normalizePhraseKey(trim($rawQuery));
        if ($phraseKey === '') {
            $phraseKey = StorefrontSearchAliasKey::fromAlias(trim($rawQuery));
        }

        if ($this->shouldUseMsProductTokenSearch($phraseKey, trim($rawQuery))) {
            $filterKey = StorefrontSearchProductTokenQuery::filterPhraseKey($phraseKey);
            $kitQuery = StorefrontSearchProductTokenQuery::shopifyKitQuery($filterKey);

            return $this->enrich([
                'original_query' => $rawQuery,
                'canonical_query' => $kitQuery,
                'matched_alias' => null,
                'exact_destination' => null,
                'phrase_shaped' => true,
            ], 'product_token_search', [
                'phrase_key' => $phraseKey,
                'display_query' => trim($rawQuery),
                'filter_phrase_key' => $filterKey,
            ]);
        }

        $baseAliasFirst = $this->normalize->resolve($rawQuery, $aliasEntries);
        if ($baseAliasFirst['matched_alias'] !== null) {
            return $this->enrich($baseAliasFirst, 'alias', ['alias_key' => $baseAliasFirst['matched_alias']]);
        }

        $index = $this->taxonomyIndexForResolve();
        if (isset($index[$phraseKey]) && ! $this->queryHasExtraTokensBeyondPhraseKey(trim($rawQuery), $phraseKey)) {
            $hit = $index[$phraseKey];

            return $this->enrich([
                'original_query' => $rawQuery,
                'canonical_query' => $hit['title'],
                'matched_alias' => null,
                'exact_destination' => $hit['destination'],
                'phrase_shaped' => false,
            ], 'taxonomy_index_hop', [
                'phrase_key' => $phraseKey,
                'destination' => $hit['destination'],
                'dimension' => $hit['dimension'],
                'handle' => $hit['handle'],
            ]);
        }

        return $this->resolveLegacyV2($rawQuery, $aliasEntries);
    }

    /**
     * @return array<string, array{destination: string, title: string, slot: string, handle: string, dimension: string}>
     */
    private function taxonomyIndexForResolve(): array
    {
        $payload = $this->lexiconBuilder->buildPayload();

        return $payload['taxonomy_index_by_phrase_key'] ?? [];
    }

    private function queryHasExtraTokensBeyondPhraseKey(string $rawQuery, string $phraseKey): bool
    {
        $normalizedQuery = StorefrontSearchProductTokenQuery::normalizePhraseKey($rawQuery);

        return $normalizedQuery !== $phraseKey;
    }

    private function shouldUseMsProductTokenSearch(string $phraseKey, string $rawQueryTrimmed): bool
    {
        if (StorefrontSearchProductTitleGuard::isTitleGuardStrategyPhraseKey($phraseKey)
            || StorefrontSearchProductTitleGuard::isTitleGuardStrategyPhraseKey(StorefrontSearchAliasKey::fromAlias($rawQueryTrimmed))) {
            return false;
        }

        return StorefrontSearchProductTokenQuery::isProductTokenQuery($phraseKey)
            && StorefrontSearchMsSynonymCatalog::preferredProductToken($phraseKey) !== null;
    }

    /**
     * @param  array{
     *     original_query: string,
     *     canonical_query: string,
     *     matched_alias: string|null,
     *     exact_destination: string|null,
     *     phrase_shaped: bool
     * } $base
     * @param  array<string, mixed>  $payload
     * @return array{
     *     original_query: string,
     *     canonical_query: string,
     *     matched_alias: string|null,
     *     exact_destination: string|null,
     *     phrase_shaped: bool,
     *     resolver_strategy: string,
     *     resolver_payload: array<string, mixed>
     * }
     */
    private function enrich(array $base, string $strategy, array $payload): array
    {
        return [
            ...$base,
            'resolver_strategy' => $strategy,
            'resolver_payload' => $payload,
        ];
    }

    /**
     * @param  list<array{keys: list<string>, slot: string, handle: string, title: string, collection: string}>  $entries
     * @return array{keys: list<string>, slot: string, handle: string, title: string, collection: string}|null
     */
    private function matchLexiconEntry(string $phraseKey, array $entries): ?array
    {
        if ($phraseKey === '') {
            return null;
        }

        foreach ($entries as $entry) {
            foreach ($entry['keys'] as $key) {
                if ($key === $phraseKey) {
                    return $entry;
                }
            }
        }

        return null;
    }

    /**
     * @param  array{slot: string, handle: string, title: string, collection: string}  $entry
     */
    private function shouldRouteEntryToCollection(array $entry, string $phraseKey): bool
    {
        $slot = $entry['slot'];
        if ($slot === 'series' || $slot === 'brand' || $slot === 'line' || $slot === 'franchise') {
            return true;
        }

        // Grade / series / brand / line: any lexicon key hit hops (incl. 1-token aliases like
        // "realgrade", "rg", "high grade"). Mixed grade+kit queries never reach here.
        if ($slot === 'grade') {
            return true;
        }

        return false;
    }
}
