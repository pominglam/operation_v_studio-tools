<?php

declare(strict_types=1);

/**
 * Live Rise smoke: fetch theme assets + run a few search URLs (no browser).
 *
 * Usage: php scripts/smoke-storefront-search-intent-live.php
 */
$storeBase = rtrim(getenv('STOREFRONT_BASE_URL') ?: 'https://operationvstudio.com', '/');

$assetChecks = [
    'ovs-search-telemetry-config.js' => static fn (string $body): ?string => str_contains($body, '"enabled":true') || str_contains($body, '\"enabled\":true')
        ? null
        : 'telemetry not enabled in theme asset',
    'ovs-search-intent-lexicon.js' => static fn (string $body): ?string => str_contains($body, 'OVS_SEARCH_INTENT_LEXICON')
        ? null
        : 'lexicon global missing',
];

$results = [];

foreach ($assetChecks as $asset => $assert) {
    $url = $storeBase.'/cdn/shop/t/1/assets/'.$asset.'?'.time();
    $ctx = stream_context_create(['http' => ['timeout' => 20, 'header' => "Cache-Control: no-cache\r\n"]]);
    $body = @file_get_contents($url, false, $ctx);
    if ($body === false) {
        $results[] = ['check' => $asset, 'pass' => false, 'detail' => 'HTTP fetch failed'];

        continue;
    }
    $err = $assert($body);
    $results[] = ['check' => $asset, 'pass' => $err === null, 'detail' => $err ?? 'ok'];
}

/** @var list<array{query: string, expect_path_contains: string|null, expect_search: bool}> $navCases */
$navCases = [
    ['query' => 'x gundam', 'expect_path_contains' => '/collections/gundam-x', 'expect_search' => false],
    ['query' => 'burning gundam', 'expect_path_contains' => '/search', 'expect_search' => true],
    ['query' => 'snaa', 'expect_path_contains' => '/collections/snaa', 'expect_search' => false],
];

foreach ($navCases as $case) {
    $q = rawurlencode($case['query']);
    $url = $storeBase.'/search?q='.$q;
    $ctx = stream_context_create(['http' => ['timeout' => 25, 'follow_location' => 0, 'header' => "Cache-Control: no-cache\r\n"]]);
    $headers = @get_headers($url, true, $ctx);
    $location = is_array($headers) && isset($headers['Location'])
        ? (is_array($headers['Location']) ? end($headers['Location']) : $headers['Location'])
        : $url;
    $finalUrl = is_string($location) ? $location : $url;
    $pass = $case['expect_path_contains'] !== null && str_contains($finalUrl, $case['expect_path_contains']);
    if ($case['expect_search'] && str_contains($finalUrl, '/search')) {
        $pass = true;
    }
    $results[] = [
        'check' => 'nav:'.$case['query'],
        'pass' => $pass,
        'detail' => $finalUrl,
    ];
}

echo json_encode($results, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;

$failed = array_filter($results, static fn (array $r): bool => ! $r['pass']);
exit($failed === [] ? 0 : 1);
