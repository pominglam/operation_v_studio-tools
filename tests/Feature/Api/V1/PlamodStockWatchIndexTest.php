<?php

declare(strict_types=1);

use App\Models\PlamodStockWatch;
use App\Models\Product;
use Illuminate\Support\Str;

it('lists stock watch product_name from erp catalog for plamod_sku', function (): void {
    Product::query()->create([
        'sku' => '5067155',
        'description' => 'RG 1/144 #40 RX-78-2 GUNDAM Ver.2.0',
        'vendor' => 'Plamod',
    ]);

    PlamodStockWatch::query()->create([
        'uuid' => (string) Str::uuid(),
        'plamod_sku' => '5067155',
        'pdp_url' => 'https://plamod.com/retailer/products/5067155',
        'product_name' => 'RE 1/100 Gundam GP04 Gerbera',
        'enabled' => false,
    ]);

    $response = $this->getJson('/api/v1/plamod/stock-watches');

    $response->assertOk();
    $response->assertJsonFragment([
        'plamod_sku' => '5067155',
        'product_name' => 'RG 1/144 #40 RX-78-2 GUNDAM Ver.2.0',
    ]);

    $this->assertDatabaseHas('plamod_stock_watches', [
        'plamod_sku' => '5067155',
        'product_name' => 'RG 1/144 #40 RX-78-2 GUNDAM Ver.2.0',
    ]);
});
