<?php

declare(strict_types=1);

/**
 * Read-only draft search strategy simulation — Tools & Supplies (+ paints/markers).
 *
 * Same draft as MK v2:
 * 1) tokenize (hyphen → space)
 * 2) synonyms
 * 3) classify: product-name vs taxonomy (brand / type-shelf / department)
 * 4) include by name + synonyms
 * 5) filter by taxonomy + synonyms
 * 6) IF products=0 AND taxonomy signal → redirect
 *
 * No engine changes — analysis only.
 */

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

$normalize = static function (string $s): string {
    $s = mb_strtolower(trim($s));
    $s = str_replace(['’', "'", '-'], ['', '', ' '], $s);
    $s = (string) preg_replace('/[^a-z0-9\s]/u', ' ', $s);

    return trim((string) preg_replace('/\s+/u', ' ', $s));
};

$compact = static function (string $s) use ($normalize): string {
    return (string) preg_replace('/[^a-z0-9]/u', '', $normalize($s));
};

/** T&S / brand taxonomy */
$brands = [
    'stedi' => ['stedi'],
    'dspiae' => ['dspiae', 'ds piae'],
    'godhand' => ['godhand', 'god hand'],
    'koto' => ['koto', 'kotobukiya'],
    'gsi' => ['gsi', 'gsi creos', 'mr hobby', 'mr.hobby'],
];

/** Product-type / workshop-shelf taxonomy (canonical => aliases + title needles) */
$typeShelves = [
    'panel_liner' => ['panel liner', 'panel liners', 'panel line', 'panel liner'],
    'scriber' => ['scriber', 'scribers', 'scribber', 'scribbers', 'scribing'],
    'paint' => ['paint', 'paints'],
    'marker' => ['marker', 'markers'],
    'glue' => ['glue', 'cement', 'adhesive', 'adhesives'],
    'decal' => ['decal', 'decals', 'water decal', 'water slide'],
    'nipper' => ['nipper', 'nippers'],
    'tweezer' => ['tweezer', 'tweezers'],
    'sanding' => ['sanding', 'sandpaper', 'sanding sponge'],
    'brush' => ['brush', 'brushes'],
];

/** Forced synonym expansions (misspellings / EN aliases) — flagged as synonyms */
$synonymMap = [
    'scribber' => ['scriber', 'scribers', 'scribing'],
    'scribbers' => ['scriber', 'scribers', 'scribing'],
    'scribers' => ['scriber', 'scribing'],
    'glue' => ['cement', 'adhesive', 'adhesives'],
    'cement' => ['glue', 'adhesive', 'adhesives'],
    'koto' => ['kotobukiya'],
    'kotobukiya' => ['koto'],
    'decals' => ['decal', 'water decal'],
    'decal' => ['decals', 'water decal'],
    'markers' => ['marker'],
    'marker' => ['markers'],
    'paints' => ['paint'],
    'paint' => ['paints'],
    'nippers' => ['nipper'],
    'tweezers' => ['tweezer'],
    'panel line' => ['panel liner', 'panel liners'],
    'fluorescent' => ['fluorescent'],
];

$typePhrases = [
    'panel liner' => 'panel_liner',
    'panel liners' => 'panel_liner',
    'panel line' => 'panel_liner',
    'water decal' => 'decal',
    'water slide' => 'decal',
    'god hand' => 'brand:godhand',
];

