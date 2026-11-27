<?php

declare(strict_types=1);

/**
 * Build config/storefront_search_ms_synonyms.php from nickname research + curated extras.
 */

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$research = file(storage_path('app/ms-nicknames-research.txt'), FILE_IGNORE_NEW_LINES) ?: [];
$parsed = [];
$current = null;
foreach ($research as $line) {
    if (preg_match('/^\s*\d+\.\s+(.+)$/u', $line, $m) === 1) {
        if ($current !== null) {
            $parsed[] = $current;
        }
        $current = ['canonical' => trim($m[1]), 'nicknames' => []];

        continue;
    }
    if ($current !== null && preg_match('/^\s+also:\s+(.+)$/u', $line, $m) === 1) {
        foreach (preg_split('/\s*\/\s*/u', $m[1]) ?: [] as $nick) {
            $nick = trim((string) $nick);
            if ($nick !== '') {
                $current['nicknames'][] = $nick;
            }
        }
    }
}
if ($current !== null) {
    $parsed[] = $current;
}

/** Extra title needles / query keys not always in the nickname “also:” line (orthography / Build variants). */
$extraByCanonicalNeedle = [
    'zeta gundam' => ['lightning z', 'lightning z gundam', 'z gundam', 'msz-006', 'msz006'],
    // FAZZ = Full Armor ZZ — same MS family as ZZ Gundam (zz query must recall FAZZ titles).
    'zz gundam' => ['double zeta', 'double z', 'msz-010', 'msz010', 'zz', 'fazz', 'fa-010a', 'fa010a', 'full armor zz'],
    'gp01 zephyranthes' => ['gp01', 'gp-01', 'gp 01', 'zephyranthes'],
    'gp01fb full burnern' => ['gp01fb', 'gp-01fb', 'full burnern', 'full vernian', 'fullburnern'],
    'nu gundam' => ['nu', 'ν gundam', 'νgundam', 'rx-93', 'rx93'],
    'hi-nu gundam' => ['hinu', 'hi-nu', 'hi nu', 'hi-v', 'hi v', 'rx-93-v2', 'rx93v2'],
    // God ↔ Burning (EN/JP same MS). Keys include bare god/burning; needles stay phrase-only.
    'god gundam' => ['god', 'burning', 'burning gundam', 'kami gundam'],
    'burning gundam' => ['god', 'god gundam', 'kami gundam'],
];

$blockedKeys = [
    'gundam', 'mode', 'destroy', 'destroy mode', 'ver', 'ka', 'custom', 'frame', 'kit',
    'mobile', 'suit', 'the', 'and', 'of', 'ms', 'set', 'type', 'full', 'armor', 'unit',
    'version', 'ver ka', 'verka', 'model', 'collection', 'family',
];

/** Short query keys that are safe catalog tokens (normally blocked when length < 3). */
$shortKeyAllowlist = [
    'zz',
];

$normalize = static function (string $phrase): string {
    $lower = mb_strtolower(trim($phrase));
    $lower = str_replace(['’', "'", 'ν'], ['', '', 'nu'], $lower);
    $lower = (string) preg_replace('/[^a-z0-9\s]/u', ' ', $lower);

    return trim((string) preg_replace('/\s+/u', ' ', $lower));
};

$compact = static function (string $phrase) use ($normalize): string {
    return (string) preg_replace('/[^a-z0-9]/u', '', $normalize($phrase));
};

$isBlocked = static function (string $key) use ($blockedKeys, $shortKeyAllowlist, $normalize): bool {
    $n = $normalize($key);
    if ($n === '' || in_array($n, $blockedKeys, true)) {
        return true;
    }
    if (in_array($n, $shortKeyAllowlist, true)) {
        return false;
    }
    // Extremely short single tokens are unsafe as query keys (except allowlist above).
    if (! str_contains($n, ' ') && strlen($compact = (string) preg_replace('/[^a-z0-9]/u', '', $n)) < 3) {
        return true;
    }

    return false;
};

$groups = [];
foreach ($parsed as $entry) {
    $forms = array_merge([$entry['canonical']], $entry['nicknames']);
    $canonNorm = $normalize($entry['canonical']);
    foreach ($extraByCanonicalNeedle as $needle => $extras) {
        if ($canonNorm === $normalize($needle) || str_contains($canonNorm, $normalize($needle))) {
            $forms = array_merge($forms, $extras);
        }
    }
    // Zeta special: canonical labels may be "Zeta Gundam" without matching key above exactly
    if (str_contains($canonNorm, 'zeta') && ! str_contains($canonNorm, 'zz') && ! str_contains($canonNorm, 'double')) {
        $forms = array_merge($forms, $extraByCanonicalNeedle['zeta gundam']);
    }

    $needles = [];
    $keys = [];
    foreach ($forms as $form) {
        $raw = (string) $form;
        $n = $normalize($raw);
        if ($n !== '') {
            $needles[$n] = true;
            if (! $isBlocked($n)) {
                $keys[$n] = true;
            }
        }
        $c = $compact($raw);
        $hadPunctOrDigit = preg_match('/[^a-zA-Z\s]/u', $raw) === 1 || preg_match('/\d/u', $raw) === 1;
        $isSingleNickname = $n !== '' && ! str_contains($n, ' ');
        // Never emit glued multi-word compacts (zgundam ⊂ blitzgundam / zzgundam).
        if (strlen($c) >= 3 && ($hadPunctOrDigit || $isSingleNickname)) {
            $needles[$c] = true;
            if (! $isBlocked($c)) {
                $keys[$c] = true;
            }
        }
    }
    $needleList = array_keys($needles);
    $keyList = array_keys($keys);
    if ($keyList === []) {
        continue;
    }

    $singles = array_values(array_filter(
        $keyList,
        static fn (string $k): bool => ! str_contains($k, ' ') && strlen((string) preg_replace('/[^a-z0-9]/u', '', $k)) >= 3
    ));
    // Prefer shortest alphabetic nickname (zeta not zetagundam; gp01 when that is all we have).
    $alpha = array_values(array_filter(
        $singles,
        static fn (string $k): bool => preg_match('/^[a-z]+$/u', $k) === 1
    ));
    usort($alpha, static fn (string $a, string $b): int => strlen($a) <=> strlen($b));
    $preferred = $alpha[0] ?? null;
    if ($preferred === null) {
        usort($singles, static fn (string $a, string $b): int => strlen($a) <=> strlen($b));
        $preferred = $singles[0] ?? $keyList[0];
    }

    $id = $compact($entry['canonical']);
    if ($id === '') {
        $id = 'ms_'.count($groups);
    }

    $groups[] = [
        'id' => $id,
        'preferred' => $preferred,
        'keys' => array_values($keyList),
        'needles' => array_values($needleList),
    ];
}

