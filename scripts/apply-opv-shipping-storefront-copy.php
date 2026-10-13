<?php

declare(strict_types=1);

use App\Contracts\Shopify\ShopifyAdminGraphQlClientInterface;
use App\Models\Shopify\ShopifyOauthInstallation;
use Illuminate\Support\Facades\Http;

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
    fwrite(STDERR, "THEME_ROOT missing\n");
    exit(1);
}

$pageBodyPath = __DIR__.'/../docs/planning/pickup-and-shipping-page-body.html';
if (! is_readable($pageBodyPath)) {
    fwrite(STDERR, "Missing page body: {$pageBodyPath}\n");
    exit(1);
}

$domain = config('shopify.store_domain');
$token = ShopifyOauthInstallation::query()->value('access_token');
$version = config('shopify.api_version');
$headers = ['X-Shopify-Access-Token' => $token, 'Content-Type' => 'application/json'];

$pageId = 762837762129;
$pageResp = Http::withHeaders($headers)->put(
    "https://{$domain}/admin/api/{$version}/pages/{$pageId}.json",
    [
        'page' => [
            'id' => $pageId,
            'body_html' => (string) file_get_contents($pageBodyPath),
        ],
    ]
);

$pageJson = $pageResp->json();
if (! $pageResp->successful()) {
    fwrite(STDERR, 'Page update failed: '.$pageResp->body().PHP_EOL);
    exit(1);
}

$headerGroupPath = getenv('HEADER_GROUP_PATH') ?: realpath(__DIR__.'/../../ovs-shopify-theme/sections/header-group.json');
if (! is_string($headerGroupPath) || ! is_readable($headerGroupPath)) {
    fwrite(STDERR, "Missing sections/header-group.json\n");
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

$client = app(ShopifyAdminGraphQlClientInterface::class);
$themeResp = $client->query($mutation, [
    'themeId' => 'gid://shopify/OnlineStoreTheme/'.$themeId,
    'files' => [[
        'filename' => 'sections/header-group.json',
        'body' => ['type' => 'TEXT', 'value' => (string) file_get_contents($headerGroupPath)],
    ]],
]);

$themeErrors = $themeResp['data']['themeFilesUpsert']['userErrors'] ?? [];
if ($themeErrors !== []) {
    fwrite(STDERR, json_encode($themeResp, JSON_PRETTY_PRINT).PHP_EOL);
    exit(1);
}

echo json_encode([
    'page' => ['id' => $pageId, 'updated_at' => $pageJson['page']['updated_at'] ?? null],
    'theme' => $themeResp['data']['themeFilesUpsert']['upsertedThemeFiles'] ?? [],
], JSON_PRETTY_PRINT).PHP_EOL;
