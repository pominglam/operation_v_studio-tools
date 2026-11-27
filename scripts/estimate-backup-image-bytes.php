<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$disk = Illuminate\Support\Facades\Storage::disk('local');
$paths = Illuminate\Support\Facades\DB::table('product_external_assets')
    ->where(function ($q): void {
        $q->where('kind', '=', 'image')
            ->orWhere('mime_type', 'like', 'image/%');
    })
    ->pluck('storage_path');

$total = 0;
$count = 0;
$missing = 0;

foreach ($paths as $p) {
    if (! is_string($p) || $p === '') {
        continue;
    }
    if (! $disk->exists($p)) {
        $missing++;

        continue;
    }
    $abs = $disk->path($p);
    if (is_string($abs) && is_file($abs)) {
        $total += (int) filesize($abs);
        $count++;
    }
}

echo json_encode([
    'files_on_disk' => $count,
    'missing_refs' => $missing,
    'total_bytes' => $total,
    'total_gib' => round($total / 1_073_741_824, 2),
], JSON_PRETTY_PRINT).PHP_EOL;
