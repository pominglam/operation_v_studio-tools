<?php

declare(strict_types=1);

/**
 * Re-analysis of draft search strategy with operator clarifications (read-only).
 *
 * New assumptions vs v1:
 * - Hyphen "-" is a word break (treated as space) in query + title normalize
 * - God Gundam ↔ Burning Gundam are the same MS (EN/JP) — force synonym group
 * - Hi-Nu ≠ Nu — hinu must NOT surface plain Nu kits (different MS)
 * - Keroro Mk2 noise is tolerable
 * - IF product match count = 0 AND query classifies to a taxonomy/brand value
 *   (or synonym) → redirect to that shelf page (hop cases now in-scope)
 */

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Support\Storefront\StorefrontSearchMsSynonymCatalog;
use Illuminate\Support\Facades\DB;

$normalize = static function (string $s): string {
    $s = mb_strtolower(trim($s));
    $s = str_replace(['’', "'", 'ν', '-'], ['', '', 'nu', ' '], $s);
    $s = (string) preg_replace('/[^a-z0-9\s]/u', ' ', $s);

    return trim((string) preg_replace('/\s+/u', ' ', $s));
};

$compact = static function (string $s) use ($normalize): string {
    return (string) preg_replace('/[^a-z0-9]/u', '', $normalize($s));
};

/** Forced MS synonym groups (operator: same suit, EN/JP names) */
$forcedMsGroups = [
    'god_burning' => ['god', 'burning', 'god gundam', 'burning gundam'],
];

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
    'ver_ka' => ['verka', 'ver ka', 'ver.ka'],
];

$taxonomyLine = [
    '30mm' => ['30mm', '30 mm', '30 minutes', '30 minutes missions'],
];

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
    'panel liner' => ['kind' => 'ts_phrase', 'canonical' => 'panel_liner'],
    'g gundam' => ['kind' => 'series_hop', 'canonical' => 'g_gundam'],
];

/** Operator clarification: Hi-Nu ≠ Nu — drop plain-Nu needles from Hi-Nu expansions */
$stripNuFromHinu = static function (array $needles): array {
    $drop = ['nu', 'nu gundam', 'nugundam', 'rx 93', 'rx93'];

    return array_values(array_filter(
        $needles,
        static fn (string $n): bool => ! in_array(mb_strtolower($n), $drop, true)
    ));
};

$isHinuFamilyToken = static function (string $part) use ($normalize): bool {
    $p = $normalize($part);

    return in_array($p, ['hinu', 'hi nu', 'hi-nu', 'hiv', 'hi v'], true);
};

