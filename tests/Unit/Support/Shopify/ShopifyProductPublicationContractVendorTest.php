<?php

declare(strict_types=1);

use App\Support\Shopify\ShopifyProductPublicationContract;

it('rejects supplier strings as public vendor', function (): void {
    expect(fn () => ShopifyProductPublicationContract::assertPublicVendor('PLAMOD', 'productSet.vendor'))
        ->toThrow(InvalidArgumentException::class);

    expect(fn () => ShopifyProductPublicationContract::assertPublicVendor('Operation V Studio', 'productSet.vendor'))
        ->toThrow(InvalidArgumentException::class);
});

it('accepts resolver-approved public vendor values', function (): void {
    ShopifyProductPublicationContract::assertPublicVendor('Bandai Spirits', 'productSet.vendor');
    ShopifyProductPublicationContract::assertPublicVendor('Good Smile Company', 'productSet.vendor');
    expect(true)->toBeTrue();
});

it('blocks arbitrary vendor in productSet payloads', function (): void {
    expect(fn () => ShopifyProductPublicationContract::assertProductSet([
        'title' => 'Test',
        'vendor' => 'Random Brand Co',
        'variants' => [],
    ]))->toThrow(InvalidArgumentException::class);
});
