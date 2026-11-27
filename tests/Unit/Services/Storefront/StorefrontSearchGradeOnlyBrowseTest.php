<?php

declare(strict_types=1);

use App\Services\Storefront\SearchIntent\StorefrontSearchIntentResolveService;
use App\Support\Storefront\StorefrontSearchProductTokenQuery;
use Tests\TestCase;

uses(TestCase::class);

it('resolves re100 and re 100 to grade_only_search instead of product token', function (string $query): void {
    $resolve = app(StorefrontSearchIntentResolveService::class);
    $resolved = $resolve->resolve($query, []);

    expect($resolved['resolver_strategy'])->toBe('grade_only_search')
        ->and($resolved['exact_destination'])->toBeNull()
        ->and($resolved['resolver_payload']['mk_grade'] ?? null)->toBe('re')
        ->and($resolved['canonical_query'])->toBe('RE/100');

    $phraseKey = StorefrontSearchProductTokenQuery::normalizePhraseKey($query);
    expect(StorefrontSearchProductTokenQuery::isProductTokenQuery($phraseKey))->toBeFalse();
})->with(['re100', 're 100', 'RE/100']);