$classifyQuery = static function (string $query) use ($normalize, $brands, $typeShelves, $synonymMap, $typePhrases): array {
    $n = $normalize($query);
    $tokens = [];

    foreach ($typePhrases as $phrase => $canon) {
        if ($n === $phrase || str_contains(' '.$n.' ', ' '.$phrase.' ')) {
            if (str_starts_with($canon, 'brand:')) {
                $b = substr($canon, 6);
                $tokens[] = [
                    'raw' => $phrase,
                    'category' => 'taxonomy_brand',
                    'canonical' => $b,
                    'synonyms' => $brands[$b] ?? [$b],
                ];
            } else {
                $tokens[] = [
                    'raw' => $phrase,
                    'category' => 'taxonomy_type',
                    'canonical' => $canon,
                    'synonyms' => $typeShelves[$canon] ?? [$phrase],
                ];
            }
            $n = trim(str_replace($phrase, ' ', $n));
            $n = trim((string) preg_replace('/\s+/u', ' ', $n));
        }
    }

    $parts = $n === '' ? [] : preg_split('/\s+/u', $n, -1, PREG_SPLIT_NO_EMPTY);
    foreach ($parts ?: [] as $part) {
        $cat = 'product_name';
        $canonical = $part;
        $synonyms = [$part];

        foreach ($brands as $canon => $aliases) {
            if ($part === $canon || in_array($part, $aliases, true)) {
                $cat = 'taxonomy_brand';
                $canonical = $canon;
                $synonyms = array_values(array_unique(array_merge([$canon], $aliases)));
                break;
            }
        }

        if ($cat === 'product_name') {
            foreach ($typeShelves as $canon => $aliases) {
                if ($part === $canon || in_array($part, $aliases, true)) {
                    $cat = 'taxonomy_type';
                    $canonical = $canon;
                    $synonyms = array_values(array_unique(array_merge([$canon], $aliases)));
                    break;
                }
            }
        }

        // Apply synonym map (misspellings etc.) onto whatever category
        if (isset($synonymMap[$part])) {
            foreach ($synonymMap[$part] as $extra) {
                if (! in_array($extra, $synonyms, true)) {
                    $synonyms[] = $extra;
                }
            }
            // Misspelling that maps into a known type → promote to taxonomy_type
            if ($cat === 'product_name') {
                foreach ($synonymMap[$part] as $extra) {
                    foreach ($typeShelves as $canon => $aliases) {
                        if ($extra === $canon || in_array($extra, $aliases, true)) {
                            $cat = 'taxonomy_type';
                            $canonical = $canon;
                            $synonyms = array_values(array_unique(array_merge($synonyms, [$canon], $aliases)));
                            break 2;
                        }
                    }
                    foreach ($brands as $canon => $aliases) {
                        if ($extra === $canon || in_array($extra, $aliases, true)) {
                            $cat = 'taxonomy_brand';
                            $canonical = $canon;
                            $synonyms = array_values(array_unique(array_merge($synonyms, [$canon], $aliases)));
                            break 2;
                        }
                    }
                }
            }
        }

        $tokens[] = [
            'raw' => $part,
            'category' => $cat,
            'canonical' => $canonical,
            'synonyms' => $synonyms,
        ];
    }

    return ['tokens' => $tokens];
};

$rows = DB::table('products')
    ->select(['sku', 'description', 'department', 'brand', 'manufacturer', 'type', 'workshop_shelf', 'main_type'])
    ->whereNotNull('description')
    ->where('description', '!=', '')
    ->whereNull('archived_at')
    ->get();

$catalog = [];
foreach ($rows as $r) {
    $catalog[] = [
        'sku' => (string) $r->sku,
        'description' => (string) $r->description,
        'department' => (string) ($r->department ?? ''),
        'brand' => (string) ($r->brand ?? ''),
        'manufacturer' => (string) ($r->manufacturer ?? ''),
        'type' => (string) ($r->type ?? ''),
        'workshop_shelf' => (string) ($r->workshop_shelf ?? ''),
        'main_type' => (string) ($r->main_type ?? ''),
        'title_norm' => $normalize((string) $r->description),
        'title_compact' => $compact((string) $r->description),
    ];
}

$matchesName = static function (array $p, array $synonyms) use ($normalize): bool {
    foreach ($synonyms as $syn) {
        $s = $normalize($syn);
        if ($s === '') {
            continue;
        }
        if (str_contains($s, ' ')) {
            if (str_contains(' '.$p['title_norm'].' ', ' '.$s.' ')) {
                return true;
            }

            continue;
        }
        if (preg_match('/\b'.preg_quote($s, '/').'\b/u', $p['title_norm']) === 1) {
            return true;
        }
    }

    return false;
};

$matchesBrand = static function (array $p, array $token) use ($normalize): bool {
    $hay = $normalize($p['manufacturer'].' '.$p['brand'].' '.$p['description']);
    foreach ($token['synonyms'] as $syn) {
        $s = $normalize($syn);
        if ($s !== '' && str_contains($hay, $s)) {
            return true;
        }
    }

    return false;
};

