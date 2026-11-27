<?php

declare(strict_types=1);

use App\Models\PlamodStockWatch;
use App\Models\Product;
use App\Services\Plamod\PlamodStockWatchCreateService;
use Illuminate\Support\Str;

it('sets product_name from erp when adding by pdp url', function (): void {
    Product::query()->create([
        'sku' => '5067155',
        'description' => 'RG 1/144 #40 RX-78-2 GUNDAM Ver.2.0',
        'vendor' => 'Plamod',
    ]);

    $url = 'https://plamod.com/retailer/products/5067155';
    $result = app(PlamodStockWatchCreateService::class)->createFromText($url);

    expect($result['created'])->toHaveCount(1);

    $this->assertDatabaseHas('plamod_stock_watches', [
        'plamod_sku' => '5067155',
        'product_name' => 'RG 1/144 #40 RX-78-2 GUNDAM Ver.2.0',
    ]);
});

it('does not re-enable a duplicate sku when watch is off', function (): void {
    $url = 'https://plamod.com/retailer/products/5057593';

    PlamodStockWatch::query()->create([
        'uuid' => (string) Str::uuid(),
        'plamod_sku' => '5057593',
        'pdp_url' => $url,
        'enabled' => false,
        'product_name' => 'Mega Size Zaku',
    ]);

    $result = app(PlamodStockWatchCreateService::class)->createFromText($url);

    expect($result['created'])->toBeEmpty()
        ->and($result['skipped_duplicates'])->toBeEmpty()
        ->and($result['skipped_watch_off'])->toBe(['5057593']);

    $row = PlamodStockWatch::query()->where('plamod_sku', '5057593')->firstOrFail();
    expect($row->enabled)->toBeFalse();
});

it('reports enabled duplicates separately from watch-off skips', function (): void {
    $offUrl = 'https://plamod.com/retailer/products/5057593';
    $onUrl = 'https://plamod.com/retailer/products/5060425';

    PlamodStockWatch::query()->create([
        'uuid' => (string) Str::uuid(),
        'plamod_sku' => '5057593',
        'pdp_url' => $offUrl,
        'enabled' => false,
    ]);
    PlamodStockWatch::query()->create([
        'uuid' => (string) Str::uuid(),
        'plamod_sku' => '5060425',
        'pdp_url' => $onUrl,
        'enabled' => true,
    ]);

    $blob = implode("\n", [$offUrl, $onUrl]);
    $result = app(PlamodStockWatchCreateService::class)->createFromText($blob);

    expect($result['skipped_watch_off'])->toBe(['5057593'])
        ->and($result['skipped_duplicates'])->toBe(['5060425']);
});
