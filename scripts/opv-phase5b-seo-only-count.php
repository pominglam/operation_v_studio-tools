<?php

declare(strict_types=1);

$path = __DIR__.'/../storage/app/opv-phase5b-bandai-hgrgmg-title-plan.json';
$data = json_decode(file_get_contents($path), true);
$seoOnly = 0;
$longGood = 0;
foreach ($data['proposals'] ?? [] as $p) {
    if (($p['current_quality_bucket'] ?? '') === 'GOOD') {
        $rendered = ($p['current_title'] ?? '').' – Operation V Studio';
        if (strlen($rendered) > 65) {
            $longGood++;
            $seoOnly++;
        }
    }
}
echo json_encode(['long_good_needing_seo_title_later' => $seoOnly, 'long_good' => $longGood], JSON_PRETTY_PRINT).PHP_EOL;
