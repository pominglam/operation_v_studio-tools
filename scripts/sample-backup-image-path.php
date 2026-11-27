<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$disk = Illuminate\Support\Facades\Storage::disk('local');
$p = Illuminate\Support\Facades\DB::table('product_external_assets')
    ->where('kind', 'image')
    ->value('storage_path');

echo (string) $p.PHP_EOL;
if (is_string($p) && $p !== '') {
    $abs = $disk->path($p);
    echo $abs.PHP_EOL;
    echo is_file($abs) ? "exists\n" : "missing\n";
}
