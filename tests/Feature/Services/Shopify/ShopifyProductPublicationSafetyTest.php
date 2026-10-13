<?php

declare(strict_types=1);

use App\DTOs\Shopify\ShopifyProductPushOptionsDTO;
use App\Models\Product;
use App\Models\ProductExternalContent;
use App\Models\ProductSellingPrice;
use App\Models\StorePreorder;
use App\Services\Shopify\Admin\Write\ShopifyProductSetPayloadValidator;
use App\Services\Shopify\Admin\Write\ShopifyProductUpsertFromErpService;
use App\Support\Shopify\ShopifyProductPublicationContract;
use Illuminate\Support\Str;

/**
 * @param  array<string, mixed>  $fixture
 * @return array<string, mixed>
 */
function buildRepresentativePublicProductSet(array $fixture): array
{
    $product = Product::query()->create([
        'uuid' => (string) Str::uuid(),
        'sku' => (string) $fixture['sku'],
        'barcode' => (string) $fixture['barcode'],
        'description' => (string) $fixture['title'],
        'preferred_description_source' => 'other',
        'main_type' => (string) $fixture['main_type'],
        'department' => (string) $fixture['department'],
        'type' => (string) $fixture['type'],
        'manufacturer' => (string) $fixture['manufacturer'],
        'product_line' => (string) ($fixture['product_line'] ?? ''),
        'vendor' => 'SUPPLIER-SECRET-PLAMOD',
        'brand' => 'LEGACY-BRAND-SECRET',
        'published_on_shopify' => true,
        'available_qty' => 40,
        'hold_qty' => 7,
        'maintain_qty' => 19,
        'extended' => '8765.43',
        'latest_unit_cost' => '1234.56',
        'latest_landed_unit_cost' => '2345.67',
    ]);
    ProductSellingPrice::query()->create([
        'product_id' => $product->id,
        'product_uuid' => $product->uuid,
        'selling_price' => '149.99',
        'currency' => 'CAD',
    ]);
    ProductExternalContent::query()->create([
        'product_id' => $product->id,
        'source' => 'other',
        'source_url' => 'https://www.hlj.com/private-source-record',
        'description_html' => '<p>Legitimate product details. Order from Fuwa Fuwa Land!</p><script>secret()</script>',
        'attributes_json' => ['supplier_account' => 'PRIVATE-ACCOUNT'],
    ]);

    if (($fixture['preorder'] ?? false) === true) {
        StorePreorder::query()->create([
            'uuid' => (string) Str::uuid(),
            'product_id' => $product->id,
            'plamod_sku' => (string) $fixture['sku'],
            'status' => 'open',
            'close_mode' => 'window',
            'deposit_percent' => '20.00',
            'cap_qty' => 10,
            'selling_price_cad' => '149.99',
            'po_cost_cad' => '88.88',
            'window_ends_on' => now()->addWeek()->toDateString(),
            'opened_at' => now(),
        ]);
    }

    $product->setAttribute('customer_email', 'customer-private@example.com');
    $product->setAttribute('purchase_order_identifier', 'PO-PRIVATE-123');
    $product->setAttribute('internal_notes', 'INTERNAL-NOTES-SECRET');
    $product->setAttribute('wholesale_price', 'WHOLESALE-SECRET');
    $product->setAttribute('margin', 'MARGIN-SECRET');
    $product->setAttribute('supplier_account', 'SUPPLIER-ACCOUNT-SECRET');
    $product->setAttribute('order_number', 'ORDER-NUMBER-SECRET');
    $product->setAttribute('client_secret', 'CLIENT-SECRET-VALUE');
    $product->load(['sellingPrice', 'externalContents', 'hljExternalContent', 'plamodExternalContent']);

    $method = new ReflectionMethod(ShopifyProductUpsertFromErpService::class, 'buildProductSet');

    /** @var array<string, mixed> $productSet */
    $productSet = $method->invoke(
        app(ShopifyProductUpsertFromErpService::class),
        $product,
        Str::slug((string) $fixture['title']),
        null,
        'gid://shopify/Location/1',
        ShopifyProductPushOptionsDTO::allEnabled(),
        false,
        null,
    );

    return $productSet;
}

