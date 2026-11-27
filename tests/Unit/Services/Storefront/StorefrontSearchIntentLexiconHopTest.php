<?php

declare(strict_types=1);

use App\Services\Storefront\SearchIntent\StorefrontSearchIntentLexiconBuilder;
use App\Services\Storefront\SearchIntent\StorefrontSearchIntentResolveService;
use Tests\TestCase;

uses(TestCase::class);

it('exposes spoken and compact grade keys that hop to the shelf collection', function (): void {
    $payload = app(StorefrontSearchIntentLexiconBuilder::class)->buildPayload();
    $resolve = app(StorefrontSearchIntentResolveService::class);

    $rg = null;
    foreach ($payload['entries'] as $entry) {
        if ($entry['handle'] === 'real-grade-rg') {
            $rg = $entry;
            break;
        }
    }

    expect($rg)->not->toBeNull()
        ->and($rg['keys'])->toContain('real grade')
        ->and($rg['keys'])->toContain('realgrade')
        ->and($rg['keys'])->toContain('rg');

    foreach (['real grade', 'realgrade', 'rg'] as $query) {
        $resolved = $resolve->resolve($query, []);
        expect($resolved['resolver_strategy'])->toBe('compositional_shelf')
            ->and($resolved['exact_destination'])->toBe('/collections/real-grade-rg');
    }

    $mixed = $resolve->resolve('real grade nu', []);
    expect($mixed['resolver_strategy'])->toBe('grade_kit_search')
        ->and($mixed['exact_destination'])->toBeNull();
});

it('hops line and grade short codes from primary shelf tags', function (): void {
    $resolve = app(StorefrontSearchIntentResolveService::class);

    expect($resolve->resolve('30mf', [])['exact_destination'])->toBe('/collections/30-minutes-fantasy')
        ->and($resolve->resolve('mgsd', [])['exact_destination'])->toBe('/collections/master-grade-sd-mgsd')
        ->and($resolve->resolve('sd', [])['exact_destination'])->toBe('/collections/sd-gundam')
        ->and($resolve->resolve('30mm', [])['exact_destination'])->toBe('/collections/30-minutes-missions');
});
