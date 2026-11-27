<?php

declare(strict_types=1);

use App\Contracts\Shopify\ShopifyAdminGraphQlClientInterface;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\StorePreorder;
use App\Services\PurchaseOrders\PurchaseOrderWorkflowMarkPublishedOnShopifyService;
use App\Support\StorePreorders\StorePreorderStatus;
use Illuminate\Support\Str;
use Tests\Fakes\FakeShopifyAdminGraphQlClient;

it('marks published on shopify for all PO products', function (): void {
    $po = PurchaseOrder::query()->create([
        'uuid' => '00000000-0000-0000-0000-000000121001',
        'vendor' => 'Plamod',
        'vendor_currency_code' => 'CAD',
    ]);

    $kit = Product::query()->create([
        'uuid' => '00000000-0000-0000-0000-000000121011',
        'sku' => 'PUB-KIT',
        'description' => 'Kit',
        'main_type' => 'model kit',
        'vendor' => 'Plamod',
        'published_on_shopify' => false,
    ]);
    $tool = Product::query()->create([
        'uuid' => '00000000-0000-0000-0000-000000121012',
        'sku' => 'PUB-TOOL',
        'description' => 'Nipper',
        'main_type' => 'tools',
        'vendor' => 'Plamod',
        'published_on_shopify' => false,
    ]);

    foreach ([$kit, $tool] as $product) {
        PurchaseOrderItem::query()->create([
            'purchase_order_id' => $po->id,
            'product_id' => $product->id,
            'sku' => $product->sku,
            'vendor' => 'Plamod',
            'qty_ordered' => 1,
        ]);
    }

    // Service-level (HTTP verify path hits a SQLite json_each binding bug in demand resolver).
    $summary = app(PurchaseOrderWorkflowMarkPublishedOnShopifyService::class)
        ->markForPo((string) $po->uuid);

    expect($summary['updated'])->toBe(2)
        ->and($summary['store_preorders_untagged'])->toBe(0)
        ->and($kit->refresh()->published_on_shopify)->toBeTrue()
        ->and($tool->refresh()->published_on_shopify)->toBeTrue();
});

it('untags closed received store preorders when marking published', function (): void {
    $po = PurchaseOrder::query()->create([
        'uuid' => '00000000-0000-0000-0000-000000121041',
        'vendor' => 'Shawn',
        'vendor_currency_code' => 'CAD',
        'received_date' => now()->subDay()->toDateString(),
    ]);

    $kit = Product::query()->create([
        'uuid' => '00000000-0000-0000-0000-000000121051',
        'sku' => 'snaa-grad-mark-pub',
        'description' => 'SNAA Grad Mark Pub',
        'main_type' => 'model kit',
        'vendor' => 'Shawn',
        'published_on_shopify' => false,
    ]);

    PurchaseOrderItem::query()->create([
        'purchase_order_id' => $po->id,
        'product_id' => $kit->id,
        'sku' => $kit->sku,
        'vendor' => 'Shawn',
        'qty_ordered' => 2,
        'qty_received' => 2,
    ]);

    StorePreorder::query()->create([
        'uuid' => (string) Str::uuid(),
        'product_id' => $kit->id,
        'plamod_sku' => $kit->sku,
        'status' => StorePreorderStatus::CLOSED,
        'deposit_percent' => 20,
        'opened_at' => now()->subDays(40),
        'closed_at' => now()->subDays(20),
    ]);

    config(['shopify.oauth_scopes' => 'read_products,write_products']);
    $productGid = 'gid://shopify/Product/121051';
    $fake = new class($productGid, (string) $kit->sku) implements ShopifyAdminGraphQlClientInterface
    {
        public int $untagCalls = 0;

        public function __construct(
            private string $productGid,
            private string $sku,
        ) {}

        public function query(string $query, array $variables = []): array
        {
            if (str_contains($query, 'tagsRemove')) {
                $this->untagCalls++;

                return FakeShopifyAdminGraphQlClient::wrapTagsRemove($this->productGid);
            }

            return [
                'data' => [
                    'products' => [
                        'nodes' => [[
                            'id' => $this->productGid,
                            'variants' => [
                                'nodes' => [['sku' => $this->sku]],
                            ],
                        ]],
                        'pageInfo' => ['hasNextPage' => false, 'endCursor' => null],
                    ],
                ],
            ];
        }
    };
    app()->instance(ShopifyAdminGraphQlClientInterface::class, $fake);

    $summary = app(PurchaseOrderWorkflowMarkPublishedOnShopifyService::class)
        ->markForPo((string) $po->uuid);

    expect($summary['updated'])->toBe(1)
        ->and($summary['store_preorders_untagged'])->toBe(1)
        ->and($fake->untagCalls)->toBe(1)
        ->and($kit->refresh()->published_on_shopify)->toBeTrue();
});

it('marks latest arrival for non-tools only', function (): void {
    $po = PurchaseOrder::query()->create([
        'uuid' => '00000000-0000-0000-0000-000000121021',
        'vendor' => 'Plamod',
        'vendor_currency_code' => 'CAD',
    ]);

    $kit = Product::query()->create([
        'uuid' => '00000000-0000-0000-0000-000000121031',
        'sku' => 'LA-KIT',
        'description' => 'Kit',
        'main_type' => 'model kit',
        'vendor' => 'Plamod',
        'latest_arrival' => false,
    ]);
    $tool = Product::query()->create([
        'uuid' => '00000000-0000-0000-0000-000000121032',
        'sku' => 'LA-TOOL',
        'description' => 'Nipper',
        'main_type' => 'tools',
        'vendor' => 'Plamod',
        'latest_arrival' => false,
    ]);

    foreach ([$kit, $tool] as $product) {
        PurchaseOrderItem::query()->create([
            'purchase_order_id' => $po->id,
            'product_id' => $product->id,
            'sku' => $product->sku,
            'vendor' => 'Plamod',
            'qty_ordered' => 1,
        ]);
    }

    $summary = app(\App\Services\PurchaseOrders\PurchaseOrderWorkflowMarkLatestArrivalService::class)
        ->markForPo((string) $po->uuid);

    expect($summary['updated'])->toBe(1)
        ->and($summary['skipped_tools'])->toBe(1)
        ->and($kit->refresh()->latest_arrival)->toBeTrue()
        ->and($tool->refresh()->latest_arrival)->toBeFalse();
});
