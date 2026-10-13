<?php

declare(strict_types=1);

use App\Models\PlamodPreorderOffer;
use App\Services\Plamod\PlamodPreorderOfferSidecarImportService;
use App\Services\Plamod\PlamodPreorderOfferUpsertService;
use Illuminate\Support\Facades\Storage;

it('removes stale offers missing from the authoritative sidecar snapshot', function (): void {
    Storage::fake('local');

    PlamodPreorderOffer::query()->create([
        'sku' => 'STALE-CARTON-QTY',
        'offer_key' => 'stale',
        'quantity' => 80,
        'last_seen_at' => now()->subDay(),
    ]);
    PlamodPreorderOffer::query()->create([
        'sku' => 'CURRENT-OFFER',
        'offer_key' => 'old',
        'quantity' => 36,
        'last_seen_at' => now()->subDay(),
    ]);

    Storage::disk('local')->put('plamod/offers.json', json_encode([
        'CURRENT-OFFER' => [[
            'offer_id' => '1234',
            'quantity' => '2',
            'eta_date' => '2026-12-15',
            'po_due_date' => '2026-10-01',
            'price_preorder' => '5.25',
        ]],
    ], JSON_THROW_ON_ERROR));

    $result = app(PlamodPreorderOfferSidecarImportService::class)
        ->importFromStoragePath('plamod/offers.json');

    expect($result)->toBe(['skus' => 1])
        ->and(PlamodPreorderOffer::query()->where('sku', 'STALE-CARTON-QTY')->exists())->toBeFalse()
        ->and(PlamodPreorderOffer::query()->where('sku', 'CURRENT-OFFER')->value('quantity'))->toBe(2);
});

it('imports numeric sku keys that PHP casts to integers', function (): void {
    Storage::fake('local');

    Storage::disk('local')->put('plamod/offers.json', json_encode([
        '5062944' => [[
            'offer_id' => '99',
            'quantity' => '1',
            'eta_date' => '2026-12-01',
            'po_due_date' => '2026-10-15',
            'price_preorder' => '12.00',
        ]],
    ], JSON_THROW_ON_ERROR));

    $result = app(PlamodPreorderOfferSidecarImportService::class)
        ->importFromStoragePath('plamod/offers.json');

    expect($result)->toBe(['skus' => 1])
        ->and(PlamodPreorderOffer::query()->where('sku', '5062944')->value('quantity'))->toBe(1);
});

it('upserts when replaceForSku is given a numeric sku integer', function (): void {
    app(PlamodPreorderOfferUpsertService::class)->replaceForSku(5062944, [[
        'offer_id' => '99',
        'quantity' => '1',
        'eta_date' => '2026-12-01',
        'po_due_date' => '2026-10-15',
        'price_preorder' => '12.00',
    ]]);

    expect(PlamodPreorderOffer::query()->where('sku', '5062944')->value('quantity'))->toBe(1);
});
