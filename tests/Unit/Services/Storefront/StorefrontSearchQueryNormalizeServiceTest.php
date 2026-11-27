<?php

declare(strict_types=1);

use App\Services\Storefront\SearchAliases\StorefrontSearchQueryNormalizeService;

it('normalizes exact snaa variants to SNAA', function (): void {
    $service = new StorefrontSearchQueryNormalizeService;
    $map = ['snaa' => 'SNAA'];

    expect($service->normalize('snaa', $map))->toBe('SNAA');
    expect($service->normalize('Snaa', $map))->toBe('SNAA');
    expect($service->normalize('SnAa', $map))->toBe('SNAA');
    expect($service->normalize('  snaa  ', $map))->toBe('SNAA');
    expect($service->normalize('SNAA', $map))->toBe('SNAA');
});

it('leaves multi-word queries without short or ubiquitous tokens unchanged', function (): void {
    $service = new StorefrontSearchQueryNormalizeService;
    $map = ['snaa' => 'SNAA'];

    expect($service->normalize('snaa blade king', $map))->toBe('snaa blade king');
    expect($service->normalize('barbatos', $map))->toBe('barbatos');
    expect($service->normalize('master grade', $map))->toBe('master grade');
});

it('phrase-shapes multi-word queries that include a short token', function (): void {
    $service = new StorefrontSearchQueryNormalizeService;

    expect($service->normalize('gundam x', []))->toBe('"gundam x"');
    expect($service->normalize('Gundam X', []))->toBe('"Gundam X"');
    expect($service->normalize('mg x', []))->toBe('"mg x"');
    expect($service->normalize('00 raiser', []))->toBe('"00 raiser"');
});

it('does not phrase-shape grade prefix plus kit name searches', function (): void {
    $service = new StorefrontSearchQueryNormalizeService;

    expect($service->normalize('mg guncannon', []))->toBe('mg guncannon');
    expect($service->normalize('MG Guncannon', []))->toBe('MG Guncannon');
    expect($service->normalize('hg guncannon', []))->toBe('hg guncannon');
    expect($service->normalize('rg unicorn', []))->toBe('rg unicorn');
});

it('phrase-shapes multi-word queries that include a ubiquitous catalog token', function (): void {
    $service = new StorefrontSearchQueryNormalizeService;

    expect($service->normalize('burning gundam', []))->toBe('"burning gundam"');
    expect($service->normalize('Wing Gundam', []))->toBe('"Wing Gundam"');
    expect($service->normalize('rg gunpla', []))->toBe('"rg gunpla"');
    expect($service->normalize('gundam', []))->toBe('gundam');
});

it('does not phrase-shape shopify syntax or already-quoted queries', function (): void {
    $service = new StorefrontSearchQueryNormalizeService;

    expect($service->normalize('"gundam x"', []))->toBe('"gundam x"');
    expect($service->normalize('title:gundam', []))->toBe('title:gundam');
    expect($service->normalize('gundam OR wing', []))->toBe('gundam OR wing');
});

it('prefers exact-intent alias destination over phrase shaping', function (): void {
    $service = new StorefrontSearchQueryNormalizeService;
    $entries = [
        'gundam x' => [
            'canonical_query' => 'Gundam X',
            'exact_destination' => '/collections/gundam-x',
        ],
    ];

    $resolved = $service->resolve('gundam x', $entries);

    expect($resolved['canonical_query'])->toBe('Gundam X')
        ->and($resolved['exact_destination'])->toBe('/collections/gundam-x')
        ->and($resolved['phrase_shaped'])->toBeFalse();
});

it('ignores disabled aliases via empty map', function (): void {
    $service = new StorefrontSearchQueryNormalizeService;

    expect($service->normalize('snaa', []))->toBe('snaa');
});
