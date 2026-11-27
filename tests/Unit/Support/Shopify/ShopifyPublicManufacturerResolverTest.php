<?php

declare(strict_types=1);

use App\Models\Product;
use App\Support\Shopify\ShopifyPublicManufacturerResolver;

it('uses only the normalized manufacturer for future Shopify Vendor mapping', function (): void {
    $product = new Product;
    $product->manufacturer = '  GOOD SMILE COMPANY ';
    $product->vendor = 'SECRET SUPPLIER';
    $product->brand = 'SECRET FRANCHISE';

    expect(ShopifyPublicManufacturerResolver::forProduct($product))
        ->toBe('Good Smile Company')
        ->not->toBe($product->vendor)
        ->not->toBe($product->brand);
});

it('normalizes approved manufacturer aliases', function (string $raw, string $expected): void {
    $product = new Product;
    $product->manufacturer = $raw;

    expect(ShopifyPublicManufacturerResolver::forProduct($product))->toBe($expected);
})->with([
    'Bandai Hobby' => ['BANDAI HOBBY', 'Bandai Spirits'],
    'Bandai Spirits' => ['bandai spirits', 'Bandai Spirits'],
    'Good Smile Company' => ['GSC', 'Good Smile Company'],
    'Kotobukiya' => ['KOTOBUKIYA', 'Kotobukiya'],
    'SNAA' => ['snaa', 'SNAA'],
    'Stedi' => ['STEDI', 'Stedi'],
    '52TOYS' => ['52toys', '52TOYS'],
    'DODOWO' => ['dodowo', 'DODOWO'],
    'S-FIRE' => ['s-fire', 'S-FIRE'],
    'BellFine' => ['bellfine', 'BellFine'],
    'MOSHOWTOYS' => ['moshowtoys', 'MOSHOWTOYS'],
]);

it('fails safely when manufacturer is missing or unapproved', function (?string $manufacturer): void {
    $product = new Product;
    $product->manufacturer = $manufacturer;
    $product->vendor = 'Plamod';
    $product->brand = 'Gundam';

    expect(ShopifyPublicManufacturerResolver::forProduct($product))->toBeNull();
})->with([
    'missing' => null,
    'blank' => '  ',
    'shop name is not a fallback' => 'Operation V Studio',
    'supplier is not a fallback' => 'Plamod',
    'unknown manufacturer needs review' => 'Mystery Manufacturer',
]);
