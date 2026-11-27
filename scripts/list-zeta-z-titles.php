<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$rows = Illuminate\Support\Facades\DB::table('products')
    ->whereNotNull('description')
    ->where('description', '!=', '')
    ->select('sku', 'description', 'grade', 'series')
    ->orderBy('description')
    ->get();

$normalize = static function (string $t): string {
    $n = mb_strtolower($t);
    $n = (string) preg_replace('/[^a-z0-9\s]/u', ' ', $n);

    return trim((string) preg_replace('/\s+/u', ' ', $n));
};

$zeta = [];
$zStandalone = [];
$zGundamPhrase = [];
$letterZInside = []; // titles where compact has 'z' but not necessarily standalone Z MS

foreach ($rows as $r) {
    $t = (string) $r->description;
    $n = $normalize($t);
    $line = $r->sku.' | g='.$r->grade.' | s='.$r->series.' | '.$t;

    if (preg_match('/\bzeta\b/u', $n) === 1) {
        $zeta[] = $line;
    }
    if (preg_match('/(?:^|\s)z(?:\s|$)/u', $n) === 1) {
        $zStandalone[] = $line;
    }
    if (preg_match('/\bz gundam\b/u', $n) === 1 || preg_match('/\blightning z\b/u', $n) === 1) {
        $zGundamPhrase[] = $line;
    }
}

echo 'ZETA_WORD='.count($zeta).PHP_EOL;
foreach ($zeta as $line) {
    echo '  '.$line.PHP_EOL;
}
echo PHP_EOL.'STANDALONE_Z='.count($zStandalone).PHP_EOL;
foreach ($zStandalone as $line) {
    echo '  '.$line.PHP_EOL;
}
echo PHP_EOL.'Z_GUNDAM_OR_LIGHTNING_Z_PHRASE='.count($zGundamPhrase).PHP_EOL;
foreach ($zGundamPhrase as $line) {
    echo '  '.$line.PHP_EOL;
}
