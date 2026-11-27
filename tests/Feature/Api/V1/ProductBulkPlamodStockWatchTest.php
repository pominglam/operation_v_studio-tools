<?php

declare(strict_types=1);

use App\Models\PlamodStockWatch;
use App\Models\Product;
use Illuminate\Support\Str;

it('adds plamod vendor products to stock watch from bulk product ids', function (): void {
    $plamod = Product::query()->create([
        'sku' => '5062944',
        'description' => 'HG Test Kit',
        'vendor' => 'Plamod',
    ]);
    $other = Product::query()->create([
        'sku' => 'STEDI-1',
        'description' => 'Stedi tool',
        'vendor' => 'Stedi',
    ]);

    $this->postJson('/api/v1/products/bulk/plamod-stock-watch', [
        'ids' => [$plamod->uuid, $other->uuid],
    ])->assertOk()->assertJson([
        'created' => 1,
        'skipped_not_plamod' => 1,
        'skipped_missing_sku' => 0,
    ]);

    $this->assertDatabaseHas('plamod_stock_watches', [
        'plamod_sku' => '5062944',
        'enabled' => true,
        'product_name' => 'HG Test Kit',
    ]);
});

it('does not re-enable stock watch rows that are off', function (): void {
    $plamod = Product::query()->create([
        'sku' => '5057593',
        'description' => 'Mega Size Zaku',
        'vendor' => 'Plamod',
    ]);

    PlamodStockWatch::query()->create([
        'uuid' => (string) Str::uuid(),
        'plamod_sku' => '5057593',
        'pdp_url' => 'https://plamod.com/retailer/products/5057593',
        'enabled' => false,
    ]);

    $this->postJson('/api/v1/products/bulk/plamod-stock-watch', [
        'ids' => [$plamod->uuid],
    ])->assertOk()->assertJson([
        'created' => 0,
        'skipped_watch_off' => ['5057593'],
    ]);

    expect(PlamodStockWatch::query()->where('plamod_sku', '5057593')->value('enabled'))->toBeFalse();
});
