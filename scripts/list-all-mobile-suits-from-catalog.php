<?php

declare(strict_types=1);

/**
 * Distinct Gunpla / Gundam-style mobile-suit identities from ERP products.
 */

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$gunplaGrades = [
    'eg', 'hg', 'hguc', 'hgce', 'hgac', 'hgibo', 'hgbf', 'hgbd',
    'rg', 'mg', 'mgex', 'mgsd', 'pg', 'sd', 're_100', 're/100', 'fm', 'mega_size',
    'ver_ka', 'ex_standard', 'cross_silhouette', 'sdw', 'bb_senshi', 'g_generation', 'sdbf',
];

$rows = Illuminate\Support\Facades\DB::table('products')
    ->whereNotNull('description')
    ->where('description', '!=', '')
    ->where(function ($q) use ($gunplaGrades): void {
        $q->whereIn(Illuminate\Support\Facades\DB::raw('LOWER(COALESCE(grade, ""))'), $gunplaGrades)
            ->orWhere('description', 'regexp', '^(ENTRY GRADE|EG |HG|HGUC|HGCE|HGAC|HGIBO|HGBF|HGBD|RG |MG|MGEX|MGSD|PG |SD |RE/100|FULL MECHANICS|BB[0-9])');
    })
    ->orderBy('description')
    ->get(['sku', 'description', 'grade']);

function isExcludedFranchise(string $title): bool
{
    $lower = mb_strtolower($title);

    $needles = [
        'evangelion', 'eva ', 'keroro', 'pokemon', 'pokémon', 'kirby', 'doraemon',
        'mazinger', 'getter ', 'grendizer', 'kotetsu jeeg', 'patlabor', 'ingram',
        'macross', 'vf-31', 'scopedog', 'votoms', 'full metal panic', 'laevatein',
        'water decal', 'decal -', 'weapon display base', '30mm option',
        'gunpla-kun', 'zakupla-kun', 'charzaku-kun', 'mascot keychain',
        'haropla', 'nipper', 'tweezer', 'panel liner',
    ];
    foreach ($needles as $n) {
        if (str_contains($lower, $n)) {
            return true;
        }
    }

    return false;
}

function extractMsIdentity(string $title): ?string
{
    if (isExcludedFranchise($title)) {
        return null;
    }

    $t = trim($title);
    $t = preg_replace('/ν/u', 'Nu', $t) ?? $t;
    $t = preg_replace('/∀/u', 'Turn A', $t) ?? $t;

    // Drop leading "(MG)" style wrappers
    $t = preg_replace('/^\([^)]+\)\s*/u', '', $t) ?? $t;

    $gradePrefixes = [
        'ENTRY GRADE', 'EG',
        'HGUC', 'HGCE', 'HGAC', 'HGIBO', 'HGBF', 'HGBD', 'HGTB', 'HGFC', 'HGAW', 'HGAC', 'HGBC', 'HG',
        'REAL GRADE', 'RG',
        'MGEX', 'MGSD', 'MASTER GRADE', 'MG',
        'PG UNLEASHED', 'PERFECT GRADE', 'PG',
        'SD GUNDAM EX-STANDARD', 'SD EX-STANDARD', 'EX-STANDARD', 'EX-Standard',
        'SD GUNDAM CROSS SILHOUETTE', 'SD GUNDAM', 'SDBF', 'SDW HEROES', 'SDW', 'SD',
        'RE/100', 'FULL MECHANICS', 'FM', 'MEGA SIZE',
        'BB SENSHI', 'LEGEND BB', 'LEGENDBB',
        'HIGH GRADE (HG)', 'High Grade (HG)',
        'Orphans HG', 'Iron Blooded Orphans',
    ];
    foreach ($gradePrefixes as $prefix) {
        $t = preg_replace('/^'.preg_quote($prefix, '/').'\b[\s:-]*/iu', '', $t) ?? $t;
    }

    // BB numbered prefixes: BB234, BB365
    $t = preg_replace('/^BB\d+\s*/iu', '', $t) ?? $t;
    // Seed R-line leftovers: R02, R05, R13
    $t = preg_replace('/^R\d+\s+/iu', '', $t) ?? $t;

    $t = preg_replace('/\b1\s*\/\s*\d+\b/u', '', $t) ?? $t;
    // Run numbers anywhere (#86, No. 12) — including start-of-string
    $t = preg_replace('/(?:^|[\s\-])(?:#|no\.?)\s*\d+\b/iu', ' ', $t) ?? $t;
    $t = preg_replace('/^(?:#|no\.?)\s*\d+\b/iu', '', $t) ?? $t;

    $t = preg_replace('/\s+/u', ' ', trim($t, " \t\n\r\0\x0B-")) ?? $t;
    if ($t === '' || mb_strlen($t) < 2) {
        return null;
    }
    if (preg_match('/^(option parts?|action base|weapon|effect parts?|ms collection|set)\b/iu', $t) === 1) {
        return null;
    }

    return $t;
}

