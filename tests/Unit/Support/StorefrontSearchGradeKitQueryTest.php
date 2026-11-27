<?php

declare(strict_types=1);

use App\Support\Storefront\StorefrontSearchGradeKitQuery;

it('detects mixed grade kit queries', function (): void {
    expect(StorefrontSearchGradeKitQuery::isMixedGradeKitQuery('mg guncannon'))->toBeTrue()
        ->and(StorefrontSearchGradeKitQuery::isMixedGradeKitQuery('guncannon'))->toBeFalse()
        ->and(StorefrontSearchGradeKitQuery::isMixedGradeKitQuery('burning gundam'))->toBeFalse()
        ->and(StorefrontSearchGradeKitQuery::shopifyKitQuery('mg guncannon'))->toBe('guncannon')
        ->and(StorefrontSearchGradeKitQuery::isMixedGradeKitQuery('real grade nu'))->toBeTrue()
        ->and(StorefrontSearchGradeKitQuery::shopifyKitQuery('real grade nu'))->toBe('rg nu')
        ->and(StorefrontSearchGradeKitQuery::shopifyKitQuery('hg wing'))->toBe('hg wing')
        ->and(StorefrontSearchGradeKitQuery::filterPhraseKey('real grade nu'))->toBe('rg nu')
        ->and(StorefrontSearchGradeKitQuery::isMixedGradeKitQuery('high grade'))->toBeFalse();
});

it('matches product titles for grade plus kit tokens', function (): void {
    expect(StorefrontSearchGradeKitQuery::titleMatches('MG 1/100 RX-77-2 GUNCANNON', 'mg guncannon'))->toBeTrue()
        ->and(StorefrontSearchGradeKitQuery::titleMatches('MG 1/100 GX-9900 Gundam X', 'mg guncannon'))->toBeFalse()
        ->and(StorefrontSearchGradeKitQuery::titleMatches('HGUC 1/144 RX-77-2 Guncannon', 'mg guncannon'))->toBeFalse()
        ->and(StorefrontSearchGradeKitQuery::titleMatches('HG 1/144 Light-type Guncannon', 'hg guncannon'))->toBeTrue()
        ->and(StorefrontSearchGradeKitQuery::titleMatches('RG 1/144 #32 RX-93 Nu GUNDAM', 'real grade nu'))->toBeTrue()
        ->and(StorefrontSearchGradeKitQuery::titleMatches('MG 1/100 RX-93 ν GUNDAM', 'real grade nu'))->toBeFalse()
        ->and(StorefrontSearchGradeKitQuery::titleMatches('MGEX 1/100 Unicorn Gundam', 'mg unicorn', 'mgex'))->toBeFalse()
        ->and(StorefrontSearchGradeKitQuery::titleMatches('MG 1/100 RX-77-2 GUNCANNON', 'mg guncannon', 'mg'))->toBeTrue();
});
