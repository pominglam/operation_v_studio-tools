<?php

declare(strict_types=1);

use App\Services\Shopify\Admin\Write\ShopifyPublicationScopeFilter;
use Tests\TestCase;

uses(TestCase::class);

it('excludes google publication from erp auto publish', function (): void {
    $filter = new ShopifyPublicationScopeFilter;
    $ids = $filter->publicationIdsForErpAutoPublish([
        ['id' => 'gid://shopify/Publication/1', 'name' => 'Online Store'],
        ['id' => 'gid://shopify/Publication/2', 'name' => 'Google & YouTube'],
        ['id' => 'gid://shopify/Publication/3', 'name' => 'Point of Sale'],
    ]);

    expect($ids)->toBe([
        'gid://shopify/Publication/1',
        'gid://shopify/Publication/3',
    ]);
});
