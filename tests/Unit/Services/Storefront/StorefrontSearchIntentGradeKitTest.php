<?php

declare(strict_types=1);

use App\Services\Storefront\SearchIntent\StorefrontSearchIntentResolveService;
use Tests\TestCase;

uses(TestCase::class);

it('resolves grade kit searches to kit shopify q and grade_kit_search strategy', function (): void {
    $service = app(StorefrontSearchIntentResolveService::class);

    $resolved = $service->resolve('mg guncannon', []);

    expect($resolved['resolver_strategy'])->toBe('grade_kit_search')
        ->and($resolved['canonical_query'])->toBe('guncannon')
        ->and($resolved['phrase_shaped'])->toBeFalse()
        ->and($resolved['exact_destination'])->toBeNull();
});