/**
 * @return array{key: string, label: string}|null
 */
function canonicalizeMs(string $identity): ?array
{
    $raw = $identity;
    $k = mb_strtolower($identity);
    $k = str_replace(['’', "'"], '', $k);

    // Explicit merges (same suit, different title forms)
    $replacements = [
        '/\bhi[- ]?v\b/u' => 'hi-nu gundam',
        '/\bhi[- ]?nu\b/u' => 'hi-nu gundam',
        '/\brx-93-v2\b/u' => 'hi-nu gundam',
        '/\brx-93\s*nu\b/u' => 'nu gundam',
        '/\bnugundam\b/u' => 'nu gundam',
        '/\bburning gundam\b/u' => 'god gundam',
        '/\bgf13-017njii\b/u' => 'god gundam',
        '/\bgf13-017nj\b/u' => 'shining gundam',
        '/\bxxxg-00w0\b/u' => 'wing gundam zero',
        '/\bwing gundam zero(?:\s+ew|\s+custom)?\b/u' => 'wing gundam zero',
        '/\bxxxg-01d2?\b/u' => 'deathscythe',
        '/\bgundam deathscythe(?:\s+hell)?\b/u' => 'deathscythe',
        '/\bxxxg-01h\b/u' => 'heavyarms',
        '/\bgundam heavyarms(?:\s+custom|\s+ver)?\b/u' => 'heavyarms',
        '/\bxxxg-01sr?\b/u' => 'sandrock',
        '/\bgundam sandrock(?:\s+custom)?\b/u' => 'sandrock',
        '/\bxxxg-01s\b/u' => 'shenlong',
        '/\bshenlong gundam\b/u' => 'shenlong',
        '/\baltron gundam\b/u' => 'altron',
        '/\boz-00ms\b/u' => 'tallgeese',
        '/\btallgeese(?:\s+i)?(?:\s+ver)?\b/u' => 'tallgeese',
        '/\boz-13ms\b/u' => 'epyon',
        '/\bgundam epyon(?:\s+ver)?\b/u' => 'epyon',
        '/\bzaku\s*ii\b/u' => 'zaku ii',
        '/\bzakuⅱ\b/u' => 'zaku ii',
        '/\bms-06(?:f|s)?\b/u' => 'zaku ii',
        '/\bchars zaku(?:\s*ii)?\b/u' => 'chars zaku ii',
        '/\bms-07b?3?\b/u' => 'gouf',
        '/\bgouf(?:\s+custom|\s+version\s+2\.0|\s+ver\.?\s*2\.0)?\b/u' => 'gouf',
        '/\brx-78-2\b/u' => 'rx-78-2 gundam',
        '/\brx-77-2\b/u' => 'guncannon',
        '/\brx-75\b/u' => 'guntank',
        '/\bmsm-07s?\b/u' => 'zgok',
        '/\bz[\'’]?gok\b/u' => 'zgok',
        '/\bz[\'’]?gock\b/u' => 'zgok',
        '/\bmsn-04\b/u' => 'sazabi',
        '/\bsazabi\b/u' => 'sazabi',
        '/\bmsn-06s\b/u' => 'sinanju',
        '/\bsinanju(?:\s+stein)?\b/u' => 'sinanju',
        '/\brx-0\b.*\bunicorn\b/u' => 'unicorn gundam',
        '/\bunicorn gundam\b/u' => 'unicorn gundam',
        '/\bbanshee(?:\s+norn)?\b/u' => 'banshee',
        '/\bphenex\b/u' => 'phenex',
        '/\b00\s*raiser\b/u' => '00 raiser',
        '/\boo\s*raiser\b/u' => '00 raiser',
        '/\b00\s*gundam\b/u' => '00 gundam',
        '/\bqan\[t\]\b/u' => 'qant',
        '/\bgundam00\s*qan/u' => 'qant',
        '/\bstrike freedom\b/u' => 'strike freedom',
        '/\bfreedom gundam(?:\s+ver\.?\s*2\.0)?\b/u' => 'freedom gundam',
        '/\binfinite justice\b/u' => 'infinite justice',
        '/\bimmortal justice\b/u' => 'immortal justice',
        '/\bdestiny gundam\b/u' => 'destiny gundam',
        '/\bstrike gundam\b/u' => 'strike gundam',
        '/\bstrike rouge\b/u' => 'strike rouge',
        '/\bgundam exia(?:\s+repair(?:\s*ii)?)?\b/u' => 'exia',
        '/\bexia\b/u' => 'exia',
        '/\bzeta gundam\b/u' => 'zeta gundam',
        '/\bzz gundam\b/u' => 'zz gundam',
        '/\bturn a\b/u' => 'turn a gundam',
        '/\bxi gundam\b/u' => 'xi gundam',
        '/\bpenelope\b/u' => 'penelope',
        '/\bnightingale\b/u' => 'nightingale',
        '/\bkshatriya\b/u' => 'kshatriya',
        '/\bmk-?ii\b/u' => 'gundam mk-ii',
        '/\bgundam mk-?ii\b/u' => 'gundam mk-ii',
        '/\brx-178\b/u' => 'gundam mk-ii',
        '/\bbarbatos(?:\s+lupus(?:\s+rex)?)?\b/u' => 'barbatos',
        '/\baerial(?:\s+rebuild)?\b/u' => 'aerial',
        '/\bnt-1\b/u' => 'alex',
        '/\balex\b/u' => 'alex',
        '/\b(?:rx-78)?gp-?01[- ]?fb\b/u' => 'gp01fb',
        '/\b(?:rx-78)?gp-?01\b/u' => 'gp01',
        '/\b(?:rx-78)?gp-?02a?\b/u' => 'gp02',
        '/\b(?:rx-78)?gp-?03s?\b/u' => 'gp03',
        '/\bdouble x\b/u' => 'gundam x',
        '/\bgundam x\b/u' => 'gundam x',
        '/\bgx-9900\b/u' => 'gundam x',
    ];

    foreach ($replacements as $pattern => $to) {
        if (preg_match($pattern, $k) === 1) {
            $k = $to;
            break;
        }
    }

    // Strip remaining variant noise for key
    $k = preg_replace('/\b(ver\.?\s*ka|ver ka|verka|ew|endless waltz|special coating|metallic|clear color|revive|ver\.?\s*2\.0|ver 2\.0|eco.?pla|special edition)\b/u', ' ', $k) ?? $k;
    $key = preg_replace('/[^a-z0-9]+/u', '', $k) ?? $k;
    if ($key === '' || strlen($key) < 3) {
        return null;
    }
    if (in_array($key, ['gundam', 'gunpla', 'bandai', 'modelkit', 'collection', 'set'], true)) {
        return null;
    }

    $label = preg_replace('/\b(Ver\.?\s*Ka|EW|Special Coating|Metallic|Clear Color|Ver\.?\s*2\.0|Special Edition)\b/iu', '', $raw) ?? $raw;
    $label = preg_replace('/\s+/u', ' ', trim($label)) ?? $label;
    // Prefer merged friendly names when we forced a canonical key
    $friendly = [
        'hinugundam' => 'Hi-Nu Gundam',
        'nugundam' => 'Nu Gundam',
        'godgundam' => 'God Gundam (Burning Gundam)',
        'winggundamzero' => 'Wing Gundam Zero',
        'deathscythe' => 'Deathscythe',
        'heavyarms' => 'Heavyarms',
        'sandrock' => 'Sandrock',
        'shenlong' => 'Shenlong Gundam',
        'altron' => 'Altron Gundam',
        'tallgeese' => 'Tallgeese',
        'epyon' => 'Epyon',
        'zakuii' => 'Zaku II',
        'charszakuii' => "Char's Zaku II",
        'gouf' => 'Gouf',
        'rx782gundam' => 'RX-78-2 Gundam',
        'guncannon' => 'Guncannon',
        'guntank' => 'Guntank',
        'zgok' => "Z'Gok",
        'sazabi' => 'Sazabi',
        'sinanju' => 'Sinanju',
        'unicorngundam' => 'Unicorn Gundam',
        'banshee' => 'Banshee',
        'phenex' => 'Phenex',
        '00raiser' => '00 Raiser',
        '00gundam' => '00 Gundam',
        'qant' => 'Qan[T]',
        'strikefreedom' => 'Strike Freedom Gundam',
        'freedomgundam' => 'Freedom Gundam',
        'infinitejustice' => 'Infinite Justice Gundam',
        'immortaljustice' => 'Immortal Justice Gundam',
        'destinygundam' => 'Destiny Gundam',
        'strikegundam' => 'Strike Gundam',
        'strikerouge' => 'Strike Rouge',
        'exia' => 'Gundam Exia',
        'zetagundam' => 'Zeta Gundam',
        'zzgundam' => 'ZZ Gundam',
        'turnagundam' => 'Turn A Gundam',
        'xigundam' => 'Xi Gundam',
        'penelope' => 'Penelope',
        'nightingale' => 'Nightingale',
        'kshatriya' => 'Kshatriya',
        'gundammkii' => 'Gundam Mk-II',
        'barbatos' => 'Gundam Barbatos',
        'aerial' => 'Gundam Aerial',
        'alex' => 'Gundam NT-1 Alex',
        'gp01' => 'GP01 Zephyranthes',
        'gp01fb' => 'GP01Fb Full Burnern',
        'gp02' => 'GP02 Physalis',
        'gp03' => 'GP03 Dendrobium',
        'gundamx' => 'Gundam X',
    ];
    if (isset($friendly[$key])) {
        $label = $friendly[$key];
    } elseif ($label === '') {
        $label = $raw;
    }

    return ['key' => $key, 'label' => $label];
}

