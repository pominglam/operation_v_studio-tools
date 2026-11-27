<?php

declare(strict_types=1);

use App\Support\Storefront\StorefrontSearchGradeKitQuery;
use App\Support\Storefront\StorefrontSearchSublineKitQuery;
use Tests\TestCase;

uses(TestCase::class);

it('parses verka nu as subline kit search', function (): void {
    expect(StorefrontSearchSublineKitQuery::isMixedSublineKitQuery('verka nu'))->toBeTrue()
        ->and(StorefrontSearchSublineKitQuery::shopifyKitQuery('verka nu'))->toBe('nu ver ka')
        ->and(StorefrontSearchSublineKitQuery::filterPhraseKey('verka nu'))->toBe('ver_ka nu');
});

it('falls back product guard phrase from mg god gundam filter key', function (): void {
    config([
        'storefront_search.product_title_guard_phrases' => [
            'burning gundam',
            'god gundam',
            'kamiki burning',
        ],
    ]);

    expect(StorefrontSearchGradeKitQuery::productGuardPhraseFromGradeKitFilterKey('mg god gundam'))
        ->toBe('god gundam');
});

it('matches ver ka nu kit when subline tag is present', function (): void {
    $title = 'MG 1/100 RX-93 Nu Gundam Ver.Ka';
    expect(StorefrontSearchSublineKitQuery::titleMatches($title, 'ver_ka nu', 'ver_ka'))->toBeTrue();
});
