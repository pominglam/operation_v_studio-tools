<?php

declare(strict_types=1);

/**
 * Preview Gaahleri proforma parse (same path as PO import).
 *
 * Usage:
 *   php scripts/gaahleri-proforma-prototype.php storage/app/gaahleri-proforma-sample.pdf
 */

use App\Services\PurchaseOrders\GaahleriProformaImportService;
use App\Support\PurchaseOrders\GaahleriProformaProductMatcher;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$path = $argv[1] ?? storage_path('app/gaahleri-proforma-sample.txt');
if (! is_string($path) || ! is_readable($path)) {
    fwrite(STDERR, "Readable file path required.\n");
    exit(1);
}

$importer = app(GaahleriProformaImportService::class);
$matcher = app(GaahleriProformaProductMatcher::class);

try {
    $parsed = $importer->parseFile($path);
} catch (Throwable $e) {
    fwrite(STDERR, 'Parse failed: '.$e->getMessage()."\n");
    exit(1);
}

$linePreview = [];
foreach ($parsed['rows'] as $line) {
    $vendorSku = $line['product_name'] ?? '';
    $linePreview[] = [
        'erp_sku' => $line['sku'],
        'description' => $line['product_name'],
        'qty_ordered' => $line['qty_ordered'],
        'unit_cost_cad' => $line['unit_cost'],
        'line_total_cad' => $line['vendor_line_total'] ?? null,
    ];
}

echo json_encode([
    'source_file' => $path,
    'po_header' => array_merge(['vendor' => 'Gaahleri'], $parsed['auto_meta']),
    'preamble' => $parsed['preambleMeta'],
    'lines' => $linePreview,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE).PHP_EOL;
