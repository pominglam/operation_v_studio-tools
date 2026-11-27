<?php

declare(strict_types=1);

use App\Services\Storefront\SearchAliases\StorefrontSearchQueryNormalizeService;

it('resolves exact destination for whole-query alias match only', function (): void {
    $service = new StorefrontSearchQueryNormalizeService;

    $entries = [
        'snaa' => [
            'canonical_query' => 'SNAA',
            'exact_destination' => '/collections/snaa',
        ],
    ];

    expect($service->resolve('Snaa', $entries))->toMatchArray([
        'original_query' => 'Snaa',
        'canonical_query' => 'SNAA',
        'matched_alias' => 'snaa',
        'exact_destination' => '/collections/snaa',
    ]);

    expect($service->resolve(' snaa ', $entries)['exact_destination'])->toBe('/collections/snaa');
    expect($service->resolve('snaa blade king', $entries)['exact_destination'])->toBeNull();
    expect($service->resolve('snaa blade king', $entries)['canonical_query'])->toBe('snaa blade king');
});

it('supports v1 string alias entries without destinations', function (): void {
    $service = new StorefrontSearchQueryNormalizeService;

    $entries = ['snaa' => 'SNAA'];

    expect($service->resolve('snaa', $entries)['exact_destination'])->toBeNull();
    expect($service->resolve('snaa', $entries)['canonical_query'])->toBe('SNAA');
});

it('extracts alias entries from v2 payload', function (): void {
    $service = new StorefrontSearchQueryNormalizeService;

    $payload = [
        'version' => 2,
        'aliases' => [
            'snaa' => [
                'canonical_query' => 'SNAA',
                'exact_destination' => '/collections/snaa',
            ],
        ],
    ];

    expect($service->aliasEntriesFromPayload($payload))->toBe($payload['aliases']);
});
