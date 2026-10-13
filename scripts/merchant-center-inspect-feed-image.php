<?php

declare(strict_types=1);

$url = $argv[1] ?? '';
if ($url === '') {
    fwrite(STDERR, "Usage: php scripts/merchant-center-inspect-feed-image.php <url>\n");
    exit(1);
}

$data = file_get_contents($url);
if (! is_string($data)) {
    fwrite(STDERR, "fetch failed\n");
    exit(1);
}

$info = getimagesizefromstring($data);
$w = (int) ($info[0] ?? 0);
$h = (int) ($info[1] ?? 0);
echo json_encode([
    'url' => $url,
    'bytes' => strlen($data),
    'width' => $w,
    'height' => $h,
    'megapixels' => round(($w * $h) / 1_000_000, 2),
    'mime' => $info['mime'] ?? null,
], JSON_PRETTY_PRINT).PHP_EOL;

foreach ([4096, 3000, 2048] as $maxWidth) {
    $sep = str_contains($url, '?') ? '&' : '?';
    $variant = $url.$sep.'width='.$maxWidth;
    $headers = get_headers($variant, true);
    $cl = $headers['Content-Length'] ?? null;
    if (is_array($cl)) {
        $cl = end($cl);
    }
    $variantData = file_get_contents($variant);
    $vInfo = is_string($variantData) ? getimagesizefromstring($variantData) : false;
    $vw = (int) ($vInfo[0] ?? 0);
    $vh = (int) ($vInfo[1] ?? 0);
    echo json_encode([
        'variant' => $maxWidth,
        'url' => $variant,
        'bytes' => is_string($variantData) ? strlen($variantData) : null,
        'width' => $vw,
        'height' => $vh,
        'megapixels' => $vw > 0 ? round(($vw * $vh) / 1_000_000, 2) : null,
    ], JSON_PRETTY_PRINT).PHP_EOL;
}
