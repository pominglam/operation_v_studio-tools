<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;

it('imports gaahleri proforma pdf uploaded with extensionless temp path', function (): void {
    $sample = base_path('storage/app/gaahleri-proforma-sample.pdf');
    if (! is_readable($sample)) {
        $this->markTestSkipped('Gaahleri sample PDF missing at storage/app/gaahleri-proforma-sample.pdf');
    }

    $tmp = sys_get_temp_dir().'/php'.uniqid('', true);
    copy($sample, $tmp);

    $file = new UploadedFile(
        $tmp,
        'PROFORMA INVOICE-2026092620.pdf',
        'application/pdf',
        null,
        true,
    );

    $res = $this->postJson('/api/v1/purchase-orders/import', [
        'vendor' => 'Gaahleri',
        'file' => $file,
        'product_total' => '344.83',
        'shipping_total' => '14.50',
        'surcharge_total' => '15.81',
    ])->assertOk();

    expect((int) ($res->json('items') ?? 0))->toBe(4);

    @unlink($tmp);
});
