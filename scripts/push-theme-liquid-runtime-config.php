<?php

declare(strict_types=1);

use App\Contracts\Shopify\ShopifyAdminGraphQlClientInterface;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (getenv('SHOPIFY_LIVE_THEME_APPROVED') !== '1') {
    fwrite(STDERR, "Set SHOPIFY_LIVE_THEME_APPROVED=1\n");
    exit(1);
}

$themeRoot = getenv('THEME_ROOT') ?: realpath(__DIR__.'/../../ovs-shopify-theme');
$path = $themeRoot.'/layout/theme.liquid';
if (! is_readable($path)) {
    fwrite(STDERR, "Missing {$path}\n");
    exit(1);
}

$body = file_get_contents($path);
if (! str_contains($body, 'ovs-search-runtime-config.js')) {
    fwrite(STDERR, "Refusing: theme.liquid missing ovs-search-runtime-config.js\n");
    exit(1);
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

foreach (['190542250065', '196218716241'] as $themeId) {
    $response = $client->query($mutation, [
        'themeId' => 'gid://shopify/OnlineStoreTheme/'.$themeId,
        'files' => [
            [
                'filename' => 'layout/theme.liquid',
                'body' => ['type' => 'TEXT', 'value' => $body],
            ],
        ],
    ]);
    $errors = $response['data']['themeFilesUpsert']['userErrors'] ?? ($response['errors'] ?? []);
    if ($errors !== []) {
        fwrite(STDERR, "theme {$themeId} failed: ".json_encode($errors).PHP_EOL);
        exit(1);
    }
    fwrite(STDOUT, "theme {$themeId}: layout/theme.liquid upserted\n");
}

exit(0);
