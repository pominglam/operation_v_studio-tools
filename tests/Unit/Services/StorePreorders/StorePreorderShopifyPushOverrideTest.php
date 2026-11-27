<?php

declare(strict_types=1);

use App\Models\Product;
use App\Services\StorePreorders\StorePreorderShopifyPushOverride;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function (): void {
    Schema::create('store_preorders', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('product_id');
        $table->string('plamod_sku');
        $table->string('status');
        $table->string('close_mode')->default('window');
        $table->decimal('deposit_percent', 5, 2);
        $table->unsignedInteger('cap_qty')->nullable();
        $table->unsignedInteger('already_ordered_qty')->default(0);
        $table->decimal('selling_price_cad', 12, 2)->nullable();
        $table->date('window_ends_on')->nullable();
        $table->date('eta_date')->nullable();
        $table->timestamp('opened_at');
        $table->timestamp('closed_at')->nullable();
        $table->timestamps();
    });
});

afterEach(function (): void {
    Schema::dropIfExists('store_preorders');
});

it('uses the open cycle for Shopify when closed history exists', function (): void {
    DB::table('store_preorders')->insert([
        [
            'id' => 1,
            'product_id' => 1646,
            'plamod_sku' => 'OVS-HISTORY',
            'status' => 'closed',
            'close_mode' => 'window',
            'deposit_percent' => 20,
            'cap_qty' => 10,
            'already_ordered_qty' => 1,
            'selling_price_cad' => 99.99,
            'window_ends_on' => '2026-09-20',
            'eta_date' => '2026-11-01',
            'opened_at' => '2026-09-14 18:04:32',
            'closed_at' => '2026-09-20 23:59:59',
        ],
        [
            'id' => 2,
            'product_id' => 1646,
            'plamod_sku' => 'OVS-HISTORY',
            'status' => 'open',
            'close_mode' => 'window',
            'deposit_percent' => 20,
            'cap_qty' => 10,
            'already_ordered_qty' => 0,
            'selling_price_cad' => 99.99,
            'window_ends_on' => '2026-10-05',
            'eta_date' => '2026-11-20',
            'opened_at' => '2026-09-23 00:35:01',
            'closed_at' => null,
        ],
    ]);

    $product = new Product;
    $product->id = 1646;

    $override = StorePreorderShopifyPushOverride::forAnyProduct($product);
    $metafields = collect($override?->metafields() ?? [])->pluck('value', 'key');

    expect($metafields->get('status'))->toBe('open')
        ->and($metafields->get('closes_on'))->toBe('2026-10-05')
        ->and($metafields->get('eta_on'))->toBe('2026-11-20');
});

it('sets Shopify available qty to remaining cap after sold units', function (): void {
    $offerId = DB::table('store_preorders')->insertGetId([
        'product_id' => 1701,
        'plamod_sku' => 'OVS-snaa-knights-of-the-round-michaels-wings-geraint',
        'status' => 'open',
        'close_mode' => 'window',
        'deposit_percent' => 20,
        'cap_qty' => 7,
        'already_ordered_qty' => 0,
        'selling_price_cad' => 39.99,
        'window_ends_on' => '2026-11-30',
        'eta_date' => '2027-02-28',
        'opened_at' => '2026-11-12 12:00:00',
        'closed_at' => null,
    ]);

    $offer = \App\Models\StorePreorder::query()->findOrFail($offerId);
    $offer->setAttribute('unit_qty', 4);

    $override = new StorePreorderShopifyPushOverride($offer);
    $variant = [];
    $override->applyInventory($variant, 'gid://shopify/Location/1');

    expect($override->quantity())->toBe(3)
        ->and($variant['inventoryQuantities'][0]['quantity'] ?? null)->toBe(3)
        ->and($variant['inventoryPolicy'] ?? null)->toBe('DENY');
});