$matchesType = static function (array $p, array $token) use ($normalize): bool {
    $canon = $token['canonical'];
    $hay = $normalize($p['type'].' '.$p['workshop_shelf'].' '.$p['department'].' '.$p['main_type'].' '.$p['description']);

    // Shelf / type field shortcuts
    $shelfHints = [
        'panel_liner' => ['panel liner', 'panel liners'],
        'scriber' => ['scribing', 'scriber'],
        'paint' => ['paint', 'paints'],
        'marker' => ['marker', 'markers'],
        'glue' => ['adhesive', 'adhesives', 'cement', 'glue'],
        'decal' => ['decal', 'decals', 'water decal'],
        'nipper' => ['nipper', 'nippers', 'cutting'],
        'tweezer' => ['tweezer', 'tweezers'],
        'sanding' => ['sanding'],
        'brush' => ['brush', 'brushes'],
    ];
    foreach ($shelfHints[$canon] ?? $token['synonyms'] as $hint) {
        $h = $normalize($hint);
        if ($h !== '' && str_contains($hay, $h)) {
            return true;
        }
    }

    return false;
};

$runQuery = static function (string $query) use ($classifyQuery, $catalog, $matchesName, $matchesBrand, $matchesType): array {
    $classified = $classifyQuery($query);
    $nameTokens = [];
    $taxTokens = [];
    foreach ($classified['tokens'] as $t) {
        if ($t['category'] === 'product_name') {
            $nameTokens[] = $t;
        } else {
            $taxTokens[] = $t;
        }
    }

    $matches = [];
    foreach ($catalog as $p) {
        $ok = true;
        foreach ($nameTokens as $nt) {
            if (! $matchesName($p, $nt['synonyms'])) {
                $ok = false;
                break;
            }
        }
        if (! $ok) {
            continue;
        }
        foreach ($taxTokens as $tt) {
            if ($tt['category'] === 'taxonomy_brand') {
                if (! $matchesBrand($p, $tt)) {
                    $ok = false;
                    break;
                }
            } elseif ($tt['category'] === 'taxonomy_type') {
                if (! $matchesType($p, $tt)) {
                    $ok = false;
                    break;
                }
            }
        }
        if ($ok && ($nameTokens !== [] || $taxTokens !== [])) {
            // Pure taxonomy (brand/type only): still filter — that IS the match set
            $matches[] = $p;
        }
    }

    // Brand/type-only with zero hits → redirect
    $redirect = null;
    if (count($matches) === 0 && $taxTokens !== []) {
        $redirect = $taxTokens[0]['canonical'];
    }

    return [
        'tokens' => $classified['tokens'],
        'matches' => $matches,
        'count' => count($matches),
        'redirect' => $redirect,
        'name_count' => count($nameTokens),
        'tax_count' => count($taxTokens),
    ];
};

$deptMix = static function (array $matches): string {
    $c = [];
    foreach ($matches as $p) {
        $d = $p['department'] !== '' ? $p['department'] : 'null';
        $c[$d] = ($c[$d] ?? 0) + 1;
    }
    arsort($c);
    $bits = [];
    foreach ($c as $d => $n) {
        $bits[] = "{$d}:{$n}";
    }

    return implode(', ', $bits);
};

/**
 * Soft expectations — observational. Pass = ran + reasonable non-absurd outcome for intent notes.
 * We still flag obvious intent misses in the FAIL reasons when we have a clear contract.
 */
$cases = [
    ['id' => 'fluorescent-paint', 'q' => 'fluorescent paint', 'min' => 1, 'any' => ['Fluorescent'], 'note' => 'name fluorescent + type paint'],
    ['id' => 'fluorescent', 'q' => 'fluorescent', 'min' => 1, 'any' => ['Fluorescent']],
    ['id' => 'panel-liner', 'q' => 'panel liner', 'min' => 5, 'any' => ['Panel Liner', 'panel liner', 'PANEL']],
    ['id' => 'panel-line', 'q' => 'panel line', 'min' => 5, 'any' => ['Panel Liner', 'Panel']],
    ['id' => 'scribbers', 'q' => 'scribbers', 'min' => 1, 'any' => ['Scriber', 'scriber', 'Scribing'], 'note' => 'typo → scriber synonym'],
    ['id' => 'scribers', 'q' => 'scribers', 'min' => 1, 'any' => ['Scriber', 'scriber']],
    ['id' => 'glue', 'q' => 'glue', 'min' => 1, 'any' => ['Cement', 'Adhesive', 'Glue'], 'note' => 'glue→cement synonym'],
    ['id' => 'cement', 'q' => 'cement', 'min' => 1, 'any' => ['Cement', 'Adhesive']],
    ['id' => 'decals', 'q' => 'decals', 'min' => 5, 'any' => ['Decal', 'decal']],
    ['id' => 'koto', 'q' => 'koto', 'min' => 0, 'any' => ['Koto', 'Kotobukiya', 'MIKOTO'], 'allow_zero' => true, 'note' => 'brand; catalog may lack Kotobukiya titles'],
    ['id' => 'keroro', 'q' => 'keroro', 'min' => 1, 'any' => ['Keroro', 'KERORO'], 'note' => 'model kits, not T&S'],
    ['id' => 'dspiae-paint', 'q' => 'dspiae paint', 'min' => 1, 'any' => ['DSPIAE', 'Dspiae']],
    ['id' => 'markers', 'q' => 'markers', 'min' => 5, 'any' => ['Marker', 'marker']],
    ['id' => 'stedi', 'q' => 'stedi', 'min' => 8, 'any' => ['Stedi', 'STEDI']],
    ['id' => 'dspiae', 'q' => 'dspiae', 'min' => 8, 'any' => ['Dspiae', 'DSPIAE']],
    ['id' => 'nippers', 'q' => 'nippers', 'min' => 1, 'any' => ['Nipper', 'nipper']],
    ['id' => 'godhand', 'q' => 'godhand', 'min' => 1, 'any' => ['GodHand', 'Godhand', 'God Hand']],
    ['id' => 'tweezers', 'q' => 'tweezers', 'min' => 1, 'any' => ['Tweezer', 'tweezer']],
    ['id' => 'sanding', 'q' => 'sanding', 'min' => 1, 'any' => ['Sand', 'sand']],
    ['id' => 'stedi-markers', 'q' => 'stedi markers', 'min' => 1, 'any' => ['Stedi', 'Marker']],
];

