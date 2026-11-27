<?php

declare(strict_types=1);

/**
 * Read-only simulation of the operator draft search strategy against known test cases.
 *
 * Draft (operator):
 * 1) break search into words
 * 2) add synonyms (flag as synonyms)
 * 3) classify each word: product-name vs taxonomy
 * 4) include products matching product-name parts + synonyms
 * 5) filter out products that do NOT match taxonomy values + synonyms
 *
 * Simulation assumptions (filling gaps only enough to run the draft):
 * - Multi-word taxonomy phrases recognized first: "real grade","high grade","master grade",
 *   "ver ka","verka","stardust memory", etc.
 * - Remaining tokens classified: known grade/subline/line/series keys → taxonomy; else product-name
 * - Name match: product must match EVERY name group (AND). Within a group, query token OR any synonym needle (OR).
 * - Taxonomy match: product must match EVERY taxonomy group (AND). Within a group, any synonym/alias (OR).
 * - Synonym expansion uses StorefrontSearchMsSynonymCatalog for name tokens.
 * - Taxonomy synonyms: rg↔real grade, hg↔high grade, mg↔master grade, sd↔super deformed, verka↔ver_ka, etc.
 * - Collection-hop intents (snaa, 0083, real grade alone, mgex as shelf, 30mm, gunpla broad, stedi, panel liner)
 *   are scored separately: draft is a product-matching engine; hop cases noted as N/A-product.
 * - Scope: ERP products with non-empty description (model kits + others present in DB).
 */

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Support\Storefront\StorefrontSearchMsSynonymCatalog;
use Illuminate\Support\Facades\DB;

$normalize = static function (string $s): string {
    $s = mb_strtolower(trim($s));
    $s = str_replace(['’', "'", 'ν'], ['', '', 'nu'], $s);
    $s = (string) preg_replace('/[^a-z0-9\s]/u', ' ', $s);

    return trim((string) preg_replace('/\s+/u', ' ', $s));
};

$compact = static function (string $s) use ($normalize): string {
    return (string) preg_replace('/[^a-z0-9]/u', '', $normalize($s));
};

/** @var array<string, list<string>> grade aliases → canonical grade tokens we match against product.grade / title */
$taxonomyGrade = [
    'eg' => ['eg', 'entry grade'],
    'hg' => ['hg', 'hguc', 'hgbf', 'high grade'],
    'rg' => ['rg', 'real grade'],
    'mg' => ['mg', 'master grade'],
    'mgex' => ['mgex'],
    'mgsd' => ['mgsd'],
    'pg' => ['pg', 'perfect grade'],
    'sd' => ['sd', 'ex-standard', 'ex standard', 'super deformed'],
];

$taxonomySubline = [
    'ver_ka' => ['verka', 'ver ka', 'ver.ka', 'ver ka'],
];

$taxonomyLine = [
    '30mm' => ['30mm', '30 mm', '30 minutes', '30 minutes missions'],
];

// Spoken multi-word taxonomy phrases (longest first)
$taxonomyPhrases = [
    'real grade' => ['kind' => 'grade', 'canonical' => 'rg'],
    'high grade' => ['kind' => 'grade', 'canonical' => 'hg'],
    'master grade' => ['kind' => 'grade', 'canonical' => 'mg'],
    'perfect grade' => ['kind' => 'grade', 'canonical' => 'pg'],
    'entry grade' => ['kind' => 'grade', 'canonical' => 'eg'],
    'stardust memory' => ['kind' => 'series_hop', 'canonical' => '0083'],
    'witch from mercury' => ['kind' => 'series_hop', 'canonical' => 'wfm'],
    'ver ka' => ['kind' => 'subline', 'canonical' => 'ver_ka'],
    '30 minutes' => ['kind' => 'line', 'canonical' => '30mm'],
];

$gradeTitleHints = [
    'eg' => ['eg', 'entry grade'],
    'hg' => ['hg', 'hguc', 'hgbf', 'high grade'],
    'rg' => ['rg', 'real grade'],
    'mg' => ['mg', 'master grade'],
    'mgex' => ['mgex'],
    'mgsd' => ['mgsd'],
    'pg' => ['pg', 'perfect grade'],
    'sd' => ['sd', 'ex-standard', 'ex standard', 'bb'],
];

