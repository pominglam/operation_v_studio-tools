<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Storefront search telemetry (anonymous)
    |--------------------------------------------------------------------------
    |
    | Theme POSTs submit + click events. Protected by X-Storefront-Search-Telemetry-Key.
    |
    */

    'telemetry' => [
        'enabled' => (bool) env('STOREFRONT_SEARCH_TELEMETRY_ENABLED', true),
        'public_key' => env('STOREFRONT_SEARCH_TELEMETRY_PUBLIC_KEY'),
        'max_events_per_request' => max(1, min(20, (int) env('STOREFRONT_SEARCH_TELEMETRY_MAX_EVENTS', 10))),
    ],

    'regression_base_url' => env('STOREFRONT_BASE_URL', 'https://operationvstudio.com'),

    /*
    | Playwright manifest registry + theme assets that constitute the storefront search engine.
    | When any of these change, run manifest verify + npm run test:e2e:storefront-search-intent.
    |
    | @see ovs-shopify-theme/docs/storefront-search-intent-regression.md
    */
    'intent_regression' => [
        'manifest' => 'docs/storefront-search-intent.manifest.json',
        'playwright_spec' => 'tests/e2e/storefront-search-intent.spec.ts',
        'theme_assets' => [
            'assets/ovs-search-runtime-config.js',
            'assets/ovs-search-query-normalize.js',
            'assets/ovs-search-query-aliases.js',
            'assets/ovs-search-intent-lexicon.js',
            'assets/ovs-search-client-filter-ui.js',
            'assets/ovs-search-guard-result-filter.js',
            'assets/ovs-storefront-product-token-search.js',
            'assets/ovs-storefront-taxonomy-search.js',
            'assets/ovs-search-telemetry.js',
            'assets/search-form.js',
            'assets/predictive-search.js',
            'assets/component-search.css',
            'sections/main-search.liquid',
            'layout/theme.liquid',
        ],
    ],

    /*
    | Phrases that use resolver strategy product_title_guard (quoted Shopify q).
    | Subset of product_title_guard_phrases; MS product-token routing runs for other blocked phrases.
    |
    | @var list<string>
    */
    'product_title_guard_strategy_phrases' => [
        'x gundam',
        'nu gundam',
        'kamiki burning',
        'try burning',
        'build burning',
    ],

    /*
    | Whole-query phrases that must stay on product search (never compositional shelf hop).
    |
    | @var list<string>
    */
    'product_title_guard_phrases' => [
        'burning gundam',
        'god gundam',
        'kamiki burning',
        'try burning',
        'build burning',
        // MS / kit-shaped queries — search only (never series collection hop).
        'unicorn gundam',
        'gundam unicorn',
        'wing gundam',
        'gundam wing',
        'wing gundam zero',
        'zeta gundam',
        'z gundam',
        'gundam zz',
        'zz gundam',
        'gundam f91',
        'f91 gundam',
        'gundam age',
        'age gundam',
        'gundam 00',
        '00 gundam',
        'gundam seed',
        'seed gundam',
        'gundam narrative',
        'narrative gundam',
        'gundam thunderbolt',
        'thunderbolt gundam',
        'gundam sentinel',
        'sentinel gundam',
        'gundam x',
        'x gundam',
        'nu gundam',
    ],

    /*
    | Extra whole-query keys (per series shelf handle) that may hop to collection.
    | Must not overlap product_title_guard_phrases.
    |
    | @var array<string, list<string>>
    */
    'series_browse_hop_keys_by_handle' => [
        'gundam-0083' => ['0083', 'stardust memory'],
        'gundam-0080' => ['0080', 'war in the pocket'],
        'gundam-08th-ms-team' => ['08th ms team', '8th ms team'],
        'gundam-witch-from-mercury' => ['witch from mercury', 'the witch from mercury', 'wfm'],
        'gundam-chars-counterattack' => ['cca'],
        'gundam-hathaway' => ['hathaway', 'hathaways flash'],
        'gundam-iron-blooded-orphans' => ['iron blooded orphans', 'ibo'],
        'gundam-build-fighters' => ['build fighters'],
        'gundam-build-divers' => ['build divers', 'build metaverse', 'build divers rerise'],
        'gundam-reconguista-in-g' => ['reconguista'],
        'gundam-the-origin' => ['the origin'],
        'gundam-requiem-for-vengeance' => ['requiem for vengeance'],
    ],

    /*
    | Extra whole-query keys for MK brand shelves (lexicon builder merges these).
    |
    | @var array<string, list<string>>
    */
    'brand_extra_keys_by_handle' => [
        'kotobukiya' => ['koto', 'kotobukiya'],
        'evangelion' => ['eva', 'evangelion'],
    ],

    /*
    | Taxonomy-only collection hops (algorithm v2).
    | Matched when every query token/phrase is taxonomy (no product-name tokens).
    | Type/brand keys without a dedicated spanning collection stay on /search (fail-open).
    |
    | @var array<string, string> normalized phrase key => path (may include query string)
    */
    'taxonomy_only_collection_hops' => [
        'panel liner' => '/collections/panel-liners',
        'panel liners' => '/collections/panel-liners',
        'panel line' => '/collections/panel-liners',
        'glue' => '/collections/adhesives',
        'cement' => '/collections/adhesives',
        'adhesive' => '/collections/adhesives',
        'adhesives' => '/collections/adhesives',
        'markers' => '/collections/markers',
        'marker' => '/collections/markers',
        'scriber' => '/collections/scribing-tools',
        'scribers' => '/collections/scribing-tools',
        'scribber' => '/collections/scribing-tools',
        'scribbers' => '/collections/scribing-tools',
        'scribing' => '/collections/scribing-tools',
        'tweezers' => '/collections/tweezers',
        'tweezer' => '/collections/tweezers',
        'nippers' => '/collections/nippers-and-knives',
        'nipper' => '/collections/nippers-and-knives',
        'sanding' => '/collections/sanding',
        'decals' => '/collections/decals',
        'decal' => '/collections/decals',
        'paints' => '/collections/paints',
        'paint' => '/collections/paints',
        // Brand + type combos
        'stedi markers' => '/collections/markers?ovs_marker_brand=stedi',
        'stedi marker' => '/collections/markers?ovs_marker_brand=stedi',
        'markers stedi' => '/collections/markers?ovs_marker_brand=stedi',
        'dspiae paint' => '/collections/paints',
        'dspiae paints' => '/collections/paints',
        'paint dspiae' => '/collections/paints',
        'dspiae markers' => '/collections/markers?ovs_marker_brand=dspiae',
        'dspiae marker' => '/collections/markers?ovs_marker_brand=dspiae',
    ],

    /*
    | Broad MK browse terms: taxonomy index supplies capped results on /search.
    |
    | @var list<string>
    */
    /*
    | Grade-only browse on /search (MK index lists every kit in the grade).
    | Keys: normalized phrase and compact glued forms (re 100, re100).
    |
    | @var array<string, string> phrase key => MK index grade slug
    */
    'grade_only_browse_by_phrase_key' => [
        're 100' => 're',
        're100' => 're',
        'full mechanics' => 'fm',
        'fullmechanics' => 'fm',
        'mega size' => 'mega_size',
        'megasize' => 'mega_size',
    ],

    'taxonomy_broad_allowlist' => [
        'gunpla',
        '30mm',
        '30 minutes',
        'model kit',
        'model kits',
    ],

    'taxonomy_broad_result_cap' => max(6, min(48, (int) env('STOREFRONT_SEARCH_TAXONOMY_BROAD_CAP', 24))),

    'product_token_min_length' => max(3, min(12, (int) env('STOREFRONT_SEARCH_PRODUCT_TOKEN_MIN_LENGTH', 3))),

    'product_token_page_size' => max(12, min(48, (int) env('STOREFRONT_SEARCH_PRODUCT_TOKEN_PAGE_SIZE', 24))),

    'intent_lexicon' => [
        'filename' => env('SHOPIFY_SEARCH_INTENT_LEXICON_FILENAME', 'assets/ovs-search-intent-lexicon.js'),
        'theme_ids' => array_values(array_filter(array_map(
            static fn (string $id): string => trim($id),
            explode(',', (string) env('SHOPIFY_SEARCH_INTENT_LEXICON_THEME_IDS', env('SHOPIFY_SEARCH_ALIAS_THEME_IDS', '190542250065,196218716241'))),
        ))),
    ],

];
