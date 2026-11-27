<?php

declare(strict_types=1);

use App\Models\StorefrontSearchAlias;
use App\Services\Storefront\SearchAliases\StorefrontSearchAliasPayloadBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('builds deterministic v2 storefront payload', function (): void {
    $builder = new StorefrontSearchAliasPayloadBuilder;

    $aliases = collect([
        new StorefrontSearchAlias([
            'alias' => 'snaa',
            'alias_key' => 'snaa',
            'canonical_query' => 'SNAA',
            'destination_type' => 'collection',
            'destination_value' => 'snaa',
            'enabled' => true,
        ]),
    ]);

    $payload = $builder->buildPayload($aliases);

    expect($payload)->toBe([
        'version' => 2,
        'aliases' => [
            'snaa' => [
                'canonical_query' => 'SNAA',
                'exact_destination' => '/collections/snaa',
            ],
        ],
    ]);
    expect($builder->toThemeJavaScript($payload))
        ->toContain('version')
        ->toContain('exact_destination')
        ->toContain('snaa');
});

it('builds map from enabled aliases only via repository', function (): void {
    StorefrontSearchAlias::query()->delete();
    StorefrontSearchAlias::query()->create([
        'alias' => 'snaa',
        'alias_key' => 'snaa',
        'canonical_query' => 'SNAA',
        'enabled' => true,
    ]);
    StorefrontSearchAlias::query()->create([
        'alias' => 'zzz',
        'alias_key' => 'zzz',
        'canonical_query' => 'ZZZ',
        'enabled' => false,
    ]);

    $builder = new StorefrontSearchAliasPayloadBuilder;
    $payload = $builder->buildPayload(app(\App\DAL\StorefrontSearchAliases\StorefrontSearchAliasRepository::class)->listEnabled());

    expect($payload['aliases'])->toBe(['snaa' => ['canonical_query' => 'SNAA']]);
});

it('changes payload hash when destination fields change', function (): void {
    $builder = new StorefrontSearchAliasPayloadBuilder;

    $without = $builder->buildPayload(collect([
        new StorefrontSearchAlias([
            'alias_key' => 'snaa',
            'canonical_query' => 'SNAA',
            'enabled' => true,
        ]),
    ]));

    $with = $builder->buildPayload(collect([
        new StorefrontSearchAlias([
            'alias_key' => 'snaa',
            'canonical_query' => 'SNAA',
            'destination_type' => 'collection',
            'destination_value' => 'snaa',
            'enabled' => true,
        ]),
    ]));

    expect($builder->hash($without))->not->toBe($builder->hash($with));
});
