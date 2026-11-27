<?php

declare(strict_types=1);

use App\Services\Storefront\SearchIntent\StorefrontSearchIntentResolveService;
use App\Support\Storefront\StorefrontSearchProductTokenQuery;
use Tests\TestCase;

uses(TestCase::class);

it('routes short nu query through product-token search', function (): void {
    expect(StorefrontSearchProductTokenQuery::isProductTokenQuery('nu'))->toBeTrue();

    $resolved = app(StorefrontSearchIntentResolveService::class)->resolve('nu', []);

    expect($resolved['resolver_strategy'])->toBe('product_token_search')
        ->and($resolved['canonical_query'])->toBe('"nu"')
        ->and($resolved['exact_destination'])->toBeNull();
});
