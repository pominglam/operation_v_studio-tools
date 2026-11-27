<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$resolve = app(App\Services\Storefront\SearchIntent\StorefrontSearchIntentResolveService::class);

foreach (['nu', 'nu hg', 'hg nu', 'nu sd', 'sd nu', 'nu mg', 'mg nu', 'real grade nu', 'high grade nu'] as $q) {
    $out = $resolve->resolve($q, []);
    echo str_pad($q, 18).' => '.$out['resolver_strategy']
        .' canon='.json_encode($out['canonical_query'])
        .' payload='.json_encode($out['resolver_payload'], JSON_UNESCAPED_UNICODE)
        .PHP_EOL;
}