$classifyQuery = static function (string $query) use ($normalize, $taxonomyPhrases, $taxonomyGrade, $taxonomySubline, $taxonomyLine, $forcedMsGroups, $stripNuFromHinu, $isHinuFamilyToken): array {
    $n = $normalize($query);
    $tokens = [];

    foreach ($taxonomyPhrases as $phrase => $meta) {
        if ($n === $phrase || str_contains(' '.$n.' ', ' '.$phrase.' ')) {
            $kind = $meta['kind'];
            $cat = match ($kind) {
                'series_hop' => 'taxonomy_series_hop',
                'ts_phrase' => 'taxonomy_or_brand',
                default => 'taxonomy_'.$kind,
            };
            $tokens[] = [
                'raw' => $phrase,
                'category' => $cat,
                'canonical' => $meta['canonical'],
                'synonyms' => [$phrase, $meta['canonical']],
            ];
            $n = trim(str_replace($phrase, ' ', $n));
            $n = trim((string) preg_replace('/\s+/u', ' ', $n));
        }
    }

    // MS synonym phrases before word-split (e.g. "z gundam" after hyphen→space)
    $msPhrases = ['z gundam', 'zeta gundam', 'lightning z', 'god gundam', 'burning gundam', 'hi nu', 'hi v'];
    usort($msPhrases, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));
    foreach ($msPhrases as $phrase) {
        if ($n === $phrase || str_contains(' '.$n.' ', ' '.$phrase.' ')) {
            $needles = StorefrontSearchMsSynonymCatalog::titleNeedlesForToken($phrase);
            if ($needles === []) {
                $needles = [$phrase];
            }
            if ($isHinuFamilyToken($phrase)) {
                $needles = $stripNuFromHinu($needles);
            }
            foreach ($forcedMsGroups as $group) {
                foreach ($group as $g) {
                    if ($phrase === $g || str_contains($phrase, explode(' ', $g)[0] ?? '')) {
                        // merge if phrase overlaps group
                    }
                }
                if (in_array($phrase, $group, true) || ($phrase === 'god gundam' || $phrase === 'burning gundam')) {
                    foreach ($group as $g) {
                        if (! in_array($g, $needles, true)) {
                            $needles[] = $g;
                        }
                    }
                }
            }
            $tokens[] = [
                'raw' => $phrase,
                'category' => 'product_name',
                'canonical' => $phrase,
                'synonyms' => array_values(array_unique($needles)),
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
        if ($cat === 'product_name' && in_array($part, ['0083', '0080', 'wfm', 'cca', 'ibo'], true)) {
            $cat = 'taxonomy_series_hop';
            $canonical = $part;
            $synonyms = [$part];
        }
        if ($cat === 'product_name' && in_array($part, ['snaa', 'stedi', 'gunpla'], true)) {
            $cat = 'taxonomy_or_brand';
            $canonical = $part;
            $synonyms = [$part];
        }

        if ($cat === 'product_name') {
            $needles = StorefrontSearchMsSynonymCatalog::titleNeedlesForToken($part);
            foreach ($needles as $needle) {
                if (! in_array($needle, $synonyms, true)) {
                    $synonyms[] = $needle;
                }
            }
            if ($isHinuFamilyToken($part)) {
                $synonyms = $stripNuFromHinu($synonyms);
            }
            foreach ($forcedMsGroups as $group) {
                $hit = false;
                foreach ($group as $g) {
                    if ($part === $g || in_array($g, $synonyms, true)) {
                        $hit = true;
                        break;
                    }
                }
                if ($hit) {
                    foreach ($group as $g) {
                        if (! in_array($g, $synonyms, true)) {
                            $synonyms[] = $g;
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

$productMatchesNameGroup = static function (string $titleNorm, string $titleCompact, array $synonyms) use ($normalize): bool {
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
        if ($s === 'nu') {
            // Plain Nu — do NOT treat Hi-Nu compact as nu (different MS)
            if (preg_match('/\bnu\b/u', $titleNorm) === 1 && preg_match('/\bhi\s*nu\b/u', $titleNorm) !== 1) {
                return true;
            }
            if (str_contains($titleCompact, 'nugundam') && ! str_contains($titleCompact, 'hinu') && ! str_contains($titleCompact, 'hiv')) {
                return true;
            }
            // rx-93 without hi-v / hi-nu still Nu family for bare "nu"
            if (str_contains($titleCompact, 'rx93') && ! str_contains($titleCompact, 'hinu') && ! str_contains($titleCompact, 'hiv') && ! str_contains($titleCompact, 'rx93v2') && ! str_contains($titleCompact, 'rx93nu2')) {
                return true;
            }

            continue;
        }
        if ($s === 'hinu' || $s === 'hi nu' || $s === 'hiv' || $s === 'hi v') {
            if (str_contains($titleCompact, 'hinu') || preg_match('/\bhi\s*nu\b/u', $titleNorm) === 1 || preg_match('/\bhi\s*v\b/u', $titleNorm) === 1 || str_contains($titleCompact, 'rx93v2') || str_contains($titleCompact, 'rx93nu2')) {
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
        if ($s === 'z') {
            // bare "z" as word — not substring of zeta alone without word break
            if (preg_match('/\bz\b/u', $titleNorm) === 1) {
                return true;
            }

            continue;
        }
        if (preg_match('/\b'.preg_quote($s, '/').'\b/u', $titleNorm) === 1) {
            return true;
        }
        if (strlen($s) >= 3 && str_contains($titleCompact, (string) preg_replace('/\s+/u', '', $s))) {
            return true;
        }
    }

    return false;
};

$productMatchesTaxonomy = static function (array $product, array $token) use ($normalize): bool {
    $cat = $token['category'];
    $canon = $token['canonical'];
    $grade = $normalize((string) ($product['grade'] ?? ''));
    $titleNorm = $normalize((string) $product['description']);

    if ($cat === 'taxonomy_grade') {
        if ($grade !== '') {
            if ($canon === 'hg' && in_array($grade, ['hg', 'hguc', 'hgbf'], true)) {
                return true;
            }
            if ($grade === $canon) {
                return true;
            }
        }
        foreach ($token['synonyms'] as $syn) {
            $s = $normalize($syn);
            if ($s !== '' && preg_match('/\b'.preg_quote($s, '/').'\b/u', $titleNorm) === 1) {
                return true;
            }
        }

        return false;
    }
    if ($cat === 'taxonomy_subline') {
        foreach (['ver ka', 'verka'] as $hint) {
            if (str_contains($titleNorm, $normalize($hint))) {
                return true;
            }
        }

        return false;
    }
    if ($cat === 'taxonomy_line') {
        return str_contains($titleNorm, '30mm') || str_contains($titleNorm, '30 minutes');
    }

    return true;
};

$rows = DB::table('products')
    ->select(['sku', 'description', 'grade', 'series'])
    ->whereNotNull('description')
    ->where('description', '!=', '')
    ->whereNull('archived_at')
    ->get();

$catalog = [];
foreach ($rows as $row) {
    $catalog[] = [
        'sku' => (string) $row->sku,
        'description' => (string) $row->description,
        'grade' => $row->grade,
        'series' => $row->series,
    ];
}

$runQuery = static function (string $query) use ($classifyQuery, $catalog, $normalize, $compact, $productMatchesNameGroup, $productMatchesTaxonomy): array {
    $classified = $classifyQuery($query);
    $nameTokens = [];
    $taxTokens = [];
    $hopTokens = [];
    foreach ($classified['tokens'] as $t) {
        if ($t['category'] === 'product_name') {
            $nameTokens[] = $t;
        } elseif (in_array($t['category'], ['taxonomy_series_hop', 'taxonomy_or_brand'], true)) {
            $hopTokens[] = $t;
        } else {
            $taxTokens[] = $t;
        }
    }

    $matches = [];
    // Hop/brand-only queries never product-match in this draft — fall through to redirect.
    $hopOnly = $hopTokens !== [] && $nameTokens === [] && $taxTokens === [];
    if (! $hopOnly) {
        foreach ($catalog as $p) {
            $titleNorm = $normalize($p['description']);
            $titleCompact = $compact($p['description']);
            $ok = true;
            // Name groups required when present; if none, all titles pass name stage
            foreach ($nameTokens as $nt) {
                if (! $productMatchesNameGroup($titleNorm, $titleCompact, $nt['synonyms'])) {
                    $ok = false;
                    break;
                }
            }
            if (! $ok) {
                continue;
            }
            foreach ($taxTokens as $tt) {
                if (! $productMatchesTaxonomy($p, $tt)) {
                    $ok = false;
                    break;
                }
            }
            // series/brand hop tokens do not widen product recall; they only enable redirect on empty
            if ($ok) {
                $matches[] = $p;
            }
        }
    }

    $redirect = null;
    $hasTaxonomySignal = $hopTokens !== [] || $taxTokens !== [];
    if (count($matches) === 0 && $hasTaxonomySignal) {
        $redirectToken = $hopTokens[0] ?? $taxTokens[0];
        $redirect = $redirectToken['canonical'] ?? $redirectToken['raw'];
    }

    return [
        'tokens' => $classified['tokens'],
        'matches' => $matches,
        'count' => count($matches),
        'redirect' => $redirect,
    ];
};

$cases = [
    ['id' => 'nu', 'q' => 'nu', 'min' => 7, 'any' => ['Nu', 'NU', 'ν', 'RX-93'], 'absent' => ['Nuclear', 'Magnum'], 'type' => 'product'],
    // Operator: Hi-Nu ≠ Nu — plain Nu must NOT appear
    ['id' => 'hinu', 'q' => 'hinu', 'min' => 2, 'any' => ['Hi-Nu', 'Hi-v', 'HI-NU', 'Hi Nu'], 'absent' => ['#86 Nu Gundam', '#32 RX-93 Nu'], 'type' => 'product'],
    ['id' => 'mk2', 'q' => 'mk2', 'min' => 8, 'any' => ['Mk', 'MK'], 'absent' => [], 'type' => 'product', 'note' => 'Keroro Mk2 noise tolerable'],
    ['id' => 'zeta', 'q' => 'zeta', 'min' => 3, 'any' => ['Zeta', 'Lightning Z', 'Z Gundam', 'Z GUNDAM'], 'absent' => ['Mk-II', 'Hyaku'], 'type' => 'product'],
    ['id' => 'z-gundam', 'q' => 'z gundam', 'min' => 2, 'any' => ['Zeta', 'Lightning Z', 'Z Gundam', 'Z GUNDAM'], 'absent' => [], 'type' => 'product'],
    ['id' => 'z-gundam-hyphen', 'q' => 'z-gundam', 'min' => 2, 'any' => ['Zeta', 'Lightning Z', 'Z Gundam', 'Z GUNDAM'], 'absent' => [], 'type' => 'product'],
    ['id' => 'lightning-z', 'q' => 'lightning z', 'min' => 1, 'any' => ['Lightning Z'], 'absent' => [], 'type' => 'product'],
    ['id' => 'gp01', 'q' => 'gp01', 'min' => 3, 'any' => ['GP01', 'GP-01', 'GP01F', 'GP-01FB'], 'absent' => [], 'type' => 'product'],
    ['id' => 'zephyranthes', 'q' => 'zephyranthes', 'min' => 3, 'any' => ['GP-01', 'GP01', 'Zephyr'], 'absent' => [], 'type' => 'product'],
    ['id' => 'nu-hg', 'q' => 'nu hg', 'min' => 1, 'any' => ['Nu', 'NU'], 'grade' => 'hg', 'type' => 'product'],
    ['id' => 'nu-sd', 'q' => 'nu sd', 'min' => 0, 'any' => ['Nu', 'NU', 'EX-STANDARD', 'SD'], 'grade' => 'sd', 'type' => 'product', 'allow_zero' => true],
    ['id' => 'hg-nu', 'q' => 'hg nu', 'min' => 1, 'any' => ['Nu', 'NU'], 'grade' => 'hg', 'type' => 'product'],
    ['id' => 'sd-nu', 'q' => 'sd nu', 'min' => 0, 'any' => ['Nu', 'NU'], 'grade' => 'sd', 'type' => 'product', 'allow_zero' => true],
    ['id' => 'mg-nu', 'q' => 'mg nu', 'min' => 1, 'any' => ['Nu', 'NU'], 'grade' => 'mg', 'type' => 'product'],
    ['id' => 'mg-guncannon', 'q' => 'mg guncannon', 'min' => 1, 'any' => ['Guncannon', 'GUNCANNON'], 'grade' => 'mg', 'type' => 'product'],
    ['id' => 'hg-guncannon', 'q' => 'hg guncannon', 'min' => 1, 'any' => ['Guncannon', 'GUNCANNON'], 'grade' => 'hg', 'type' => 'product'],
    ['id' => 'god-gundam', 'q' => 'god gundam', 'min' => 1, 'any' => ['God', 'GOD', 'Burning', 'BURNING'], 'absent' => ['Nobell', 'Shining'], 'type' => 'product'],
    ['id' => 'burning-gundam', 'q' => 'burning gundam', 'min' => 1, 'any' => ['Burning', 'BURNING', 'God', 'GOD'], 'type' => 'product'],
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
    // Hop / brand — redirect when zero product hits
    // Redirect rule: zero product hits + taxonomy/brand signal → shelf redirect.
    // Pure grade/line with title hits may return products instead (still valid under the IF).
    ['id' => 'snaa', 'q' => 'snaa', 'type' => 'redirect', 'expect_redirect' => 'snaa'],
    ['id' => '0083', 'q' => '0083', 'type' => 'redirect', 'expect_redirect' => '0083'],
    ['id' => 'stardust-memory', 'q' => 'stardust memory', 'type' => 'redirect', 'expect_redirect' => '0083'],
    ['id' => 'g-gundam', 'q' => 'g gundam', 'type' => 'redirect', 'expect_redirect' => 'g_gundam'],
    ['id' => 'real-grade', 'q' => 'real grade', 'type' => 'redirect_or_products', 'expect_redirect' => 'rg'],
    ['id' => 'mgex-shelf', 'q' => 'mgex', 'type' => 'redirect_or_products', 'expect_redirect' => 'mgex'],
    ['id' => '30mm', 'q' => '30mm', 'type' => 'redirect_or_products', 'expect_redirect' => '30mm'],
    ['id' => 'gunpla', 'q' => 'gunpla', 'type' => 'redirect', 'expect_redirect' => 'gunpla'],
    ['id' => 'stedi', 'q' => 'stedi', 'type' => 'redirect', 'expect_redirect' => 'stedi'],
    ['id' => 'panel-liner', 'q' => 'panel liner', 'type' => 'redirect', 'expect_redirect' => 'panel_liner'],
];

$pass = 0;
$fail = 0;
$soft = 0;

echo 'DRAFT STRATEGY SIMULATION v2 (clarifications; catalog='.count($catalog).')'.PHP_EOL;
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
    $classifyStr = implode(' | ', $cls);
    $titles = array_map(static fn ($p) => $p['description'], $result['matches']);
    $sample = implode(' ;; ', array_slice($titles, 0, 5));

    if (($case['type'] ?? '') === 'redirect' || ($case['type'] ?? '') === 'redirect_or_products') {
        $redir = $result['redirect'];
        $expect = $case['expect_redirect'] ?? '';
        $ok = false;
        if ($result['count'] > 0 && ($case['type'] ?? '') === 'redirect_or_products') {
            $ok = true;
            $msg = "products={$result['count']} (no redirect needed)";
        } elseif ($redir !== null && ($expect === '' || $redir === $expect || str_contains((string) $redir, $expect))) {
            $ok = true;
            $msg = "redirect→{$redir} (products=0)";
        } elseif ($result['count'] === 0 && $redir === null) {
            $ok = false;
            $msg = 'no products AND no redirect';
        } else {
            $ok = false;
            $msg = "products={$result['count']} redirect=".($redir ?? 'null')." expect={$expect}";
        }
        if ($ok) {
            $pass++;
            echo "[PASS] {$id} q=\"{$q}\" {$msg} classify=[{$classifyStr}]".PHP_EOL;
        } else {
            $fail++;
            echo "[FAIL] {$id} q=\"{$q}\" {$msg} classify=[{$classifyStr}]".PHP_EOL;
            if ($sample !== '') {
                echo "         sample: {$sample}".PHP_EOL;
            }
        }

        continue;
    }

    $reasons = [];
    $min = (int) ($case['min'] ?? 0);
    $allowZero = (bool) ($case['allow_zero'] ?? false);
    if (! $allowZero && $result['count'] < $min) {
        $reasons[] = "min count (got {$result['count']} need {$min})";
    }
    foreach ($case['any'] ?? [] as $needle) {
        $found = false;
        foreach ($titles as $t) {
            if (stripos($t, $needle) !== false) {
                $found = true;
                break;
            }
        }
        if ($found) {
            // at least one any-needle is enough overall — collect later
        }
    }
    if (! empty($case['any'])) {
        $anyHit = false;
        foreach ($case['any'] as $needle) {
            foreach ($titles as $t) {
                if (stripos($t, $needle) !== false) {
                    $anyHit = true;
                    break 2;
                }
            }
        }
        if (! $anyHit && $result['count'] > 0) {
            $reasons[] = 'missing expected title text';
        }
        if (! $anyHit && $result['count'] === 0 && ! $allowZero) {
            $reasons[] = 'missing expected title text';
        }
    }
    foreach ($case['absent'] ?? [] as $bad) {
        foreach ($titles as $t) {
            if (stripos($t, $bad) !== false) {
                $reasons[] = "forbidden noise present ({$bad})";
                break;
            }
        }
    }

    if ($reasons === []) {
        $pass++;
        $note = isset($case['note']) ? ' — '.$case['note'] : '';
        echo "[PASS] {$id} q=\"{$q}\" count={$result['count']} classify=[{$classifyStr}]{$note}".PHP_EOL;
        echo "         sample: {$sample}".PHP_EOL;
    } else {
        $fail++;
        echo "[FAIL] {$id} q=\"{$q}\" count={$result['count']} classify=[{$classifyStr}]".PHP_EOL;
        echo '         fail: '.implode(', ', $reasons).PHP_EOL;
        if ($sample !== '') {
            echo "         sample: {$sample}".PHP_EOL;
        }
    }
}

echo str_repeat('=', 88).PHP_EOL;
echo "SUMMARY v2: pass={$pass} fail={$fail}".PHP_EOL;
