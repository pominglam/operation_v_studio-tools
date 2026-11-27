<?php

declare(strict_types=1);

use App\Contracts\Shopify\ShopifyAdminGraphQlClientInterface;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$themeId = getenv('THEME_ID') ?: '190542250065';
if ($themeId === '190542250065' && getenv('SHOPIFY_LIVE_THEME_APPROVED') !== '1') {
    fwrite(STDERR, "Refusing live Rise theme push (190542250065). Set SHOPIFY_LIVE_THEME_APPROVED=1.\n");
    exit(1);
}

$themeRoot = getenv('THEME_ROOT') ?: realpath(__DIR__.'/../../ovs-shopify-theme');
if (! is_string($themeRoot) || ! is_dir($themeRoot)) {
    fwrite(STDERR, "Refusing: theme root missing\n");
    exit(1);
}

$client = $app->make(ShopifyAdminGraphQlClientInterface::class);
$themeGid = 'gid://shopify/OnlineStoreTheme/'.$themeId;

$directFiles = [
    'assets/ovs-store-preorder-collection-filters.js',
    'assets/ovs-store-preorder-collection-filters.css',
    'sections/ovs-store-preorder-index.liquid',
    'snippets/ovs-store-preorder-attrs.liquid',
    'snippets/ovs-store-preorder-collection-filters.liquid',
];

$inputs = [];
foreach ($directFiles as $key) {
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

$response = $client->query($mutation, [
    'themeId' => $themeGid,
    'files' => $inputs,
]);

$errors = $response['data']['themeFilesUpsert']['userErrors'] ?? [];
if ($errors !== []) {
    fwrite(STDERR, json_encode($errors, JSON_PRETTY_PRINT)."\n");
    exit(1);
}

$upserted = $response['data']['themeFilesUpsert']['upsertedThemeFiles'] ?? [];
echo 'Upserted '.count($upserted)." files to theme {$themeId}\n";
