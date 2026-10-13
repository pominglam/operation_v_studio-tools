<?php

declare(strict_types=1);

use App\Contracts\Shopify\ShopifyAdminGraphQlClientInterface;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$themeId = getenv('SHOPIFY_THEME_ID') ?: '190542250065';
if ($themeId === '190542250065' && getenv('SHOPIFY_LIVE_THEME_APPROVED') !== '1') {
    exit(1);
}

$path = getenv('HEADER_GROUP_PATH') ?: realpath(__DIR__.'/../../ovs-shopify-theme/sections/header-group.json');
$body = (string) file_get_contents((string) $path);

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
    'files' => [['filename' => 'sections/header-group.json', 'body' => ['type' => 'TEXT', 'value' => $body]]],
]);

echo json_encode($response, JSON_PRETTY_PRINT).PHP_EOL;
