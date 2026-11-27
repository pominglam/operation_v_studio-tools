<?php

declare(strict_types=1);

use App\Contracts\Shopify\ShopifyAdminGraphQlClientInterface;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$themeId = getenv('SHOPIFY_THEME_ID') ?: '190542250065';
if ($themeId === '190542250065' && getenv('SHOPIFY_LIVE_THEME_APPROVED') !== '1') {
    fwrite(STDERR, "Set SHOPIFY_LIVE_THEME_APPROVED=1 to push live Rise.\n");
    exit(1);
}

$themeRoot = getenv('THEME_ROOT') ?: realpath(__DIR__.'/../../ovs-shopify-theme');
if ($themeRoot === false) {
    exit(1);
}

$files = [
    'config/settings_schema.json',
    'config/settings_data.json',
    'sections/header-group.json',
    'sections/main-cart-footer.liquid',
    'sections/main-product.liquid',
    'templates/product.json',
    'snippets/cart-drawer.liquid',
    'snippets/ovs-cart-shipping-promo.liquid',
    'assets/ovs-cart-shipping-promo.css',
];

$payload = [];
foreach ($files as $filename) {
    $path = $themeRoot.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $filename);
    $body = (string) file_get_contents($path);
    $payload[] = [
        'filename' => $filename,
        'body' => ['type' => 'TEXT', 'value' => $body],
    ];
}

$client = app(ShopifyAdminGraphQlClientInterface::class);
$response = $client->query(<<<'GQL'
mutation themeFilesUpsert($themeId: ID!, $files: [OnlineStoreThemeFilesUpsertFileInput!]!) {
  themeFilesUpsert(themeId: $themeId, files: $files) {
    upsertedThemeFiles { filename }
    userErrors { field message }
  }
}
GQL, [
    'themeId' => 'gid://shopify/OnlineStoreTheme/'.$themeId,
    'files' => $payload,
]);

echo json_encode($response, JSON_PRETTY_PRINT).PHP_EOL;
