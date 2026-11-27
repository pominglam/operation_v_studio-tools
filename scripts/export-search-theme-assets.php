<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$themeRoot = getenv('THEME_ROOT');
if (is_string($themeRoot) && $themeRoot !== '') {
    $mirror = realpath($themeRoot);
} else {
    $mirror = realpath(__DIR__.'/../../ovs-shopify-theme');
}

if ($mirror === false) {
    $mirror = storage_path('storefront-theme-export');
    if (! is_dir($mirror) && ! mkdir($mirror, 0755, true) && ! is_dir($mirror)) {
        fwrite(STDERR, "Theme mirror not found and could not create {$mirror}\n");
        exit(1);
    }
}

$lexicon = app(App\Services\Storefront\SearchIntent\StorefrontSearchIntentLexiconBuilder::class);
$telemetry = app(App\Services\Storefront\SearchTelemetry\StorefrontSearchTelemetryConfigBuilder::class);
$aliasBuilder = app(App\Services\Storefront\SearchAliases\StorefrontSearchAliasPayloadBuilder::class);
$aliasRepository = app(App\DAL\StorefrontSearchAliases\StorefrontSearchAliasRepository::class);

$writes = [
    'assets/ovs-search-intent-lexicon.js' => $lexicon->toThemeJavaScript($lexicon->buildPayload()),
    'assets/ovs-search-telemetry-config.js' => $telemetry->toThemeJavaScript($telemetry->build()),
    'assets/ovs-search-query-aliases.js' => $aliasBuilder->toThemeJavaScript($aliasBuilder->buildPayload($aliasRepository->listEnabled())),
];

foreach ($writes as $relative => $body) {
    $path = $mirror.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative);
    $dir = dirname($path);
    if (! is_dir($dir) && ! mkdir($dir, 0755, true) && ! is_dir($dir)) {
        fwrite(STDERR, "Could not create directory {$dir}\n");
        exit(1);
    }
    file_put_contents($path, $body);
    echo "Wrote {$relative}\n";
}
