<?php

declare(strict_types=1);

use App\Models\PlamodInstockItem;
use App\Services\Plamod\PlamodInstockCsvImportService;
use Illuminate\Support\Facades\Storage;

it('imports pdp orderable columns from in-stock csv', function (): void {
    Storage::disk('local')->put('plamod/test-pdp-orderable.csv', <<<'CSV'
SKU,Barcode,Product Name,Series,Release Date,Manufacturer,Category,Price Stock,Price Preorder,Price Backorder,Quantity Preorder,PO Due Date,ETA Date,Image URL,PDP Orderable,PDP Available Qty
5066716,,Xerneas,,,,Plastic Model Kits,10.18,,,,,,,0,18
5064247,,Blade parts,,,,Plastic Model Kits,24.27,,,,,,,1,27
CSV);

    app(PlamodInstockCsvImportService::class)->importFromStoragePath(
        'plamod/test-pdp-orderable.csv',
        syncLogId: 1,
        replaceMissing: false,
    );

    expect(PlamodInstockItem::query()->where('sku', '5066716')->value('pdp_orderable'))->toBeFalse();
    expect(PlamodInstockItem::query()->where('sku', '5064247')->value('pdp_orderable'))->toBeTrue();
    expect(PlamodInstockItem::query()->where('sku', '5066716')->value('pdp_available_qty'))->toBe(18);

    Storage::disk('local')->delete('plamod/test-pdp-orderable.csv');
    PlamodInstockItem::query()->whereIn('sku', ['5066716', '5064247'])->delete();
});
