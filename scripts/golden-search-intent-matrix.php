<?php

declare(strict_types=1);

/**
 * Prints resolver output for seed golden queries documented in
 * docs/requirements/storefront-search-intent.md
 *
 * Usage: docker exec pricing-tool-php php scripts/golden-search-intent-matrix.php
 */

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$normalize = app(App\Services\Storefront\SearchAliases\StorefrontSearchQueryNormalizeService::class);
$intent = app(App\Services\Storefront\SearchIntent\StorefrontSearchIntentResolveService::class);
$aliases = app(App\Services\Storefront\SearchAliases\StorefrontSearchAliasPayloadBuilder::class)
    ->buildPayload(app(App\DAL\StorefrontSearchAliases\StorefrontSearchAliasRepository::class)->listEnabled())['aliases'];

/** @var list<string> $queries */
$queries = [
    'snaa',
    'gundam x',
    'after war gundam x',
    'x gundam',
    'g gundam',
    'burning gundam',
    'god gundam',
    'kamiki burning',
    'wing gundam zero',
    'gundam seed',
    'seed gundam',
    'witch from mercury',
    'hg wing',
    'mgex',
    '30mm',
    '30 minute missions',
    'nu gundam',
    'unicorn gundam',
    'char counterattack',
    'entry grade',
    'real grade nu',
    'hgbf',
    'build fighters',
    'gunpla',
    'plamo',
];

$rows = [];
foreach ($queries as $query) {
    $resolved = $intent->resolve($query, $aliases);
    $rows[] = [
        'query' => $query,
        'matched_alias' => $resolved['matched_alias'],
        'canonical_query' => $resolved['canonical_query'],
        'exact_destination' => $resolved['exact_destination'],
        'phrase_shaped' => $resolved['phrase_shaped'],
        'resolver_strategy' => $resolved['resolver_strategy'],
    ];
}

echo json_encode($rows, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
