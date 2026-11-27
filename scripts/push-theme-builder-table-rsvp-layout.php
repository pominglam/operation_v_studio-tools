<?php

declare(strict_types=1);

use App\Contracts\Shopify\ShopifyAdminGraphQlClientInterface;
use App\Services\EventRsvp\EventRsvpStorefrontConfigBuilder;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$themeId = getenv('SHOPIFY_THEME_ID') ?: '190542250065';
$themeRoot = getenv('THEME_ROOT') ?: realpath(__DIR__.'/../../ovs-shopify-theme');
if (! is_string($themeRoot) || ! is_dir($themeRoot)) {
    fwrite(STDERR, "Refusing: theme root missing\n");
    exit(1);
}

$rsvpJs = $themeRoot.'/assets/ovs-builder-table-rsvp.js';
if (is_readable($rsvpJs) && ! str_contains((string) file_get_contents($rsvpJs), 'storefrontFetch')) {
    fwrite(STDERR, "Refusing: {$rsvpJs} looks stale (missing storefrontFetch). Sync ovs-shopify-theme into the container or set THEME_ROOT to your workspace checkout.\n");
    exit(1);
}

$configBuilder = app(EventRsvpStorefrontConfigBuilder::class);
$configJs = $configBuilder->toThemeJavaScript($configBuilder->build());
$configPath = $themeRoot.'/assets/ovs-event-rsvp-config.js';
if (file_put_contents($configPath, $configJs) === false) {
    fwrite(STDERR, "Failed to write {$configPath}\n");
    exit(1);
}

$files = [
    'assets/ovs-event-rsvp-config.js',
    'assets/ovs-builder-table-rsvp.css',
    'assets/ovs-builder-table-rsvp.js',
    'sections/ovs-builder-table-rsvp.liquid',
    'templates/page.builder-table-rsvp.json',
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

$client = app(ShopifyAdminGraphQlClientInterface::class);
$result = $client->query($mutation, [
    'themeId' => "gid://shopify/OnlineStoreTheme/{$themeId}",
    'files' => $inputs,
]);

$errors = $result['data']['themeFilesUpsert']['userErrors'] ?? [];
if ($errors !== []) {
    fwrite(STDERR, json_encode($errors, JSON_PRETTY_PRINT)."\n");
    exit(1);
}

$upserted = $result['data']['themeFilesUpsert']['upsertedThemeFiles'] ?? [];
fwrite(STDOUT, 'Upserted '.count($upserted)." files to theme {$themeId}\n");
