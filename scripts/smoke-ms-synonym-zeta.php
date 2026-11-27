<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$resolve = app(App\Services\Storefront\SearchIntent\StorefrontSearchIntentResolveService::class);

foreach (['zeta', 'z gundam', 'zeta gundam', 'Lightning Z', 'gp01', 'zephyranthes'] as $q) {
    $out = $resolve->resolve($q, []);
    echo $q.' => '.$out['resolver_strategy'].' filter='.($out['resolver_payload']['filter_phrase_key'] ?? '').PHP_EOL;
}

$titles = [
    'RG 1/144 #10 Zeta Gundam',
    'MG 1/100 ZETA GUNDAM Ver.Ka',
    'HGBF 1/144 Lightning Z Gundam',
    'GG Z GUNDAM MS COLLECTION',
    'HGUC 1/144 #18 GP01Fb Gundam',
    'MG GP-01 Gundam',
    'MG 1/100 Blitz Gundam',
    'HGUC 1/144 #111 ZZ Gundam',
];

foreach ($titles as $t) {
    $zeta = App\Support\Storefront\StorefrontSearchMsSynonymCatalog::titleMatchesToken($t, 'zeta') ? 'Y' : 'N';
    $gp = App\Support\Storefront\StorefrontSearchMsSynonymCatalog::titleMatchesToken($t, 'gp01') ? 'Y' : 'N';
    $zep = App\Support\Storefront\StorefrontSearchMsSynonymCatalog::titleMatchesToken($t, 'zephyranthes') ? 'Y' : 'N';
    echo "zeta={$zeta} gp01={$gp} zep={$zep} | {$t}".PHP_EOL;
}
