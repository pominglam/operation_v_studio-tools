<?php

declare(strict_types=1);

use App\Support\PurchaseOrders\GaahleriProformaTextReader;

it('extracts text from gaahleri pdf when upload temp path has no extension', function () {
    $sample = base_path('storage/app/gaahleri-proforma-sample.pdf');
    if (! is_readable($sample)) {
        $this->markTestSkipped('Gaahleri sample PDF missing at storage/app/gaahleri-proforma-sample.pdf');
    }

    $tmp = sys_get_temp_dir().'/gaahleri-proforma-noext-'.uniqid('', true);
    copy($sample, $tmp);

    try {
        $text = app(GaahleriProformaTextReader::class)->read($tmp);
        expect($text)->toContain('40867');
    } finally {
        @unlink($tmp);
    }
});
