<?php

declare(strict_types=1);

use App\Contracts\Shopify\ShopifyAdminGraphQlClientInterface;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$themeId = getenv('SHOPIFY_THEME_ID') ?: '190542250065';
$themeRoot = getenv('THEME_ROOT') ?: realpath(__DIR__.'/../../ovs-shopify-theme');
$path = $themeRoot.'/layout/theme.liquid';
if (! is_readable($path)) {
    fwrite(STDERR, "Missing {$path}\n");
    exit(1);
}

$client = app(ShopifyAdminGraphQlClientInterface::class);
$result = $client->query(<<<'GQL'
mutation themeFilesUpsert($themeId: ID!, $files: [OnlineStoreThemeFilesUpsertFileInput!]!) {
  themeFilesUpsert(themeId: $themeId, files: $files) {
    upsertedThemeFiles { filename }
    userErrors { field message }
  }
}
GQL, [
    'themeId' => 'gid://shopify/OnlineStoreTheme/'.$themeId,
    'files' => [[
        'filename' => 'layout/theme.liquid',
        'body' => ['type' => 'TEXT', 'value' => file_get_contents($path)],
    ]],
]);

$errors = $result['data']['themeFilesUpsert']['userErrors'] ?? [];
if ($errors !== []) {
    fwrite(STDERR, json_encode($errors, JSON_PRETTY_PRINT)."\n");
    exit(1);
}

fwrite(STDOUT, 'Upserted layout/theme.liquid to theme '.$themeId."\n");