it('publishes only approved fields for representative catalog products', function (array $fixture): void {
    $productSet = buildRepresentativePublicProductSet($fixture);
    ShopifyProductSetPayloadValidator::assertValid($productSet);

    $encoded = json_encode($productSet, JSON_THROW_ON_ERROR);
    $manufacturer = collect($productSet['metafields'] ?? [])->first(
        static fn (mixed $field): bool => is_array($field)
            && ($field['namespace'] ?? null) === 'ovs_taxonomy'
            && ($field['key'] ?? null) === 'manufacturer',
    );

    expect($productSet['title'])->toContain((string) $fixture['title'])
        ->and($productSet['variants'][0]['sku'] ?? null)->toBe($fixture['sku'])
        ->and($productSet['variants'][0]['inventoryQuantities'][0]['quantity'] ?? null)
        ->toBe(($fixture['preorder'] ?? false) === true ? 10 : 33)
        ->and($manufacturer['value'] ?? null)->toBe($fixture['expected_manufacturer'])
        ->and($encoded)->toContain('Legitimate product details.')
        ->and($encoded)->not->toContain('SUPPLIER-SECRET-PLAMOD')
        ->and($encoded)->not->toContain('LEGACY-BRAND-SECRET')
        ->and($encoded)->not->toContain('1234.56')
        ->and($encoded)->not->toContain('2345.67')
        ->and($encoded)->not->toContain('8765.43')
        ->and($encoded)->not->toContain('88.88')
        ->and($encoded)->not->toContain('customer-private@example.com')
        ->and($encoded)->not->toContain('PO-PRIVATE-123')
        ->and($encoded)->not->toContain('INTERNAL-NOTES-SECRET')
        ->and($encoded)->not->toContain('WHOLESALE-SECRET')
        ->and($encoded)->not->toContain('MARGIN-SECRET')
        ->and($encoded)->not->toContain('SUPPLIER-ACCOUNT-SECRET')
        ->and($encoded)->not->toContain('ORDER-NUMBER-SECRET')
        ->and($encoded)->not->toContain('CLIENT-SECRET-VALUE')
        ->and($encoded)->not->toContain('PRIVATE-ACCOUNT')
        ->and($encoded)->not->toContain('hlj.com')
        ->and($encoded)->not->toContain('Fuwa Fuwa Land')
        ->and(array_values(array_intersect(
            array_keys($productSet),
            ShopifyProductPublicationContract::NEVER_PUBLISH_SOURCE_FIELDS,
        )))->toBe([]);

    if (($fixture['preorder'] ?? false) === true) {
        expect($productSet['variants'][0]['price'] ?? null)->toBe('30.00')
            ->and($productSet['tags'] ?? [])->toContain('sp:store-preorder');
    }
})->with([
    'Bandai Spirits model kit' => [[
        'sku' => '5060358',
        'barcode' => '4573102603586',
        'title' => 'HG 1/144 Representative Gundam',
        'main_type' => 'model kit',
        'department' => 'model kits',
        'type' => 'HG',
        'manufacturer' => 'BANDAI HOBBY',
        'product_line' => 'Gunpla',
        'expected_manufacturer' => 'Bandai Spirits',
    ]],
    'Good Smile product' => [[
        'sku' => 'GSC-REPRESENTATIVE',
        'barcode' => '4580000000001',
        'title' => 'MODEROID Representative Mecha',
        'main_type' => 'model kit',
        'department' => 'model kits',
        'type' => 'MODEROID',
        'manufacturer' => 'GOOD SMILE COMPANY',
        'product_line' => 'MODEROID',
        'expected_manufacturer' => 'Good Smile Company',
    ]],
    'Kotobukiya product' => [[
        'sku' => 'KOTO-REPRESENTATIVE',
        'barcode' => '4934054000001',
        'title' => 'Kotobukiya Representative Kit',
        'main_type' => 'model kit',
        'department' => 'model kits',
        'type' => 'Megami Device',
        'manufacturer' => 'KOTOBUKIYA',
        'product_line' => 'Megami Device',
        'expected_manufacturer' => 'Kotobukiya',
    ]],
    'SNAA product' => [[
        'sku' => 'SNAA-REPRESENTATIVE',
        'barcode' => '6970000000001',
        'title' => 'SNAA Representative Kit',
        'main_type' => 'model kit',
        'department' => 'model kits',
        'type' => 'SNAA',
        'manufacturer' => 'SNAA',
        'product_line' => 'SNAA',
        'expected_manufacturer' => 'SNAA',
    ]],
    'tool and supply product' => [[
        'sku' => 'STEDI-REPRESENTATIVE',
        'barcode' => '6280000000001',
        'title' => 'Stedi Representative Sanding Tool',
        'main_type' => 'supplies',
        'department' => 'sanding',
        'type' => 'SANDING',
        'manufacturer' => 'STEDI',
        'product_line' => '',
        'expected_manufacturer' => 'Stedi',
    ]],
    'store preorder' => [[
        'sku' => 'GSC-PREORDER-REPRESENTATIVE',
        'barcode' => '4580000000002',
        'title' => 'MODEROID Representative Preorder',
        'main_type' => 'model kit',
        'department' => 'model kits',
        'type' => 'MODEROID',
        'manufacturer' => 'GOOD SMILE COMPANY',
        'product_line' => 'MODEROID',
        'expected_manufacturer' => 'Good Smile Company',
        'preorder' => true,
    ]],
]);