/** @var array<string, array{label: string, sku_count: int}> $byKey */
$byKey = [];

foreach ($rows as $row) {
    $title = (string) $row->description;
    $identity = extractMsIdentity($title);
    if ($identity === null) {
        continue;
    }
    $canon = canonicalizeMs($identity);
    if ($canon === null) {
        continue;
    }
    $key = $canon['key'];
    if (! isset($byKey[$key])) {
        $byKey[$key] = ['label' => $canon['label'], 'sku_count' => 0];
    }
    $byKey[$key]['sku_count']++;
}

uasort($byKey, static fn (array $a, array $b): int => strcasecmp($a['label'], $b['label']));

$lines = [];
$n = 0;
foreach ($byKey as $row) {
    $n++;
    $lines[] = sprintf('%4d. %s', $n, $row['label']);
}
$lines[] = '';
$lines[] = 'TOTAL_DISTINCT_MOBILE_SUITS='.$n;
$lines[] = 'GUNPLA_PRODUCT_ROWS_SCANNED='.$rows->count();
$lines[] = 'NOTE=Title-derived from ERP Gunpla-grade products; non-Gundam franchises excluded; nicknames merged where scripted.';

$outPath = storage_path('app/ms-identity-catalog-list.txt');
file_put_contents($outPath, implode(PHP_EOL, $lines).PHP_EOL);

echo implode(PHP_EOL, $lines).PHP_EOL;
