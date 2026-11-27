<?php

declare(strict_types=1);

use App\Contracts\Shopify\ShopifyAdminGraphQlClientInterface;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$themeIds = array_values(array_filter(array_map(
    static fn (string $id): string => trim($id),
    explode(',', (string) (getenv('SHOPIFY_THEME_IDS') ?: '190542250065,196218716241')),
)));

if (in_array('190542250065', $themeIds, true) && getenv('SHOPIFY_LIVE_THEME_APPROVED') !== '1') {
    fwrite(STDERR, "Refusing live Rise theme push (190542250065). Set SHOPIFY_LIVE_THEME_APPROVED=1.\n");
    exit(1);
}

$themeRoot = getenv('THEME_ROOT') ?: realpath(__DIR__.'/../../ovs-shopify-theme');
if (! is_string($themeRoot) || ! is_dir($themeRoot)) {
    fwrite(STDERR, "Refusing: theme root missing — set THEME_ROOT\n");
    exit(1);
}

$files = [
    'layout/theme.liquid',
    'sections/main-search.liquid',
    'assets/component-search.css',
    'assets/component-pagination.css',
    'assets/ovs-search-intent-lexicon.js',
    'assets/ovs-search-runtime-config.js',
    'assets/ovs-search-query-aliases.js',
    'assets/ovs-search-query-normalize.js',
    'assets/ovs-search-telemetry.js',
    'assets/ovs-search-client-filter-ui.js',
    'assets/ovs-search-guard-result-filter.js',
    'assets/ovs-storefront-product-token-search.js',
    'assets/ovs-storefront-taxonomy-search.js',
    'assets/search-form.js',
    'assets/predictive-search.js',
];

$inputs = [];
foreach ($files as $key) {
    $path = $themeRoot.'/'.$key;
    if (! is_readable($path)) {
        fwrite(STDERR, "Missing: {$path}\n");
        exit(1);
    }
    $inputs[] = [
        'filename' => $key,
        'body' => ['type' => 'TEXT', 'value' => file_get_contents($path)],
    ];
}

$mutation = <<<'GQL'
mutation themeFilesUpsert($themeId: ID!, $files: [OnlineStoreThemeFilesUpsertFileInput!]!) {
  themeFilesUpsert(themeId: $themeId, files: $files) {
    upsertedThemeFiles { filename }
    userErrors { field message }
  }
}
GQL;

/** @var ShopifyAdminGraphQlClientInterface $client */
$client = $app->make(ShopifyAdminGraphQlClientInterface::class);

foreach ($themeIds as $themeId) {
    $response = $client->query($mutation, [
        'themeId' => 'gid://shopify/OnlineStoreTheme/'.$themeId,
        'files' => $inputs,
    ]);
    $errors = $response['data']['themeFilesUpsert']['userErrors'] ?? ($response['errors'] ?? []);
    if ($errors !== []) {
        fwrite(STDERR, "theme {$themeId} failed: ".json_encode($errors).PHP_EOL);
        exit(1);
    }
    $upserted = $response['data']['themeFilesUpsert']['upsertedThemeFiles'] ?? [];
    fwrite(STDOUT, "theme {$themeId}: ".count($upserted)." files\n");
}

exit(0);
