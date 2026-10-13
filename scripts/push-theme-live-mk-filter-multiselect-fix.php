<?php

declare(strict_types=1);

use App\Contracts\Shopify\ShopifyAdminGraphQlClientInterface;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$themeId = getenv('SHOPIFY_THEME_ID') ?: '190542250065';
if ($themeId === '190542250065' && getenv('SHOPIFY_LIVE_THEME_APPROVED') !== '1') {
    fwrite(STDERR, "Refusing live Rise theme push (190542250065). Set SHOPIFY_LIVE_THEME_APPROVED=1.\n");
    exit(1);
}

$themeRoot = getenv('THEME_ROOT') ?: realpath(__DIR__.'/../../ovs-shopify-theme');
if (! is_string($themeRoot) || ! is_dir($themeRoot)) {
    fwrite(STDERR, "Refusing: theme root missing — set THEME_ROOT to ovs-shopify-theme\n");
    exit(1);
}

$localFiltersJs = $themeRoot.'/assets/ovs-model-kit-collection-filters.js';
$filtersJsBody = is_readable($localFiltersJs) ? (string) file_get_contents($localFiltersJs) : '';
if ($filtersJsBody === '' || ! str_contains($filtersJsBody, 'isFixedShelfCollection')) {
    fwrite(STDERR, "Refusing: {$localFiltersJs} does not contain expected fixed-shelf filter logic.\n");
    exit(1);
}
if (! str_contains($filtersJsBody, 'fixedShelfCrossGradeHubTarget')) {
    fwrite(STDERR, "Refusing: {$localFiltersJs} missing cross-grade hub navigation (RG + Ver.Ka regression guard).\n");
    exit(1);
}

$files = ['assets/ovs-model-kit-collection-filters.js'];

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

$client = app(ShopifyAdminGraphQlClientInterface::class);
$response = $client->query($mutation, [
    'themeId' => 'gid://shopify/OnlineStoreTheme/'.$themeId,
    'files' => $inputs,
]);

$errors = $response['data']['themeFilesUpsert']['userErrors'] ?? [];
$upserted = $response['data']['themeFilesUpsert']['upsertedThemeFiles'] ?? [];
if ($errors !== []) {
    fwrite(STDERR, json_encode($errors, JSON_PRETTY_PRINT).PHP_EOL);
    exit(1);
}

echo 'Upserted: '.count($upserted).' file(s) to theme '.$themeId.PHP_EOL;
