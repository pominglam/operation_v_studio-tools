<?php

declare(strict_types=1);

use App\Services\Storefront\SearchIntent\StorefrontSearchIntentLexiconBuilder;
use App\Services\Storefront\SearchIntent\StorefrontSearchIntentResolveService;
use App\Services\Storefront\SearchIntent\StorefrontSearchTaxonomyIndexBuilder;
use App\Support\Storefront\StorefrontSearchResolverMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    \App\Models\StorefrontSearchAlias::query()->delete();
});

it('maps macross phrase key to Macross Delta collection in taxonomy index', function (): void {
    $index = app(StorefrontSearchTaxonomyIndexBuilder::class)->buildFromLexiconEntries(
        app(StorefrontSearchIntentLexiconBuilder::class)->buildPayload()['entries'],
    );

    expect($index)->toHaveKey('macross')
        ->and($index['macross']['destination'])->toBe('/collections/macross-delta');
});

it('maps eva phrase key to Evangelion collection in taxonomy index', function (): void {
    $index = app(StorefrontSearchTaxonomyIndexBuilder::class)->buildFromLexiconEntries(
        app(StorefrontSearchIntentLexiconBuilder::class)->buildPayload()['entries'],
    );

    expect($index)->toHaveKey('eva')
        ->and($index['eva']['destination'])->toBe('/collections/evangelion');
});

it('resolves eva with taxonomy v3 to collection hop', function (): void {
    $resolved = app(StorefrontSearchIntentResolveService::class)->resolve(
        'eva',
        [],
        StorefrontSearchResolverMode::TaxonomyV3,
    );

    expect($resolved['resolver_strategy'])->toBe('taxonomy_index_hop')
        ->and($resolved['exact_destination'])->toBe('/collections/evangelion')
        ->and($resolved['canonical_query'])->toBe('Evangelion');
});

it('resolves macross with taxonomy v3 to collection hop', function (): void {
    $resolved = app(StorefrontSearchIntentResolveService::class)->resolve(
        'macross',
        [],
        StorefrontSearchResolverMode::TaxonomyV3,
    );

    expect($resolved['resolver_strategy'])->toBe('taxonomy_index_hop')
        ->and($resolved['exact_destination'])->toBe('/collections/macross-delta')
        ->and($resolved['canonical_query'])->toBe('Macross Delta');
});

it('passes tier 1 matrix under taxonomy v3 outcome regression', function (): void {
    $report = app(\App\Services\Storefront\SearchIntent\StorefrontSearchIntentRegressionService::class)
        ->runResolverRegression(StorefrontSearchResolverMode::TaxonomyV3, true);

    expect($report['failed'])->toBe(0)
        ->and($report['passed'])->toBeGreaterThan(0);
});
