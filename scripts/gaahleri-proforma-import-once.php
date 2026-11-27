<?php

declare(strict_types=1);

/**
 * Dev helper: import Gaahleri sample proforma (dry-run unless --apply).
 *
 * Usage:
 *   php scripts/gaahleri-proforma-import-once.php storage/app/gaahleri-proforma-sample.pdf
 *   php scripts/gaahleri-proforma-import-once.php storage/app/gaahleri-proforma-sample.pdf --apply
 */

use App\Services\PurchaseOrders\PurchaseOrderImportService;
use Illuminate\Http\UploadedFile;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$path = $argv[1] ?? storage_path('app/gaahleri-proforma-sample.pdf');
$apply = in_array('--apply', $argv, true);

if (! is_readable($path)) {
    fwrite(STDERR, "File not readable: {$path}\n");
    exit(1);
}

$file = new UploadedFile($path, basename($path), null, null, true);
$service = app(PurchaseOrderImportService::class);

if (! $apply) {
    $preview = app(\App\Services\PurchaseOrders\GaahleriProformaImportService::class)->parseFile($path);
    echo json_encode($preview, JSON_PRETTY_PRINT).PHP_EOL;
    echo "Dry run — pass --apply to create PO.\n";
    exit(0);
}

$result = $service->import($file, ['vendor' => 'Gaahleri']);
echo json_encode($result, JSON_PRETTY_PRINT).PHP_EOL;
