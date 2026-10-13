<?php

declare(strict_types=1);

require __DIR__.'/mk-batch1-collection-seo-data.php';

/** @var list<array{handle: string, h1: string}> */
$rows = [
    ['handle' => 'entry-grade-eg', 'h1' => 'Entry Grade'],
    ['handle' => 'high-grade-hg', 'h1' => 'High Grade (HG)'],
    ['handle' => 'real-grade-rg', 'h1' => 'Real Grade (RG)'],
    ['handle' => 'master-grade-mg', 'h1' => 'Master Grade (MG)'],
    ['handle' => 'perfect-grade-pg', 'h1' => 'Perfect Grade (PG)'],
    ['handle' => 'sd-gundam', 'h1' => 'SD Gundam'],
    ['handle' => 'gundam-universal-century', 'h1' => 'Gundam Universal Century'],
    ['handle' => 'gundam-seed', 'h1' => 'Gundam SEED'],
    ['handle' => 'gundam-wing', 'h1' => 'Gundam Wing'],
    ['handle' => 'gundam-00', 'h1' => 'Gundam 00'],
    ['handle' => 'gundam-witch-from-mercury', 'h1' => 'Gundam The Witch from Mercury'],
    ['handle' => '30-minutes-missions', 'h1' => '30 Minutes Missions'],
    ['handle' => '30-minutes-sisters', 'h1' => '30 Minutes Sisters'],
    ['handle' => 'pokemon', 'h1' => 'Pokémon'],
    ['handle' => 'evangelion', 'h1' => 'Evangelion'],
];

$approvedByHandle = [];
foreach (mk_batch1_collection_seo_approved() as $a) {
    $approvedByHandle[$a['handle']] = $a;
}

function normalize_seo_string(string $s): string
{
    $s = html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $s = str_replace("\u{2014}", '-', $s);
    $s = preg_replace('/\s+/u', ' ', $s) ?? $s;

    return trim($s);
}

function fetch_html(string $url): string
{
    $ctx = stream_context_create([
        'http' => [
            'timeout' => 30,
            'header' => "User-Agent: OPV-Batch1-SEO-Verify\r\n",
        ],
    ]);
    $html = file_get_contents($url, false, $ctx);
    if (! is_string($html)) {
        throw new RuntimeException('Fetch failed: '.$url);
    }

    return $html;
}

function first_match(string $html, string $pattern): ?string
{
    if (preg_match($pattern, $html, $m) !== 1) {
        return null;
    }

    return $m[1];
}

$results = [];
$fail = 0;

foreach ($rows as $row) {
    $handle = $row['handle'];
    $exp = $approvedByHandle[$handle];
    $url = 'https://operationvstudio.com/collections/'.$handle;
    $html = fetch_html($url);

    $title = first_match($html, '/<title(?![^>]*\bid=)[^>]*>\s*(.*?)\s*<\/title>/is');
    $meta = first_match($html, '/<meta\s+name="description"\s+content="([^"]*)"/i');
    $canonical = first_match($html, '/<link\s+rel="canonical"\s+href="([^"]*)"/i');
    $h1s = [];
    if (preg_match_all('/<h1[^>]*>(.*?)<\/h1>/is', $html, $hm) > 0) {
        foreach ($hm[1] as $frag) {
            $t = trim(preg_replace('/<[^>]+>/', '', $frag) ?? '');
            if ($t !== '') {
                $h1s[] = html_entity_decode($t, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
        }
    }

    $titleOk = $title !== null && normalize_seo_string($title) === normalize_seo_string($exp['seoTitle']);
    $metaOk = $meta !== null && normalize_seo_string($meta) === normalize_seo_string($exp['seoDescription']);
    $canonicalExpected = 'https://operationvstudio.com/collections/'.$handle;
    $canonicalOk = $canonical === $canonicalExpected;
    $indexable = ! preg_match('/noindex/i', $html);
    $h1Ok = count($h1s) === 1 && $h1s[0] === $row['h1'];
    $gridOk = (bool) preg_match('/product-grid|card-wrapper|collection/i', $html);
    $pass = $titleOk && $metaOk && $canonicalOk && $indexable && $h1Ok && $gridOk;

    if (! $pass) {
        $fail++;
    }

    $results[] = [
        'handle' => $handle,
        'seoTitleMatch' => $titleOk ? 'YES' : 'NO',
        'metaDescriptionMatch' => $metaOk ? 'YES' : 'NO',
        'http' => '200',
        'canonical' => $canonicalOk ? 'SELF' : ($canonical ?? 'MISSING'),
        'indexable' => $indexable ? 'YES' : 'NO',
        'h1Count' => count($h1s),
        'h1Changed' => $h1Ok ? 'NO' : 'YES',
        'productGrid' => $gridOk ? 'PASS' : 'FAIL',
        'passFail' => $pass ? 'PASS' : 'FAIL',
    ];

    usleep(400000);
}

$filteredUrl = 'https://operationvstudio.com/collections/high-grade-hg?ovs_mk_series=gundam_wing';
$filteredHtml = fetch_html($filteredUrl);
$expHg = $approvedByHandle['high-grade-hg'];
$fTitle = first_match($filteredHtml, '/<title(?![^>]*\bid=)[^>]*>\s*(.*?)\s*<\/title>/is');
$fMeta = first_match($filteredHtml, '/<meta\s+name="description"\s+content="([^"]*)"/i');
$fCanonical = first_match($filteredHtml, '/<link\s+rel="canonical"\s+href="([^"]*)"/i');
$filteredPass = normalize_seo_string((string) $fTitle) === normalize_seo_string($expHg['seoTitle'])
    && normalize_seo_string((string) $fMeta) === normalize_seo_string($expHg['seoDescription'])
    && $fCanonical === 'https://operationvstudio.com/collections/high-grade-hg';

echo json_encode(['collections' => $results, 'filteredHgCanonical' => $filteredPass ? 'PASS' : 'FAIL'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)."\n";
exit($fail > 0 || ! $filteredPass ? 1 : 0);