/**
 * @return array{tokens: list<array{raw: string, category: string, canonical: string, synonyms: list<string>, is_synonym_expansion: bool}>}
 */
$classifyQuery = static function (string $query) use ($normalize, $taxonomyPhrases, $taxonomyGrade, $taxonomySubline, $taxonomyLine): array {
    $n = $normalize($query);
    $consumed = [];
    $tokens = [];

    // Pull multi-word taxonomy phrases
    foreach ($taxonomyPhrases as $phrase => $meta) {
        if ($n === $phrase || str_contains(' '.$n.' ', ' '.$phrase.' ')) {
            $tokens[] = [
                'raw' => $phrase,
                'category' => $meta['kind'] === 'series_hop' ? 'taxonomy_series_hop' : 'taxonomy_'.$meta['kind'],
                'canonical' => $meta['canonical'],
                'synonyms' => [$phrase, $meta['canonical']],
                'is_synonym_expansion' => false,
            ];
            $n = trim(str_replace($phrase, ' ', $n));
            $n = trim((string) preg_replace('/\s+/u', ' ', $n));
        }
    }

    $parts = $n === '' ? [] : preg_split('/\s+/u', $n, -1, PREG_SPLIT_NO_EMPTY);
    foreach ($parts ?: [] as $part) {
        $cat = 'product_name';
        $canonical = $part;
        $synonyms = [$part];

        foreach ($taxonomyGrade as $canon => $aliases) {
            if (in_array($part, $aliases, true) || $part === $canon) {
                $cat = 'taxonomy_grade';
                $canonical = $canon;
                $synonyms = array_values(array_unique(array_merge([$canon], $aliases)));
                break;
            }
        }
        if ($cat === 'product_name') {
            foreach ($taxonomySubline as $canon => $aliases) {
                if (in_array($part, $aliases, true) || $part === $canon) {
                    $cat = 'taxonomy_subline';
                    $canonical = $canon;
                    $synonyms = array_values(array_unique(array_merge([$canon], $aliases)));
                    break;
                }
            }
        }
        if ($cat === 'product_name') {
            foreach ($taxonomyLine as $canon => $aliases) {
                if (in_array($part, $aliases, true) || $part === $canon) {
                    $cat = 'taxonomy_line';
                    $canonical = $canon;
                    $synonyms = array_values(array_unique(array_merge([$canon], $aliases)));
                    break;
                }
            }
        }

        // Series-hop short keys
        if ($cat === 'product_name' && in_array($part, ['0083', '0080', 'wfm', 'cca', 'ibo'], true)) {
            $cat = 'taxonomy_series_hop';
            $canonical = $part;
            $synonyms = [$part];
        }

        // Brand / broad that are not product-name in draft spirit
        if ($cat === 'product_name' && in_array($part, ['snaa', 'stedi', 'gunpla'], true)) {
            $cat = 'taxonomy_or_brand';
            $canonical = $part;
            $synonyms = [$part];
        }

        // MS synonym expansion for product-name tokens
        if ($cat === 'product_name') {
            $needles = StorefrontSearchMsSynonymCatalog::titleNeedlesForToken($part);
            foreach ($needles as $needle) {
                if (! in_array($needle, $synonyms, true)) {
                    $synonyms[] = $needle;
                }
            }
        }

        $tokens[] = [
            'raw' => $part,
            'category' => $cat,
            'canonical' => $canonical,
            'synonyms' => $synonyms,
            'is_synonym_expansion' => false,
        ];
    }

    return ['tokens' => $tokens];
};