$pass = 0;
$fail = 0;

echo 'DRAFT STRATEGY SIMULATION — Tools & Supplies (catalog='.count($catalog).')'.PHP_EOL;
echo str_repeat('=', 88).PHP_EOL;

foreach ($cases as $case) {
    $id = $case['id'];
    $q = $case['q'];
    $result = $runQuery($q);
    $cls = [];
    foreach ($result['tokens'] as $t) {
        $extra = count($t['synonyms']) > 1 ? '+'.(count($t['synonyms']) - 1).'syn' : '';
        $cls[] = $t['raw'].'→'.$t['category'].$extra;
    }
    $titles = array_map(static fn ($p) => $p['description'], $result['matches']);
    $sample = implode(' ;; ', array_slice($titles, 0, 4));
    $mix = $deptMix($result['matches']);

    $reasons = [];
    $min = (int) ($case['min'] ?? 0);
    $allowZero = (bool) ($case['allow_zero'] ?? false);

    if ($result['count'] === 0 && $result['redirect'] !== null) {
        // Redirect path — pass if we expected possible empty brand
        if ($allowZero || $min === 0) {
            echo "[PASS] {$id} q=\"{$q}\" redirect→{$result['redirect']} (products=0) classify=[".implode(' | ', $cls).']'.PHP_EOL;
            if (! empty($case['note'])) {
                echo '         note: '.$case['note'].PHP_EOL;
            }
            $pass++;

            continue;
        }
        $reasons[] = 'zero products (redirect→'.$result['redirect'].') but expected product hits';
    }

    if (! $allowZero && $result['count'] < $min) {
        $reasons[] = "min count (got {$result['count']} need {$min})";
    }

    if (! empty($case['any']) && $result['count'] > 0) {
        $anyHit = false;
        foreach ($case['any'] as $needle) {
            foreach ($titles as $t) {
                if (stripos($t, $needle) !== false) {
                    $anyHit = true;
                    break 2;
                }
            }
        }
        if (! $anyHit) {
            $reasons[] = 'missing expected title text';
        }
    }

    $note = ! empty($case['note']) ? ' — '.$case['note'] : '';
    if ($reasons === []) {
        $pass++;
        echo "[PASS] {$id} q=\"{$q}\" count={$result['count']} depts=[{$mix}] classify=[".implode(' | ', $cls)."]{$note}".PHP_EOL;
        echo "         sample: {$sample}".PHP_EOL;
    } else {
        $fail++;
        echo "[FAIL] {$id} q=\"{$q}\" count={$result['count']} depts=[{$mix}] classify=[".implode(' | ', $cls)."]{$note}".PHP_EOL;
        echo '         fail: '.implode(', ', $reasons).PHP_EOL;
        if ($sample !== '') {
            echo "         sample: {$sample}".PHP_EOL;
        }
        if ($result['redirect']) {
            echo "         redirect: {$result['redirect']}".PHP_EOL;
        }
    }
}

echo str_repeat('=', 88).PHP_EOL;
echo "SUMMARY T&S: pass={$pass} fail={$fail} cases=".count($cases).PHP_EOL;
