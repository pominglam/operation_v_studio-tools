<?php

$d = json_decode(file_get_contents(__DIR__.'/../storage/app/opv-phase5b-bandai-hgrgmg-title-plan.json'), true);
$seen = [];
$by = ['HG' => [], 'RG' => [], 'MG' => []];
foreach ($d['proposals'] as $p) {
    if (($p['confidence'] ?? '') !== 'HIGH' || ($p['current_quality_bucket'] ?? '') !== 'CAPITALIZATION_ONLY' || ($p['change_type'] ?? '') !== 'product_title') {
        continue;
    }
    $sku = (string) $p['sku'];
    if (isset($seen[$sku])) {
        continue;
    }
    $seen[$sku] = true;
    $g = (string) ($p['grade'] ?? '?');
    $by[$g][] = $sku;
}
foreach ($by as $g => $skus) {
    echo $g.' '.count($skus).': '.implode(',', array_slice($skus, 0, 20)).PHP_EOL;
}