$productMatchesNameGroup = static function (string $titleNorm, string $titleCompact, array $synonyms) use ($normalize, $compact): bool {
    foreach ($synonyms as $syn) {
        $s = $normalize($syn);
        if ($s === '') {
            continue;
        }
        if (str_contains($s, ' ')) {
            if (preg_match('/(?:^|\s)'.preg_quote($s, '/').'(?:\s|$)/u', $titleNorm) === 1) {
                return true;
            }

            continue;
        }
        // special nu family
        if ($s === 'nu') {
            if (preg_match('/\bnu\b/u', $titleNorm) === 1 || str_contains($titleCompact, 'nugundam') || str_contains($titleCompact, 'hinu') || str_contains($titleCompact, 'rx93')) {
                return true;
            }

            continue;
        }
        if ($s === 'hinu') {
            if (str_contains($titleCompact, 'hinu') || preg_match('/\bhi\s*nu\b/u', $titleNorm) === 1 || preg_match('/\bhi\s*v\b/u', $titleNorm) === 1) {
                return true;
            }

            continue;
        }
        if ($s === 'mk2') {
            if (str_contains($titleCompact, 'mk2') || str_contains($titleCompact, 'mkii') || preg_match('/\bmk\s*ii\b/u', $titleNorm) === 1) {
                return true;
            }

            continue;
        }
        if (preg_match('/\b'.preg_quote($s, '/').'\b/u', $titleNorm) === 1) {
            return true;
        }
        $cs = $compact($s);
        if ($cs !== '' && preg_match('/\d/u', $cs) === 1 && str_contains($titleCompact, $cs)) {
            return true;
        }
    }

    return false;
};

$productMatchesGrade = static function (object $p, string $gradeCanon, array $gradeTitleHints, callable $normalize): bool {
    $g = $normalize((string) ($p->grade ?? ''));
    if ($g !== '') {
        if ($gradeCanon === 'hg' && in_array($g, ['hg', 'hguc', 'hgbf'], true)) {
            return true;
        }
        if ($g === $gradeCanon) {
            return true;
        }
        // MGEX product grade may be mgex
        if ($gradeCanon === 'mg' && $g === 'mgex') {
            return false; // strict: mgex is its own grade token
        }
    }
    $title = $normalize((string) $p->description);
    foreach ($gradeTitleHints[$gradeCanon] ?? [$gradeCanon] as $hint) {
        if (preg_match('/\b'.preg_quote($normalize($hint), '/').'\b/u', $title) === 1) {
            return true;
        }
    }

    return false;
};

$products = DB::table('products')
    ->whereNotNull('description')
    ->where('description', '!=', '')
    ->whereNull('archived_at')
    ->select(['sku', 'description', 'grade', 'series', 'available_qty'])
    ->get();

$catalog = [];
foreach ($products as $p) {
    $titleNorm = $normalize((string) $p->description);
    $catalog[] = [
        'sku' => (string) $p->sku,
        'title' => (string) $p->description,
        'grade' => (string) ($p->grade ?? ''),
        'series' => (string) ($p->series ?? ''),
        'title_norm' => $titleNorm,
        'title_compact' => $compact((string) $p->description),
        'row' => $p,
    ];
}

/**
 * @return array{count: int, titles: list<string>, classification: array, notes: list<string>}
 */
$runDraft = static function (string $query) use ($classifyQuery, $catalog, $productMatchesNameGroup, $productMatchesGrade, $gradeTitleHints, $normalize): array {
    $classified = $classifyQuery($query);
    $nameGroups = [];
    $taxGrade = [];
    $taxSubline = [];
    $taxOther = [];
    $notes = [];

    foreach ($classified['tokens'] as $t) {
        if ($t['category'] === 'product_name') {
            $nameGroups[] = $t;
        } elseif ($t['category'] === 'taxonomy_grade') {
            $taxGrade[] = $t;
        } elseif ($t['category'] === 'taxonomy_subline') {
            $taxSubline[] = $t;
        } else {
            $taxOther[] = $t;
            $notes[] = 'non-product taxonomy/brand token: '.$t['raw'].' ('.$t['category'].')';
        }
    }

    // Step 4: include by product name (+ synonyms)
    $candidates = $catalog;
    if ($nameGroups !== []) {
        $candidates = array_values(array_filter($candidates, static function (array $p) use ($nameGroups, $productMatchesNameGroup): bool {
            foreach ($nameGroups as $group) {
                if (! $productMatchesNameGroup($p['title_norm'], $p['title_compact'], $group['synonyms'])) {
                    return false;
                }
            }

            return true;
        }));
    } else {
        // No name token: draft says filter by taxonomy only → all products then taxonomy filter
        $notes[] = 'no product-name token — recall = full catalog before taxonomy filter';
    }

    // Step 5: filter by taxonomy
    if ($taxGrade !== []) {
        $candidates = array_values(array_filter($candidates, static function (array $p) use ($taxGrade, $productMatchesGrade, $gradeTitleHints, $normalize): bool {
            foreach ($taxGrade as $g) {
                if (! $productMatchesGrade($p['row'], $g['canonical'], $gradeTitleHints, $normalize)) {
                    return false;
                }
            }

            return true;
        }));
    }

    if ($taxSubline !== []) {
        $candidates = array_values(array_filter($candidates, static function (array $p) use ($taxSubline, $normalize): bool {
            foreach ($taxSubline as $s) {
                if ($s['canonical'] === 'ver_ka') {
                    $ok = str_contains($p['title_norm'], 'ver ka')
                        || str_contains($p['title_norm'], 'verka')
                        || str_contains($normalize($p['title']), 'ver.ka');
                    // also raw title
                    if (! $ok && (str_contains(mb_strtolower($p['title']), 'ver.ka') || str_contains(mb_strtolower($p['title']), 'ver ka'))) {
                        $ok = true;
                    }
                    if (! $ok) {
                        return false;
                    }
                }
            }

            return true;
        }));
    }

    $titles = array_map(static fn (array $p): string => $p['title'], $candidates);

    return [
        'count' => count($candidates),
        'titles' => $titles,
        'classification' => $classified,
        'notes' => $notes,
        'sample' => array_slice($titles, 0, 8),
    ];
};