// Fold MS-family aliases into the primary group before key claiming (FAZZ ⊂ ZZ family).
$familyFoldInto = [
    'fazz' => 'zzgundam',
];
$byId = [];
foreach ($groups as $group) {
    $byId[$group['id']] = $group;
}
foreach ($familyFoldInto as $fromId => $intoId) {
    if (! isset($byId[$fromId], $byId[$intoId])) {
        continue;
    }
    $into = $byId[$intoId];
    $from = $byId[$fromId];
    $keptPreferred = $into['preferred'];
    $into['keys'] = array_values(array_unique(array_merge($into['keys'], $from['keys'])));
    $into['needles'] = array_values(array_unique(array_merge($into['needles'], $from['needles'])));
    unset($keptPreferred);
    // Primary suit token wins (zz query must not rewrite to fazz).
    if (in_array('zz', $into['keys'], true)) {
        $into['preferred'] = 'zz';
    }
    $byId[$intoId] = $into;
    unset($byId[$fromId]);
}
$groups = array_values($byId);

// Dedupe overlapping preferred collisions: keep first group that claimed a key.
$claimed = [];
$deduped = [];
foreach ($groups as $group) {
    $keys = [];
    foreach ($group['keys'] as $key) {
        if (isset($claimed[$key])) {
            continue;
        }
        $claimed[$key] = $group['id'];
        $keys[] = $key;
    }
    if ($keys === []) {
        continue;
    }
    if (! in_array($group['preferred'], $keys, true)) {
        $group['preferred'] = $keys[0];
    }
    $group['keys'] = $keys;
    $deduped[] = $group;
}

// Curated post-overrides (rebuild-safe). Keep needles phrase-safe where bare tokens are noisy.
$curatedById = [
    'godgundamburninggundam' => [
        'preferred' => 'god',
        'extra_keys' => ['god', 'burning', 'god gundam', 'burning gundam', 'kami gundam'],
        // Bare god/burning needles match "Burning Red" Beargguy noise.
        'needles_replace' => ['god gundam', 'burning gundam', 'gf13 017njii', 'gf13017njii', 'kami gundam'],
    ],
];
foreach ($deduped as $i => $group) {
    $id = $group['id'];
    if (! isset($curatedById[$id])) {
        continue;
    }
    $curated = $curatedById[$id];
    if (isset($curated['extra_keys'])) {
        $group['keys'] = array_values(array_unique(array_merge($group['keys'], $curated['extra_keys'])));
    }
    if (isset($curated['needles_replace'])) {
        $group['needles'] = array_values($curated['needles_replace']);
    }
    if (isset($curated['preferred']) && in_array($curated['preferred'], $group['keys'], true)) {
        $group['preferred'] = $curated['preferred'];
    }
    $deduped[$i] = $group;
}

$export = "<?php\n\ndeclare(strict_types=1);\n\n/**\n * Auto-generated by scripts/build-ms-synonym-catalog.php — do not hand-edit.\n * Curated overrides live in this script (God/Burning, ZZ/FAZZ fold).\n *\n * @return list<array{id: string, preferred: string, keys: list<string>, needles: list<string>}>\n */\nreturn ".var_export($deduped, true).";\n";

$out = config_path('storefront_search_ms_synonyms.php');
file_put_contents($out, $export);

echo 'Wrote '.$out.' groups='.count($deduped).PHP_EOL;

// Spot-check zeta + zz/fazz family
foreach ($deduped as $g) {
    if (in_array('zeta', $g['keys'], true) || $g['preferred'] === 'zeta') {
        echo 'ZETA_GROUP preferred='.$g['preferred'].' keys='.implode(',', array_slice($g['keys'], 0, 12)).' needles_has_zg='.(in_array('z gundam', $g['needles'], true) ? '1' : '0').' lightning='.(in_array('lightning z', $g['needles'], true) ? '1' : '0').PHP_EOL;
    }
    if ($g['id'] === 'zzgundam' || in_array('zz', $g['keys'], true) || in_array('fazz', $g['keys'], true)) {
        echo 'ZZ_GROUP id='.$g['id'].' preferred='.$g['preferred']
            .' has_zz='.(in_array('zz', $g['keys'], true) ? '1' : '0')
            .' has_fazz_key='.(in_array('fazz', $g['keys'], true) ? '1' : '0')
            .' has_fazz_needle='.(in_array('fazz', $g['needles'], true) ? '1' : '0')
            .PHP_EOL;
    }
}
