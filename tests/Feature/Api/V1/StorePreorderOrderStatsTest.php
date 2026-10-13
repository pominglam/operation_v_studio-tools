<?php

declare(strict_types=1);

use App\Models\Product;
use App\Models\Shopify\ShopifyOrder;
use App\Models\Shopify\ShopifyOrderLineItem;
use App\Models\StorePreorder;

it('counts only preorder lines placed after the offer opened', function (): void {
    $product = Product::query()->create([
        'sku' => 'SNAA-ORDER-STATS',
        'description' => 'SNAA order stats regression',
        'vendor' => 'SNAA',
    ]);
    StorePreorder::query()->create([
        'product_id' => $product->id,
        'plamod_sku' => $product->sku,
        'status' => 'open',
        'deposit_percent' => '20.00',
        'opened_at' => '2026-09-22 09:57:08',
    ]);

    $createLine = function (
        string $suffix,
        string $orderedAt,
        int $quantity,
        bool $preorder,
        bool $cancelled = false,
    ) use ($product): void {
        $orderGid = "gid://shopify/Order/{$suffix}";
        ShopifyOrder::query()->create([
            'gid' => $orderGid,
            'legacy_numeric_id' => $suffix,
            'name' => "#{$suffix}",
            'ordered_at_shop_tz' => $orderedAt,
            'cancelled_at' => $cancelled ? $orderedAt : null,
            'display_financial_status' => $cancelled ? 'VOIDED' : 'PAID',
        ]);
        ShopifyOrderLineItem::query()->create([
            'order_gid' => $orderGid,
            'line_gid' => "gid://shopify/LineItem/{$suffix}",
            'sku' => $product->sku,
            'product_id' => $product->id,
            'quantity' => $quantity,
            'sold_on' => substr($orderedAt, 0, 10),
            'payload_json' => [
                'customAttributes' => $preorder
                    ? [
                        ['key' => '(PO)', 'value' => 'Pre-order'],
                        ['key' => 'Pre-order', 'value' => 'Deposit $10.00'],
                    ]
                    : [],
            ],
        ]);
    };

    $createLine('8101', '2026-09-20 12:00:00', 2, false);
    $createLine('8102', '2026-09-23 12:00:00', 3, false);
    $createLine('8103', '2026-09-21 12:00:00', 4, true);
    $createLine('8104', '2026-09-23 12:00:00', 5, true);
    $createLine('8105', '2026-09-23 13:00:00', 6, true, true);

    $response = $this->getJson('/api/v1/store-preorders?status=open&search=SNAA-ORDER-STATS');

    $response
        ->assertOk()
        ->assertJsonPath('data.0.order_count', 1)
        ->assertJsonPath('data.0.unit_qty', 5)
        ->assertJsonPath('preorder_orders.order_count', 1)
        ->assertJsonPath('preorder_orders.unit_qty', 5);

    expect(ShopifyOrder::query()->whereHas('storePreorderLines')->orderBy('gid')->pluck('gid')->all())
        ->toBe([
            'gid://shopify/Order/8103',
            'gid://shopify/Order/8104',
            'gid://shopify/Order/8105',
        ]);
});