// Expectations from manifest + conversation (+ order-swap cases)
$cases = [
    // conversation / order
    ['id' => 'nu', 'q' => 'nu', 'min' => 7, 'any' => ['Nu', 'NU', 'ν', 'RX-93'], 'absent' => ['Nuclear', 'Magnum'], 'type' => 'product'],
    ['id' => 'hinu', 'q' => 'hinu', 'min' => 2, 'any' => ['Hi-Nu', 'Hi-v', 'HI-NU', 'Hi Nu'], 'absent' => ['#32 RX-93 Nu'], 'type' => 'product'],
    ['id' => 'mk2', 'q' => 'mk2', 'min' => 8, 'any' => ['Mk', 'MK'], 'absent' => [], 'type' => 'product'],
    ['id' => 'zeta', 'q' => 'zeta', 'min' => 3, 'any' => ['Zeta', 'Lightning Z', 'Z Gundam', 'Z GUNDAM'], 'absent' => ['Mk-II', 'Hyaku'], 'type' => 'product'],
    ['id' => 'z-gundam', 'q' => 'z gundam', 'min' => 2, 'any' => ['Zeta', 'Lightning Z', 'Z Gundam', 'Z GUNDAM'], 'absent' => [], 'type' => 'product'],
    ['id' => 'lightning-z', 'q' => 'lightning z', 'min' => 1, 'any' => ['Lightning Z'], 'absent' => [], 'type' => 'product'],
    ['id' => 'gp01', 'q' => 'gp01', 'min' => 3, 'any' => ['GP01', 'GP-01', 'GP01F', 'GP-01FB'], 'absent' => [], 'type' => 'product'],
    ['id' => 'zephyranthes', 'q' => 'zephyranthes', 'min' => 1, 'any' => ['GP-01', 'GP01', 'Zephyr'], 'absent' => [], 'type' => 'product'],
    ['id' => 'nu-hg', 'q' => 'nu hg', 'min' => 1, 'any' => ['Nu', 'NU'], 'grade' => 'hg', 'absent' => [], 'type' => 'product'],
    ['id' => 'nu-sd', 'q' => 'nu sd', 'min' => 0, 'any' => ['Nu', 'NU', 'EX-STANDARD', 'SD'], 'grade' => 'sd', 'absent' => [], 'type' => 'product', 'allow_zero' => true],
    ['id' => 'hg-nu', 'q' => 'hg nu', 'min' => 1, 'any' => ['Nu', 'NU'], 'grade' => 'hg', 'absent' => [], 'type' => 'product'],
    ['id' => 'sd-nu', 'q' => 'sd nu', 'min' => 0, 'any' => ['Nu', 'NU'], 'grade' => 'sd', 'absent' => [], 'type' => 'product', 'allow_zero' => true],
    ['id' => 'mg-nu', 'q' => 'mg nu', 'min' => 1, 'any' => ['Nu', 'NU'], 'grade' => 'mg', 'absent' => [], 'type' => 'product'],
    // manifest product cases
    ['id' => 'mg-guncannon', 'q' => 'mg guncannon', 'min' => 1, 'any' => ['Guncannon', 'GUNCANNON'], 'grade' => 'mg', 'type' => 'product'],
    ['id' => 'hg-guncannon', 'q' => 'hg guncannon', 'min' => 1, 'any' => ['Guncannon', 'GUNCANNON'], 'grade' => 'hg', 'type' => 'product'],
    ['id' => 'god-gundam', 'q' => 'god gundam', 'min' => 1, 'any' => ['God', 'GOD', 'Burning', 'BURNING'], 'absent' => ['Nobell', 'Shining'], 'type' => 'product'],
    ['id' => 'burning-gundam', 'q' => 'burning gundam', 'min' => 1, 'any' => ['Burning', 'BURNING'], 'type' => 'product'],
    ['id' => 'kamiki-burning', 'q' => 'kamiki burning', 'min' => 1, 'any' => ['Kamiki', 'Burning'], 'type' => 'product'],
    ['id' => 'wing-gundam-zero', 'q' => 'wing gundam zero', 'min' => 1, 'any' => ['Wing', 'Zero'], 'type' => 'product'],
    ['id' => 'nu-gundam', 'q' => 'nu gundam', 'min' => 1, 'any' => ['Nu', 'RX-93'], 'type' => 'product'],
    ['id' => 'real-grade-nu', 'q' => 'real grade nu', 'min' => 1, 'any' => ['Nu', 'RX-93'], 'grade' => 'rg', 'type' => 'product'],
    ['id' => 'verka-nu', 'q' => 'verka nu', 'min' => 1, 'any' => ['Nu', 'Ver'], 'type' => 'product'],
    ['id' => 'mg-god-gundam', 'q' => 'mg god gundam', 'min' => 1, 'any' => ['God', 'Burning'], 'absent' => ['Nobell', 'Shining'], 'grade' => 'mg', 'type' => 'product'],
    ['id' => 'zaku', 'q' => 'zaku', 'min' => 18, 'any' => ['Zaku', 'ZAKU'], 'type' => 'product'],
    ['id' => 'nobell', 'q' => 'nobell', 'min' => 1, 'any' => ['Nobell', 'NOBELL'], 'absent' => ['Shining'], 'type' => 'product'],
    ['id' => 'vidar', 'q' => 'vidar', 'min' => 2, 'any' => ['Vidar', 'VIDAR'], 'type' => 'product'],
    ['id' => 'unicorn-gundam', 'q' => 'unicorn gundam', 'min' => 1, 'any' => ['Unicorn', 'RX-0'], 'type' => 'product'],
    ['id' => 'gundam-x', 'q' => 'gundam x', 'min' => 1, 'any' => ['Gundam X', 'GUNDAM X', 'Double X', 'DX'], 'type' => 'product'],
    // hop / brand / broad — draft is product matcher; mark separately
    ['id' => 'snaa', 'q' => 'snaa', 'type' => 'hop_or_brand', 'expect_note' => 'brand shelf hop today'],
    ['id' => '0083', 'q' => '0083', 'type' => 'hop_or_brand', 'expect_note' => 'series shelf hop today'],
    ['id' => 'stardust-memory', 'q' => 'stardust memory', 'type' => 'hop_or_brand', 'expect_note' => 'series shelf hop today'],
    ['id' => 'g-gundam', 'q' => 'g gundam', 'type' => 'hop_or_brand', 'expect_note' => 'franchise shelf hop today'],
    ['id' => 'real-grade', 'q' => 'real grade', 'type' => 'hop_or_brand', 'expect_note' => 'grade shelf hop today'],
    ['id' => 'mgex-shelf', 'q' => 'mgex', 'type' => 'hop_or_brand', 'expect_note' => 'grade shelf hop today (also product token possible)'],
    ['id' => '30mm', 'q' => '30mm', 'type' => 'hop_or_brand', 'expect_note' => 'line shelf hop today'],
    ['id' => 'gunpla', 'q' => 'gunpla', 'type' => 'hop_or_brand', 'expect_note' => 'broad allowlist today'],
    ['id' => 'stedi', 'q' => 'stedi', 'type' => 'hop_or_brand', 'expect_note' => 'T&S brand; outside MK synonym engine'],
    ['id' => 'panel-liner', 'q' => 'panel liner', 'type' => 'hop_or_brand', 'expect_note' => 'T&S phrase; outside MK synonym engine'],
];

