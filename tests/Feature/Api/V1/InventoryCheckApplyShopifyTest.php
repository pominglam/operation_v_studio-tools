<?php

declare(strict_types=1);

use App\Contracts\Inventory\InventorySkuShopifySyncContract;
use App\Models\Product;

it('applies inventory check without shopify when pull and push are disabled', function (): void {
    $product = Product::query()->create([
        'sku' => 'IC-APPLY-NO-SYNC',
        'barcode' => '4444444444444',
        'description' => 'No Sync Product',
        'vendor' => 'Plamod',
        'available_qty' => 2,
        'latest_landed_unit_cost' => '4.50',
    ]);

    $create = $this->postJson('/api/v1/inventory-check/employee/sessions', [
        'name' => 'No Shopify Sync',
    ])->assertStatus(201);
    $sessionId = (string) ($create->json('data.session.id') ?? '');

    $this->postJson("/api/v1/inventory-check/employee/sessions/{$sessionId}/scan", [
        'barcode' => '4444444444444',
    ])->assertOk();

    $this->mock(InventorySkuShopifySyncContract::class, function ($mock): void {
        $mock->shouldNotReceive('pullSkus');
        $mock->shouldNotReceive('pushSkus');
    });

    $this->postJson("/api/v1/inventory-check/{$sessionId}/apply", [
        'pull_shopify' => false,
        'push_shopify' => false,
    ])->assertOk()
        ->assertJsonPath('data.shopify.pull', null)
        ->assertJsonPath('data.shopify.push', null);

    expect((int) Product::query()->whereKey($product->id)->value('available_qty'))->toBe(1);
});

it('pulls and pushes shopify when apply flags are enabled', function (): void {
    Product::query()->create([
        'sku' => 'IC-APPLY-SYNC',
        'barcode' => '5555555555555',
        'description' => 'Sync Product',
        'vendor' => 'Plamod',
        'available_qty' => 4,
        'latest_landed_unit_cost' => '4.50',
    ]);

    $create = $this->postJson('/api/v1/inventory-check/employee/sessions', [
        'name' => 'Shopify Sync Apply',
    ])->assertStatus(201);
    $sessionId = (string) ($create->json('data.session.id') ?? '');

    $scan = $this->postJson("/api/v1/inventory-check/employee/sessions/{$sessionId}/scan", [
        'barcode' => '5555555555555',
    ])->assertOk();
    $lineId = (int) (collect($scan->json('data.items') ?? [])->firstWhere('sku', 'IC-APPLY-SYNC')['id'] ?? 0);
    expect($lineId)->toBeGreaterThan(0);
    $this->patchJson("/api/v1/inventory-check/employee/sessions/{$sessionId}/lines/{$lineId}", [
        'quantity' => 7,
    ])->assertOk();

    $this->mock(InventorySkuShopifySyncContract::class, function ($mock): void {
        $mock->shouldReceive('pullSkus')
            ->once()
            ->with(['IC-APPLY-SYNC'], null)
            ->andReturn([
                'skus' => ['IC-APPLY-SYNC'],
                'refreshed' => 1,
                'pull' => ['matched' => 1, 'updated' => 1, 'skipped' => 0],
            ]);
        $mock->shouldReceive('pushSkus')
            ->once()
            ->with(['IC-APPLY-SYNC'], null)
            ->andReturn(['pushed' => 1, 'failed' => 0, 'missing_mirror' => 0, 'errors' => []]);
    });

    $this->postJson("/api/v1/inventory-check/{$sessionId}/apply", [
        'pull_shopify' => true,
        'push_shopify' => true,
    ])->assertOk()
        ->assertJsonPath('data.shopify.push.pushed', 1)
        ->assertJsonPath('data.affected_skus.0', 'IC-APPLY-SYNC');
});
