<?php

declare(strict_types=1);

use App\Support\Storefront\StorefrontSearchAliasCollectionHandle;

it('validates shopify collection handle format and rejects urls', function (): void {
    expect(StorefrontSearchAliasCollectionHandle::isValidFormat('snaa'))->toBeTrue();
    expect(StorefrontSearchAliasCollectionHandle::isValidFormat('model-kits'))->toBeTrue();
    expect(StorefrontSearchAliasCollectionHandle::isValidFormat('https://evil.test/snaa'))->toBeFalse();
    expect(StorefrontSearchAliasCollectionHandle::isValidFormat('/collections/snaa'))->toBeFalse();
    expect(StorefrontSearchAliasCollectionHandle::isValidFormat('javascript:alert(1)'))->toBeFalse();
    expect(StorefrontSearchAliasCollectionHandle::collectionPath('snaa'))->toBe('/collections/snaa');
});
