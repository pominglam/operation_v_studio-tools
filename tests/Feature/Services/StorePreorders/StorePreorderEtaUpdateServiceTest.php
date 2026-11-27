<?php

declare(strict_types=1);

use App\Models\Product;
use App\Models\StorePreorder;
use App\Services\StorePreorders\Exceptions\StorePreorderUpdateException;
use App\Services\StorePreorders\StorePreorderEtaUpdateService;

it('updates eta on an open store preorder', function (): void {
    $product = Product::query()->create([
        'sku' => 'E2E-ETA-UPDATE-5074319',
        'description' => 'E2E ETA update regression',
        'vendor' => 'Plamod',
    ]);
    $offer = StorePreorder::query()->create([
        'product_id' => $product->id,
        'plamod_sku' => $product->sku,
        'status' => 'open',
        'deposit_percent' => '20.00',
        'cap_qty' => 10,
        'selling_price_cad' => '45.99',
        'eta_date' => '2026-11-19',
        'opened_at' => '2026-11-05 12:00:00',
    ]);

    $updated = app(StorePreorderEtaUpdateService::class)->update($offer->uuid, '2026-12-03');

    expect($updated->eta_date?->toDateString())->toBe('2026-12-03')
        ->and($offer->fresh()?->eta_date?->toDateString())->toBe('2026-12-03');
});

it('rejects eta updates on closed store preorders', function (): void {
    $product = Product::query()->create([
        'sku' => 'E2E-ETA-CLOSED',
        'description' => 'E2E ETA closed regression',
        'vendor' => 'Plamod',
    ]);
    $offer = StorePreorder::query()->create([
        'product_id' => $product->id,
        'plamod_sku' => $product->sku,
        'status' => 'closed',
        'deposit_percent' => '20.00',
        'eta_date' => '2026-11-19',
        'opened_at' => '2026-11-05 12:00:00',
        'closed_at' => '2026-11-10 12:00:00',
    ]);

    expect(fn () => app(StorePreorderEtaUpdateService::class)->update($offer->uuid, '2026-12-03'))
        ->toThrow(StorePreorderUpdateException::class);

    expect($offer->fresh()?->eta_date?->toDateString())->toBe('2026-11-19');
});
