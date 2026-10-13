<?php

declare(strict_types=1);

use App\Services\Shopify\Admin\Write\ShopifyProductSetPayloadValidator;
use App\Support\Shopify\ShopifyProductPublicationContract;

it('requires productOptions when variants include optionValues', function (): void {
    expect(fn () => ShopifyProductSetPayloadValidator::assertValid([
        'id' => 'gid://shopify/Product/1',
        'variants' => [
            [
                'id' => 'gid://shopify/ProductVariant/1',
                'optionValues' => [
                    ['optionName' => 'Title', 'name' => 'Default Title'],
                ],
            ],
        ],
    ]))->toThrow(\InvalidArgumentException::class, 'productOptions');
});

it('accepts productOptions with variant optionValues', function (): void {
    ShopifyProductSetPayloadValidator::assertValid([
        'id' => 'gid://shopify/Product/1',
        'productOptions' => [
            [
                'name' => 'Title',
                'values' => [
                    ['name' => 'Default Title'],
                ],
            ],
        ],
        'variants' => [
            [
                'id' => 'gid://shopify/ProductVariant/1',
                'optionValues' => [
                    ['optionName' => 'Title', 'name' => 'Default Title'],
                ],
            ],
        ],
    ]);

    expect(true)->toBeTrue();
});

it('allows payloads without variants', function (): void {
    ShopifyProductSetPayloadValidator::assertValid([
        'id' => 'gid://shopify/Product/1',
        'status' => 'ACTIVE',
    ]);

    expect(true)->toBeTrue();
});

it('rejects unapproved native product fields', function (string $field): void {
    expect(fn () => ShopifyProductSetPayloadValidator::assertValid([
        'id' => 'gid://shopify/Product/1',
        $field => 'private-value',
    ]))->toThrow(\InvalidArgumentException::class, 'productSet.'.$field);
})->with([
    'supplier vendor' => 'vendor',
    'cost' => 'cost',
    'purchase order identifier' => 'purchaseOrderId',
    'customer email' => 'customerEmail',
    'SEO before approval' => 'seo',
]);

it('rejects unapproved nested variant fields', function (): void {
    expect(fn () => ShopifyProductSetPayloadValidator::assertValid([
        'variants' => [
            [
                'optionValues' => [
                    ['optionName' => 'Title', 'name' => 'Default Title'],
                ],
                'holdQty' => 4,
            ],
        ],
        'productOptions' => [
            [
                'name' => 'Title',
                'values' => [
                    ['name' => 'Default Title'],
                ],
            ],
        ],
    ]))->toThrow(\InvalidArgumentException::class, 'productSet.variants.0.holdQty');
});

it('rejects internal database ids in Shopify identifier slots', function (array $payload, string $path): void {
    expect(fn () => ShopifyProductSetPayloadValidator::assertValid($payload))
        ->toThrow(\InvalidArgumentException::class, $path);
})->with([
    'product id' => [['id' => 123], 'productSet.id'],
    'variant id' => [['variants' => [['id' => '123']]], 'productSet.variants.0.id'],
    'location id' => [[
        'variants' => [[
            'inventoryQuantities' => [['locationId' => 123, 'name' => 'available', 'quantity' => 1]],
        ]],
    ], 'productSet.variants.0.inventoryQuantities.0.locationId'],
]);

it('rejects unapproved metafield namespace keys and types', function (array $metafield): void {
    expect(fn () => ShopifyProductSetPayloadValidator::assertValid([
        'metafields' => [$metafield],
    ]))->toThrow(\InvalidArgumentException::class, 'metafield');
})->with([
    'unknown namespace' => [[
        'namespace' => 'erp_internal',
        'key' => 'unit_cost',
        'type' => 'single_line_text_field',
        'value' => '10.00',
    ]],
    'unknown approved-namespace key' => [[
        'namespace' => 'ovs_taxonomy',
        'key' => 'supplier',
        'type' => 'single_line_text_field',
        'value' => 'Plamod',
    ]],
    'wrong approved-key type' => [[
        'namespace' => 'ovs_taxonomy',
        'key' => 'manufacturer',
        'type' => 'json',
        'value' => '"Bandai Spirits"',
    ]],
]);

it('rejects unapproved product tags', function (): void {
    expect(fn () => ShopifyProductSetPayloadValidator::assertValid([
        'tags' => ['supplier:plamod'],
    ]))->toThrow(\InvalidArgumentException::class, 'productSet.tags.0');
});

it('rejects unapproved direct metafield writes', function (): void {
    expect(fn () => ShopifyProductPublicationContract::assertMetafieldSet([
        [
            'ownerId' => 'gid://shopify/Product/1',
            'namespace' => 'ovs_store_preorder',
            'key' => 'internal_po_cost',
            'type' => 'single_line_text_field',
            'value' => '88.88',
        ],
    ]))->toThrow(\InvalidArgumentException::class, 'internal_po_cost');
});

