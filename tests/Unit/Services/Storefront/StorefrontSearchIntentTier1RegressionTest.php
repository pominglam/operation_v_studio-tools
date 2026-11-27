<?php

declare(strict_types=1);

use App\Models\StorefrontSearchAlias;
use App\Services\Storefront\SearchIntent\StorefrontSearchIntentRegressionService;
use App\Support\Storefront\StorefrontSearchAliasCollectionHandle;
use App\Support\Storefront\StorefrontSearchResolverMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    StorefrontSearchAlias::query()->delete();

    foreach ([
        ['alias' => 'snaa', 'alias_key' => 'snaa', 'canonical_query' => 'SNAA', 'destination_value' => 'snaa'],
        ['alias' => 'gundam x', 'alias_key' => 'gundam x', 'canonical_query' => 'Gundam X', 'destination_value' => 'gundam-x'],
        ['alias' => 'g gundam', 'alias_key' => 'g gundam', 'canonical_query' => 'G Gundam', 'destination_value' => 'g-gundam'],
    ] as $row) {
        StorefrontSearchAlias::query()->create([
            'alias' => $row['alias'],
            'alias_key' => $row['alias_key'],
            'canonical_query' => $row['canonical_query'],
            'destination_type' => StorefrontSearchAliasCollectionHandle::DESTINATION_TYPE_COLLECTION,
            'destination_value' => $row['destination_value'],
            'enabled' => true,
        ]);
    }
});

it('passes tier 1 resolver regression matrix', function (): void {
    $report = app(StorefrontSearchIntentRegressionService::class)->runResolverRegression(
        StorefrontSearchResolverMode::LegacyV2,
    );

    expect($report['failed'])->toBe(0)
        ->and($report['passed'])->toBeGreaterThan(0);

    foreach ($report['results'] as $row) {
        expect($row['pass'])->toBeTrue('Query '.$row['query'].': '.implode('; ', $row['errors']));
    }
});
