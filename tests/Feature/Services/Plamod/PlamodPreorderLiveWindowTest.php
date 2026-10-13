<?php

declare(strict_types=1);

use App\Models\PlamodInstockItem;
use App\Models\PlamodPreorder;
use App\Models\PlamodPreorderOffer;
use App\Services\Plamod\PlamodPreorderEffectiveWindow;
use App\Services\Plamod\PlamodPreorderLiveWindow;
use App\Services\StorePreorders\Exceptions\StorePreorderOpenException;

it('keeps live preorders on the pick list even when the sku is also in stock', function (): void {
    PlamodPreorder::query()->create([
        'sku' => '32870880',
        'product_name' => 'Evangelion Test Type',
        'price_preorder' => '139.62',
        'image_download_status' => 'pending',
    ]);
    PlamodInstockItem::query()->create([
        'sku' => '32870880',
        'product_name' => 'Evangelion Test Type',
        'price_stock' => '139.62',
    ]);

    $query = PlamodPreorder::query()->active();
    app(PlamodPreorderLiveWindow::class)->constrainToLivePickList($query);

    expect($query->pluck('sku')->all())->toContain('32870880');
});

it('rolls offer closing onto a parent kit with a blank due date', function (): void {
    PlamodPreorder::query()->create([
        'sku' => '32870880',
        'product_name' => 'Evangelion Test Type',
        'price_preorder' => '139.62',
        'image_download_status' => 'pending',
    ]);
    PlamodPreorderOffer::query()->create([
        'sku' => '32870880',
        'offer_key' => '6178',
        'offer_id' => '6178',
        'quantity' => 0,
        'po_due_date' => '2026-09-18',
        'eta_date' => '2026-08-14',
        'price_preorder' => '139.62',
    ]);

    $window = app(PlamodPreorderEffectiveWindow::class)->bySkus(['32870880']);

    expect($window['32870880']['po_due_date'])->toBe('2026-09-18');
    expect($window['32870880']['eta_date'])->toBe('2026-08-14');
});

it('allows opening a live preorder that also appears on the in-stock snapshot', function (): void {
    $row = PlamodPreorder::query()->create([
        'sku' => '32870880',
        'product_name' => 'Evangelion Test Type',
        'price_preorder' => '139.62',
        'image_download_status' => 'pending',
    ]);
    PlamodInstockItem::query()->create([
        'sku' => '32870880',
        'product_name' => 'Evangelion Test Type',
        'price_stock' => '139.62',
    ]);

    app(PlamodPreorderLiveWindow::class)->assertCanOpen($row);

    expect(true)->toBeTrue();
});

it('still rejects stock-only listings with no preorder price', function (): void {
    $row = PlamodPreorder::query()->create([
        'sku' => 'STOCK-ONLY',
        'product_name' => 'Stock listing',
        'price_stock' => '10.00',
        'image_download_status' => 'pending',
    ]);

    expect(fn () => app(PlamodPreorderLiveWindow::class)->assertCanOpen($row))
        ->toThrow(StorePreorderOpenException::class);
});
