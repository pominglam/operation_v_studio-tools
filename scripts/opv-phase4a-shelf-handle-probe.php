<?php

declare(strict_types=1);

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$handles = array_keys(\App\Support\Products\Storefront\ModelKitShelfCatalog::shelves());
$handles = array_merge($handles, array_keys(\App\Support\Products\Storefront\MiscShelfCatalog::shelves()));
$legacy = ['30mm', '30ms', '30mf', '30mp', 'gunpla', 'tools', 'tools-supplies', 'miscellaneous', 'misc', 'all'];
$all = array_values(array_unique(array_merge($handles, $legacy)));

$origin = 'https://operationvstudio.com';
$out = [];

foreach ($all as $handle) {
    $url = $origin.'/collections/'.rawurlencode($handle);
    $ctx = stream_context_create([
        'http' => [
            'method' => 'GET',
            'timeout' => 25,
            'follow_location' => 0,
            'header' => "User-Agent: OPV-Phase4A-Shelf-Probe\r\n",
        ],
    ]);
    $headers = @get_headers($url, true, $ctx);
    $status = 0;
    $location = null;
    if (is_array($headers)) {
        $statusLine = is_array($headers[0] ?? null) ? ($headers[0][0] ?? '') : ($headers[0] ?? '');
        if (preg_match('/\s(\d{3})\s/', $statusLine, $m)) {
            $status = (int) $m[1];
        }
        $locKey = null;
        foreach ($headers as $k => $v) {
            if (strtolower((string) $k) === 'location') {
                $location = is_array($v) ? end($v) : $v;
            }
        }
    }

    $body = '';
    if ($status === 200) {
        $body = @file_get_contents($url, false, stream_context_create([
            'http' => ['timeout' => 25, 'header' => "User-Agent: OPV-Phase4A-Shelf-Probe\r\n"],
        ])) ?: '';
    }

    $canonical = null;
    if ($body !== '' && preg_match('/rel=["\']canonical["\'][^>]+href=["\']([^"\']+)["\']/i', $body, $cm)) {
        $canonical = $cm[1];
    }
    $productCount = null;
    if (preg_match('/(\d+)\s+products/i', $body, $pm)) {
        $productCount = (int) $pm[1];
    } elseif (str_contains($body, 'collection--empty') || str_contains($body, 'No products found')) {
        $productCount = 0;
    }

    $out[] = [
        'handle' => $handle,
        'url' => $url,
        'status' => $status,
        'location' => $location,
        'canonical' => $canonical,
        'product_count_hint' => $productCount,
    ];
    usleep(150000);
}

$path = storage_path('app/opv-phase4a-shelf-probe.json');
file_put_contents($path, json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
echo json_encode(['written' => $path, 'count' => count($out)], JSON_PRETTY_PRINT);
