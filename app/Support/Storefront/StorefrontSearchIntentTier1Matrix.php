<?php

declare(strict_types=1);

namespace App\Support\Storefront;

/**
 * Tier 1 golden queries — resolver + optional live storefront search regression.
 *
 * @phpstan-type Tier1Row array{
 *     query: string,
 *     intent: string,
 *     expect_strategy: string,
 *     expect_exact_destination: string|null,
 *     expect_canonical_query: string|null,
 *     live?: array{
 *         type: 'search'|'collection',
 *         shopify_q?: string,
 *         display_query?: string,
 *         min_matching_titles?: int,
 *         require_all_titles_match?: bool,
 *         title_match?: 'grade_kit'|'subline_kit'|'product_guard'|'product_token'|'any_results',
 *         forbidden_title_substrings?: list<string>,
 *     }
 * }
 */
final class StorefrontSearchIntentTier1Matrix
{
    /**
     * @return list<Tier1Row>
     */
    public static function rows(): array
    {
        return [
            ['query' => 'snaa', 'intent' => 'B', 'expect_strategy' => 'alias', 'expect_exact_destination' => '/collections/snaa', 'expect_canonical_query' => 'SNAA'],
            ['query' => 'gundam x', 'intent' => 'P', 'expect_strategy' => 'product_token_search', 'expect_exact_destination' => null, 'expect_canonical_query' => 'gundam x'],
            ['query' => 'x gundam', 'intent' => 'P', 'expect_strategy' => 'product_title_guard', 'expect_exact_destination' => null, 'expect_canonical_query' => '"x gundam"'],
            ['query' => '0083', 'intent' => 'S', 'expect_strategy' => 'compositional_shelf', 'expect_exact_destination' => '/collections/gundam-0083', 'expect_canonical_query' => 'Gundam 0083: Stardust Memory'],
            ['query' => 'stardust memory', 'intent' => 'S', 'expect_strategy' => 'compositional_shelf', 'expect_exact_destination' => '/collections/gundam-0083', 'expect_canonical_query' => 'Gundam 0083: Stardust Memory'],
            ['query' => 'unicorn gundam', 'intent' => 'P', 'expect_strategy' => 'product_token_search', 'expect_exact_destination' => null, 'expect_canonical_query' => 'unicorn gundam'],
            ['query' => 'g gundam', 'intent' => 'S', 'expect_strategy' => 'alias', 'expect_exact_destination' => '/collections/g-gundam', 'expect_canonical_query' => 'G Gundam'],
            ['query' => 'burning gundam', 'intent' => 'P', 'expect_strategy' => 'product_token_search', 'expect_exact_destination' => null, 'expect_canonical_query' => 'burning gundam', 'live' => [
                'type' => 'search',
                'shopify_q' => 'burning gundam',
                'display_query' => 'burning gundam',
                'min_matching_titles' => 1,
                'require_all_titles_match' => false,
                'title_match' => 'product_token',
            ]],
            ['query' => 'god gundam', 'intent' => 'P', 'expect_strategy' => 'product_token_search', 'expect_exact_destination' => null, 'expect_canonical_query' => 'god gundam', 'live' => [
                'type' => 'search',
                'shopify_q' => 'god gundam',
                'display_query' => 'god gundam',
                'min_matching_titles' => 1,
                'require_all_titles_match' => false,
                'title_match' => 'product_token',
            ]],
            ['query' => 'kamiki burning', 'intent' => 'P', 'expect_strategy' => 'product_title_guard', 'expect_exact_destination' => null, 'expect_canonical_query' => 'kamiki burning', 'live' => [
                'type' => 'search',
                'shopify_q' => 'kamiki burning',
                'display_query' => 'kamiki burning',
                'min_matching_titles' => 1,
                'require_all_titles_match' => false,
                'title_match' => 'product_guard',
            ]],
            ['query' => 'mg guncannon', 'intent' => 'M', 'expect_strategy' => 'grade_kit_search', 'expect_exact_destination' => null, 'expect_canonical_query' => 'guncannon', 'live' => [
                'type' => 'search',
                'shopify_q' => 'guncannon',
                'display_query' => 'mg guncannon',
                'min_matching_titles' => 1,
                'require_all_titles_match' => true,
                'title_match' => 'grade_kit',
            ]],
            ['query' => 'hg guncannon', 'intent' => 'M', 'expect_strategy' => 'grade_kit_search', 'expect_exact_destination' => null, 'expect_canonical_query' => 'guncannon', 'live' => [
                'type' => 'search',
                'shopify_q' => 'guncannon',
                'display_query' => 'hg guncannon',
                'min_matching_titles' => 1,
                'require_all_titles_match' => true,
                'title_match' => 'grade_kit',
            ]],
            ['query' => 'mgex', 'intent' => 'G', 'expect_strategy' => 'compositional_shelf', 'expect_exact_destination' => '/collections/mgex', 'expect_canonical_query' => 'MGEX'],
            ['query' => 'zaku', 'intent' => 'P', 'expect_strategy' => 'product_token_search', 'expect_exact_destination' => null, 'expect_canonical_query' => '"zaku"', 'live' => [
                'type' => 'search',
                'shopify_q' => '"zaku"',
                'display_query' => 'zaku',
                'min_matching_titles' => 18,
                'require_all_titles_match' => false,
                'title_match' => 'product_token',
            ]],
            ['query' => '30mm', 'intent' => 'L', 'expect_strategy' => 'compositional_shelf', 'expect_exact_destination' => '/collections/30-minutes-missions', 'expect_canonical_query' => '30 Minutes Missions'],
            ['query' => 'real grade', 'intent' => 'G', 'expect_strategy' => 'compositional_shelf', 'expect_exact_destination' => '/collections/real-grade-rg', 'expect_canonical_query' => 'Real Grade (RG)'],
            ['query' => 'realgrade', 'intent' => 'G', 'expect_strategy' => 'compositional_shelf', 'expect_exact_destination' => '/collections/real-grade-rg', 'expect_canonical_query' => 'Real Grade (RG)'],
            ['query' => 'gunpla', 'intent' => 'A', 'expect_strategy' => 'passthrough', 'expect_exact_destination' => null, 'expect_canonical_query' => 'gunpla'],
            ['query' => 'nu', 'intent' => 'P', 'expect_strategy' => 'product_token_search', 'expect_exact_destination' => null, 'expect_canonical_query' => '"nu"'],
            ['query' => 'nu gundam', 'intent' => 'P', 'expect_strategy' => 'product_title_guard', 'expect_exact_destination' => null, 'expect_canonical_query' => '"nu gundam"'],
            ['query' => 'hg wing', 'intent' => 'M', 'expect_strategy' => 'grade_kit_search', 'expect_exact_destination' => null, 'expect_canonical_query' => 'hg wing'],
            ['query' => 'real grade nu', 'intent' => 'M', 'expect_strategy' => 'grade_kit_search', 'expect_exact_destination' => null, 'expect_canonical_query' => 'rg nu', 'live' => [
                'type' => 'search',
                'shopify_q' => 'rg nu',
                'display_query' => 'real grade nu',
                'filter_phrase_key' => 'rg nu',
                'min_matching_titles' => 1,
                'require_all_titles_match' => false,
                'title_match' => 'grade_kit',
            ]],
            ['query' => 'verka nu', 'intent' => 'M', 'expect_strategy' => 'subline_kit_search', 'expect_exact_destination' => null, 'expect_canonical_query' => 'nu ver ka', 'live' => [
                'type' => 'search',
                'shopify_q' => 'nu ver ka',
                'display_query' => 'verka nu',
                'filter_phrase_key' => 'ver_ka nu',
                'min_matching_titles' => 1,
                'require_all_titles_match' => false,
                'title_match' => 'subline_kit',
            ]],
            ['query' => 'mg god gundam', 'intent' => 'M', 'expect_strategy' => 'grade_kit_search', 'expect_exact_destination' => null, 'expect_canonical_query' => 'god gundam', 'live' => [
                'type' => 'search',
                'shopify_q' => 'god gundam',
                'display_query' => 'mg god gundam',
                'filter_phrase_key' => 'mg god gundam',
                'min_matching_titles' => 1,
                'require_all_titles_match' => false,
                'title_match' => 'grade_kit',
            ]],
            // Algorithm v2 — order-independent grade+kit + taxonomy-only hops
            ['query' => 'nu hg', 'intent' => 'M', 'expect_strategy' => 'grade_kit_search', 'expect_exact_destination' => null, 'expect_canonical_query' => 'hg nu'],
            ['query' => 'hg nu', 'intent' => 'M', 'expect_strategy' => 'grade_kit_search', 'expect_exact_destination' => null, 'expect_canonical_query' => 'hg nu'],
            ['query' => 'panel liner', 'intent' => 'L', 'expect_strategy' => 'taxonomy_only_hop', 'expect_exact_destination' => '/collections/panel-liners', 'expect_canonical_query' => 'panel liner'],
            ['query' => 'glue', 'intent' => 'L', 'expect_strategy' => 'taxonomy_only_hop', 'expect_exact_destination' => '/collections/adhesives', 'expect_canonical_query' => 'glue'],
            ['query' => 'stedi markers', 'intent' => 'B', 'expect_strategy' => 'taxonomy_only_hop', 'expect_exact_destination' => '/collections/markers?ovs_marker_brand=stedi', 'expect_canonical_query' => 'stedi markers'],
            ['query' => 'koto', 'intent' => 'B', 'expect_strategy' => 'compositional_shelf', 'expect_exact_destination' => '/collections/kotobukiya', 'expect_canonical_query' => 'Kotobukiya'],
            ['query' => 'hinu', 'intent' => 'P', 'expect_strategy' => 'product_token_search', 'expect_exact_destination' => null, 'expect_canonical_query' => '"hinu"'],
            ['query' => 'z-gundam', 'intent' => 'P', 'expect_strategy' => 'product_token_search', 'expect_exact_destination' => null, 'expect_canonical_query' => 'z gundam'],
            [
                'query' => 'macross',
                'intent' => 'F',
                'expect_strategy' => 'product_token_search',
                'expect_strategy_v3' => 'taxonomy_index_hop',
                'expect_exact_destination' => null,
                'expect_exact_destination_v3' => '/collections/macross-delta',
                'expect_canonical_query' => '"macross"',
                'expect_canonical_query_v3' => 'Macross Delta',
            ],
            [
                'query' => 'eva',
                'intent' => 'B',
                'expect_strategy' => 'compositional_shelf',
                'expect_strategy_v3' => 'taxonomy_index_hop',
                'expect_exact_destination' => '/collections/evangelion',
                'expect_exact_destination_v3' => '/collections/evangelion',
                'expect_canonical_query' => 'Evangelion',
                'expect_canonical_query_v3' => 'Evangelion',
            ],
        ];
    }
}
