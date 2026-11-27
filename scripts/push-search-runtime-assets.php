<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$themeRoot = realpath(__DIR__.'/../../ovs-shopify-theme');
if ($themeRoot === false) {
    fwrite(STDERR, "Theme root missing\n");
    exit(1);
}

$files = [
    'assets/ovs-search-query-normalize.js',
    'assets/ovs-storefront-product-token-search.js',
];

$payload = [];
foreach ($files as $relative) {
    $path = $themeRoot.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative);
    $body = file_get_contents($path);
    if ($body === false) {
        fwrite(STDERR, "Missing {$path}\n");
        exit(1);
    }
    $payload[$relative] = $body;
}

$ids = app(App\Services\Storefront\SearchAliases\StorefrontSearchAliasThemeWriterService::class)
    ->upsertFiles($payload);

echo 'Upserted to themes: '.implode(',', $ids).PHP_EOL;
foreach (array_keys($payload) as $name) {
    echo '  '.$name.' bytes='.strlen($payload[$name]).PHP_EOL;
}