it('rejects an internal database id as a direct metafield owner', function (): void {
    expect(fn () => ShopifyProductPublicationContract::assertMetafieldSet([
        [
            'ownerId' => 123,
            'namespace' => 'ovs_store_preorder',
            'key' => 'status',
            'type' => 'single_line_text_field',
            'value' => 'open',
        ],
    ]))->toThrow(\InvalidArgumentException::class, 'metafields.0.ownerId');
});

it('rejects image source urls that expose an ERP asset id', function (): void {
    expect(fn () => ShopifyProductSetPayloadValidator::assertValid([
        'files' => [
            [
                'originalSource' => 'https://tunnel.example/shopify-images/123/9999/'.str_repeat('a', 64).'/kit-01-123.png',
                'alt' => 'Kit',
                'filename' => 'kit-01-123.png',
                'contentType' => 'IMAGE',
            ],
        ],
    ]))->toThrow(\InvalidArgumentException::class, 'opaque public image token');
});

it('also rejects ERP asset ids in variant file inputs', function (): void {
    expect(fn () => ShopifyProductSetPayloadValidator::assertValid([
        'variants' => [
            [
                'file' => [
                    'originalSource' => 'https://tunnel.example/shopify-images/123/9999/'.str_repeat('a', 64).'/kit.png',
                    'contentType' => 'IMAGE',
                ],
            ],
        ],
    ]))->toThrow(\InvalidArgumentException::class, 'opaque public image token');
});

it('records prohibited ERP source fields in the central contract', function (string $field): void {
    expect(ShopifyProductPublicationContract::NEVER_PUBLISH_SOURCE_FIELDS)->toContain($field);
})->with([
    'supplier' => 'vendor',
    'legacy franchise field' => 'brand',
    'raw cost' => 'cost',
    'unit cost' => 'latest_unit_cost',
    'landed cost' => 'latest_landed_unit_cost',
    'purchase price' => 'purchase_price',
    'preorder PO cost' => 'po_cost_cad',
    'wholesale price' => 'wholesale_price',
    'margin' => 'margin',
    'internal notes' => 'internal_notes',
    'supplier account' => 'supplier_account',
    'supplier SKU' => 'supplier_sku',
    'ordered quantity' => 'order_qty',
    'filled quantity' => 'filled_qty',
    'hold quantity' => 'hold_qty',
    'maintain quantity' => 'maintain_qty',
    'already ordered quantity' => 'already_ordered_qty',
    'purchase order' => 'purchase_order_id',
    'purchase order number' => 'purchase_order_number',
    'customer' => 'customer_id',
    'customer email' => 'customer_email',
    'order' => 'order_id',
    'order number' => 'order_number',
    'token' => 'access_token',
    'API key' => 'api_key',
    'client secret' => 'client_secret',
    'database id' => 'id',
    'raw metadata' => 'payload_json',
    'external attributes' => 'attributes_json',
    'source URL' => 'source_url',
]);

it('accepts the complete approved publication shape', function (): void {
    ShopifyProductSetPayloadValidator::assertValid([
        'id' => 'gid://shopify/Product/1',
        'title' => 'HG 1/144 Test',
        'descriptionHtml' => '<p>Safe body.</p>',
        'productType' => 'HG',
        'tags' => ['mk:dept:model-kits', 'latest arrival'],
        'metafields' => [
            [
                'namespace' => 'ovs_taxonomy',
                'key' => 'manufacturer',
                'type' => 'single_line_text_field',
                'value' => 'Bandai Spirits',
            ],
            [
                'namespace' => 'ovs_catalog',
                'key' => 'latest_po_received_date',
                'type' => 'date',
                'value' => '2026-09-17',
            ],
        ],
        'status' => 'ACTIVE',
        'productOptions' => [
            [
                'name' => 'Title',
                'values' => [
                    ['name' => 'Default Title'],
                ],
            ],
        ],
        'variants' => [
            [
                'id' => 'gid://shopify/ProductVariant/1',
                'optionValues' => [
                    ['optionName' => 'Title', 'name' => 'Default Title'],
                ],
                'sku' => '5060358',
                'barcode' => '4573102603586',
                'price' => '15.99',
                'inventoryItem' => ['tracked' => true],
                'inventoryQuantities' => [
                    [
                        'locationId' => 'gid://shopify/Location/1',
                        'name' => 'available',
                        'quantity' => 3,
                    ],
                ],
            ],
        ],
    ]);

    expect(true)->toBeTrue();
});
