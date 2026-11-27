<?php

declare(strict_types=1);

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$retirement = app(App\Services\Shopify\Admin\Write\ShopifyLegacyCollectionRetirementService::class);

$handles = [
    'gunpla',
    '30mm-armored-core',
    '30-minutes-armored-core',
    'model-kits',
    '30-minutes-missions',
];

$admin = [];
foreach ($handles as $handle) {
    $admin[$handle] = $retirement->snapshotByHandle($handle);
}

$origin = 'https://operationvstudio.com';
$liveHandles = ['gunpla', '30mm-armored-core', '30-minutes-armored-core'];

function fetchCollectionPage(string $url, string $sitemapBody): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_USERAGENT => 'OPV-Phase4C-Legacy-Audit',
        CURLOPT_HEADER => true,
    ]);
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $location = curl_getinfo($ch, CURLINFO_REDIRECT_URL) ?: null;
    curl_close($ch);

    if (! is_string($raw)) {
        return ['url' => $url, 'status' => $status, 'location' => $location, 'error' => 'curl_failed'];
    }

    $headerSize = strpos($raw, "\r\n\r\n");
    $body = $headerSize !== false ? substr($raw, $headerSize + 4) : $raw;

    $canonical = null;
    if (preg_match('/<link[^>]+rel=["\']canonical["\'][^>]+href=["\']([^"\']+)["\']/i', $body, $m)) {
        $canonical = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5);
    } elseif (preg_match('/href=["\']([^"\']+)["\'][^>]+rel=["\']canonical["\']/i', $body, $m)) {
        $canonical = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5);
    }

    $robots = null;
    if (preg_match('/<meta[^>]+name=["\']robots["\'][^>]+content=["\']([^"\']+)["\']/i', $body, $m)) {
        $robots = $m[1];
    }

    $title = null;
    if (preg_match('/<title[^>]*>([^<]+)<\/title>/i', $body, $m)) {
        $title = trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5));
    }

    $metaDesc = null;
    if (preg_match('/<meta[^>]+name=["\']description["\'][^>]+content=["\']([^"\']*)["\']/i', $body, $m)) {
        $metaDesc = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5);
    }

    $h1 = null;
    if (preg_match('/<h1[^>]*class="[^"]*collection-hero[^"]*"[^>]*>.*?<span[^>]*>([^<]+)</is', $body, $m)) {
        $h1 = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5));
    } elseif (preg_match('/<h1[^>]*>([^<]+)</i', $body, $m)) {
        $h1 = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5));
    }

    $productCount = null;
    if (preg_match('/(\d+)\s+products/i', $body, $m)) {
        $productCount = (int) $m[1];
    } elseif (str_contains($body, 'collection--empty') || preg_match('/No products found/i', $body)) {
        $productCount = 0;
    }

    $inStock = null;
    if (preg_match('/"available":true/', $body, $m, PREG_OFFSET_CAPTURE)) {
        $inStock = substr_count($body, '"available":true');
    }

    $path = parse_url($url, PHP_URL_PATH);
    $sitemapListed = is_string($path) && str_contains($sitemapBody, $path);

    return [
        'url' => $url,
        'status' => $status,
        'location' => $location,
        'canonical' => $canonical,
        'robots' => $robots,
        'indexable' => $robots === null || ! preg_match('/noindex/i', (string) $robots),
        'title' => $title,
        'meta_description' => $metaDesc,
        'h1' => $h1,
        'product_count_hint' => $productCount,
        'in_stock_card_hint' => $inStock,
        'sitemap_listed' => $sitemapListed,
    ];
}

$sitemapBody = @file_get_contents($origin.'/sitemap.xml') ?: '';
$collectionSitemap = '';
if (preg_match('#<loc>(https://operationvstudio\.com/sitemap/collections/[^<]+)</loc>#', $sitemapBody, $sm)) {
    $collectionSitemap = @file_get_contents($sm[1]) ?: '';
}

$live = [];
foreach ($liveHandles as $handle) {
    $live[$handle] = fetchCollectionPage($origin.'/collections/'.rawurlencode($handle), $collectionSitemap);
    usleep(200000);
}

$erpGunpla = array_key_exists('gunpla', App\Support\Products\Storefront\ModelKitShelfCatalog::shelves());
$erpAc = array_key_exists('30-minutes-armored-core', App\Support\Products\Storefront\ModelKitShelfCatalog::shelves());

$out = [
    'generated_at' => gmdate('c'),
    'admin_snapshots' => $admin,
    'live_pages' => $live,
    'erp_catalog' => [
        'gunpla_in_model_kit_shelf_catalog' => $erpGunpla,
        '30-minutes-armored-core_in_model_kit_shelf_catalog' => $erpAc,
        '30mm-armored-core_in_model_kit_shelf_catalog' => array_key_exists('30mm-armored-core', App\Support\Products\Storefront\ModelKitShelfCatalog::shelves()),
    ],
];

$path = storage_path('app/opv-phase4c-legacy-collection-audit.json');
file_put_contents($path, json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
echo $path.PHP_EOL;
