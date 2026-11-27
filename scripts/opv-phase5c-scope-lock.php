<?php

declare(strict_types=1);

$path = __DIR__.'/../storage/app/opv-phase5b-bandai-hgrgmg-title-plan.json';
$data = json_decode(file_get_contents($path), true);
$proposals = $data['proposals'] ?? [];

function normalizeWords(string $title): array
{
    $t = trim(preg_replace('/\s*\(PO\)\s*$/i', '', $title) ?? $title);
    $t = mb_strtolower($t);
    $t = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $t) ?? $t;
    $parts = preg_split('/\s+/', trim($t)) ?: [];

    return array_values(array_filter($parts, fn ($p) => $p !== ''));
}

function isCapsOnlyChange(string $current, string $proposed): bool
{
    return normalizeWords($current) === normalizeWords($proposed);
}

$scoped = [];
$held = [];
foreach ($proposals as $p) {
    if (($p['confidence'] ?? '') !== 'HIGH') {
        continue;
    }
    if (($p['current_quality_bucket'] ?? '') !== 'CAPITALIZATION_ONLY') {
        continue;
    }
    if (($p['change_type'] ?? '') !== 'product_title') {
        continue;
    }
    $current = (string) ($p['current_title'] ?? '');
    $proposed = (string) ($p['proposed_product_title'] ?? '');
    if ($current === $proposed) {
        continue;
    }
    if (! isCapsOnlyChange($current, $proposed)) {
        $held[] = ['sku' => $p['sku'], 'reason' => 'substantive_word_change', 'current' => $current, 'proposed' => $proposed];

        continue;
    }
    $sku = (string) $p['sku'];
    if (isset($scoped[$sku])) {
        continue;
    }
    $scoped[$sku] = $p;
}

$scoped = array_values($scoped);
echo json_encode([
    'scoped_count' => count($scoped),
    'held_substantive' => count($held),
    'held_samples' => array_slice($held, 0, 5),
    'scoped_skus' => array_column($scoped, 'sku'),
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE).PHP_EOL;
