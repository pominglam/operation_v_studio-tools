<?php

declare(strict_types=1);

$urls = [
    'G-Self full' => 'https://operationvstudio.com/cdn/shop/files/hg-1-144-gundam-g-self-equiped-with-perfect-pack-01-9395.png?v=1787709406',
    'MG Aile Strike full' => 'https://operationvstudio.com/cdn/shop/files/mg-1-100-aile-strike-gundam-ver-rm-01.png?v=1790911727',
    'MG Wing Zero full' => 'https://operationvstudio.com/cdn/shop/files/mg-wing-gundam-zero-custom-01.png?v=1790911765',
    'MG Vidar gallery3 full' => 'https://operationvstudio.com/cdn/shop/files/mg-1-100-gundam-vidar-03.png?v=1790914356',
    '30MM Levinix B full' => 'https://operationvstudio.com/cdn/shop/files/30mm-1-144-exm-x20b-levinix-type-b-01-23125.png?v=1789012464',
    'Hero banner full' => 'https://operationvstudio.com/cdn/shop/files/bannerImage02_long_050bf00d-1074-4667-a64f-6ef69bd3f7cf.jpg?v=1770001436',
    'Hero banner 3840' => 'https://operationvstudio.com/cdn/shop/files/bannerImage02_long_050bf00d-1074-4667-a64f-6ef69bd3f7cf.jpg?v=1770001436&width=3840',
    'colorBar' => 'https://operationvstudio.com/cdn/shop/files/colorBar.png?v=1767760265',
];

foreach ($urls as $label => $url) {
    $data = @file_get_contents($url);
    $info = is_string($data) ? @getimagesizefromstring($data) : false;
    $w = (int) ($info[0] ?? 0);
    $h = (int) ($info[1] ?? 0);
    echo json_encode([
        'label' => $label,
        'bytes' => is_string($data) ? strlen($data) : null,
        'width' => $w,
        'height' => $h,
        'megapixels' => $w > 0 ? round($w * $h / 1_000_000, 2) : null,
        'mime' => $info['mime'] ?? null,
    ], JSON_PRETTY_PRINT).PHP_EOL;
}

// WebP negotiation sample
$webpUrl = 'https://operationvstudio.com/cdn/shop/files/mg-1-100-gundam-vidar-01.jpg?v=1790914355&width=1100';
$ctx = stream_context_create([
    'http' => [
        'method' => 'GET',
        'header' => "Accept: image/webp,*/*\r\n",
        'timeout' => 20,
    ],
]);
$webpBody = @file_get_contents($webpUrl, false, $ctx);
$headers = $http_response_header ?? [];
echo json_encode(['webp_probe' => $webpUrl, 'headers' => array_slice($headers, 0, 5), 'bytes' => is_string($webpBody) ? strlen($webpBody) : null], JSON_PRETTY_PRINT).PHP_EOL;