$pass = 0;
$fail = 0;
$na = 0;

echo 'DRAFT STRATEGY SIMULATION (ERP catalog size='.count($catalog).')'.PHP_EOL;
echo str_repeat('=', 88).PHP_EOL;

foreach ($cases as $case) {
    $id = $case['id'];
    $q = $case['q'];
    $result = $runDraft($q);

    if (($case['type'] ?? '') === 'hop_or_brand') {
        $na++;
        $cls = [];
        foreach ($result['classification']['tokens'] as $t) {
            $cls[] = $t['raw'].':'.$t['category'];
        }
        echo "[N/A hop/brand] {$id} q=\"{$q}\" classify=[".implode(', ', $cls)."] count={$result['count']} — {$case['expect_note']}".PHP_EOL;

        continue;
    }

    $okMin = $result['count'] >= (int) ($case['min'] ?? 1) || (($case['allow_zero'] ?? false) && $result['count'] === 0 && (int) ($case['min'] ?? 0) === 0);
    // If allow_zero and min=0, we still want to check if SD nu exists - if min=0 it's exploratory
    if (($case['allow_zero'] ?? false) && (int) ($case['min'] ?? 0) === 0) {
        $okMin = true; // informational
    }

    $anyOk = true;
    if (! empty($case['any']) && $result['count'] > 0) {
        $blob = implode("\n", $result['titles']);
        $anyOk = false;
        foreach ($case['any'] as $needle) {
            if (stripos($blob, $needle) !== false) {
                $anyOk = true;
                break;
            }
        }
    } elseif (! empty($case['any']) && $result['count'] === 0 && (int) ($case['min'] ?? 1) > 0) {
        $anyOk = false;
    }

    $absentOk = true;
    if (! empty($case['absent']) && $result['count'] > 0) {
        $blob = implode("\n", $result['titles']);
        foreach ($case['absent'] as $bad) {
            if (stripos($blob, $bad) !== false) {
                $absentOk = false;
                break;
            }
        }
    }

    $gradeOk = true;
    if (! empty($case['grade']) && $result['count'] > 0) {
        foreach ($result['titles'] as $i => $title) {
            // find product
            $p = null;
            foreach ($catalog as $c) {
                if ($c['title'] === $title) {
                    $p = $c;
                    break;
                }
            }
            if ($p === null) {
                continue;
            }
            if (! $productMatchesGrade($p['row'], $case['grade'], $gradeTitleHints, $normalize)) {
                $gradeOk = false;
                break;
            }
        }
    }

    $ok = $okMin && $anyOk && $absentOk && $gradeOk;
    // informational zero-min cases: pass if ran; annotate
    if (($case['allow_zero'] ?? false) && (int) ($case['min'] ?? 0) === 0) {
        $ok = $absentOk && $gradeOk; // don't require hits
    }

    if ($ok) {
        $pass++;
        $status = 'PASS';
    } else {
        $fail++;
        $status = 'FAIL';
    }

    $cls = [];
    foreach ($result['classification']['tokens'] as $t) {
        $syn = count($t['synonyms']) > 1 ? '+'.(count($t['synonyms']) - 1).'syn' : '';
        $cls[] = $t['raw'].'→'.$t['category'].$syn;
    }

    echo "[{$status}] {$id} q=\"{$q}\" count={$result['count']} classify=[".implode(' | ', $cls).']'.PHP_EOL;
    if ($result['sample'] !== []) {
        echo '         sample: '.implode(' ;; ', array_slice($result['sample'], 0, 5)).PHP_EOL;
    }
    if (! $ok) {
        $reasons = [];
        if (! $okMin) {
            $reasons[] = 'min count';
        }
        if (! $anyOk) {
            $reasons[] = 'missing expected title text';
        }
        if (! $absentOk) {
            $reasons[] = 'forbidden noise present';
        }
        if (! $gradeOk) {
            $reasons[] = 'grade impurity';
        }
        echo '         fail: '.implode(', ', $reasons).PHP_EOL;
    }
    foreach ($result['notes'] as $note) {
        echo '         note: '.$note.PHP_EOL;
    }
}

echo str_repeat('=', 88).PHP_EOL;
echo "SUMMARY product-intent cases: pass={$pass} fail={$fail} | hop/brand N/A={$na}".PHP_EOL;
