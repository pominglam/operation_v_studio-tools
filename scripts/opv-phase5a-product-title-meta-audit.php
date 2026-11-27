<?php

declare(strict_types=1);

use App\Contracts\Shopify\ShopifyAdminGraphQlClientInterface;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

const PRODUCTS_QUERY = <<<'GQL'
query Phase5aProducts($cursor: String) {
  products(first: 100, after: $cursor, query: "status:active") {
    pageInfo {
      hasNextPage
      endCursor
    }
    nodes {
      id
      handle
      title
      descriptionHtml
      tags
      status
      seo {
        title
        description
      }
      variants(first: 5) {
        nodes {
          sku
          inventoryQuantity
        }
      }
    }
  }
}
GQL;

/** @var ShopifyAdminGraphQlClientInterface $client */
$client = $app->make(ShopifyAdminGraphQlClientInterface::class);

$cursor = null;
$nodes = [];
do {
    $response = $client->query(PRODUCTS_QUERY, ['cursor' => $cursor]);
    $connection = $response['data']['products'] ?? null;
    if (! is_array($connection)) {
        fwrite(STDERR, "GraphQL products connection missing\n");
        exit(1);
    }
    foreach ($connection['nodes'] ?? [] as $node) {
        if (is_array($node)) {
            $nodes[] = $node;
        }
    }
    $pageInfo = $connection['pageInfo'] ?? [];
    $cursor = ($pageInfo['hasNextPage'] ?? false) ? ($pageInfo['endCursor'] ?? null) : null;
} while ($cursor !== null);

$erpBySku = DB::table('products')
    ->select([
        'sku',
        'description',
        'department',
        'manufacturer',
        'franchise',
        'grade',
        'scale',
        'product_line',
    ])
    ->get()
    ->keyBy(fn ($row) => (string) $row->sku);

$preorderSkus = DB::table('store_preorders as sp')
    ->join('products as p', 'p.id', '=', 'sp.product_id')
    ->where('sp.status', 'open')
    ->pluck('p.sku')
    ->map(fn ($s) => (string) $s)
    ->flip();

$shopSuffix = ' – Operation V Studio';
$shopSuffixAlt = ' - Operation V Studio';

function classifySegment(array $tags, ?object $erp): string
{
    $tagStr = implode(',', $tags);
    if ($erp !== null) {
        $dept = strtolower((string) ($erp->department ?? ''));
        if (str_contains($dept, 'tool') || str_contains($dept, 'suppl') || str_contains($dept, 'workshop')) {
            return 'tools_supplies';
        }
        if (str_contains($dept, 'misc')) {
            return 'misc';
        }
    }
    if (str_contains($tagStr, 'ts:dept')) {
        return 'tools_supplies';
    }
    if (str_contains($tagStr, 'mk:grade:hg') || ($erp && strtolower((string) $erp->grade) === 'hg')) {
        return 'hg';
    }
    if (str_contains($tagStr, 'mk:grade:rg') || ($erp && strtolower((string) $erp->grade) === 'rg')) {
        return 'rg';
    }
    if (str_contains($tagStr, 'mk:grade:mg') || ($erp && strtolower((string) $erp->grade) === 'mg')) {
        return 'mg';
    }
    if (str_contains($tagStr, 'mk:grade:pg')) {
        return 'pg';
    }
    if (str_contains($tagStr, 'mk:grade:sd')) {
        return 'sd';
    }
    if (str_contains($tagStr, 'mk:grade:eg')) {
        return 'eg';
    }
    if (str_contains($tagStr, 'mk:grade:30mm') || str_contains($tagStr, 'mk:line:30mm')) {
        return '30mm';
    }
    if (str_contains($tagStr, 'mk:grade:30ms')) {
        return '30ms';
    }
    if (str_contains($tagStr, 'mk:grade:pokemon')) {
        return 'pokemon';
    }
    if (str_contains($tagStr, 'mk:series:evangelion') || str_contains($tagStr, 'evangelion')) {
        return 'evangelion';
    }
    if (str_contains($tagStr, 'mk:grade:kotobukiya')) {
        return 'kotobukiya';
    }
    if (str_contains($tagStr, 'mk:line:moderoid') || str_contains($tagStr, 'mk:grade:good_smile')) {
        return 'moderoid_goodsmile';
    }
    if (str_contains($tagStr, 'mk:line:snaa')) {
        return 'snaa_third_party';
    }
    if (str_contains($tagStr, 'mk:dept:model-kits') || ($erp && str_contains(strtolower((string) $erp->department), 'model'))) {
        return 'gunpla_bandai_other';
    }

    return 'unclassified';
}

function titleIssues(string $title): array
{
    $issues = [];
    $letters = preg_replace('/[^A-Za-z]/', '', $title) ?? '';
    if ($letters !== '' && strtoupper($letters) === $letters && strlen($letters) >= 8) {
        $issues[] = 'all_caps';
    }
    $words = preg_split('/\s+/', trim($title)) ?: [];
    $lower = array_map('strtolower', $words);
    if (count($lower) !== count(array_unique($lower))) {
        $issues[] = 'duplicate_words';
    }
    if (strlen($title) > 85) {
        $issues[] = 'excessive_length';
    }
    if (strlen(trim($title)) < 12) {
        $issues[] = 'too_short';
    }
    if (preg_match('/\(\s*PO\s*\)/i', $title)) {
        $issues[] = 'preorder_suffix_po';
    }
    if (preg_match('/[#＃]\s*\d+/u', $title)) {
        $issues[] = 'model_number_noise';
    }
    if (preg_match('/\bGUNDAM\b.*\bGUNDAM\b/i', $title)) {
        $issues[] = 'franchise_repeated';
    }
    if (preg_match('/\bBandai\b.*\bBandai\b/i', $title)) {
        $issues[] = 'manufacturer_repeated';
    }
    if (! preg_match('/\b(HG|RG|MG|PG|EG|SD|1\/\d+|30MM|30MS|MODEROID|SNAA|Pokémon|Pokemon)\b/i', $title) && preg_match('/\b(GUNDAM|Gundam)\b/i', $title)) {
        $issues[] = 'grade_scale_unclear';
    }
    if (preg_match('/[^\p{L}\p{N}\p{P}\p{Zs}]/u', $title)) {
        $issues[] = 'unusual_punctuation_or_script';
    }
    if (preg_match('/\s{2,}/', $title)) {
        $issues[] = 'extra_whitespace';
    }

    return $issues;
}

function normalizeTitleKey(string $title): string
{
    $t = strtolower($title);
    $t = preg_replace('/[^a-z0-9]+/', ' ', $t) ?? $t;
    $t = preg_replace('/\s+/', ' ', trim($t)) ?? $t;

    return $t;
}

function renderedPageTitle(string $productTitle, ?string $seoTitle): string
{
    $base = ($seoTitle !== null && trim($seoTitle) !== '') ? trim($seoTitle) : $productTitle;

    return $base.' – Operation V Studio';
}

$rows = [];
foreach ($nodes as $node) {
    $variants = $node['variants']['nodes'] ?? [];
    $sku = '';
    $inventory = 0;
    foreach ($variants as $v) {
        if (! is_array($v)) {
            continue;
        }
        $candidate = isset($v['sku']) && is_string($v['sku']) ? trim($v['sku']) : '';
        if ($sku === '' && $candidate !== '') {
            $sku = $candidate;
        }
        $inventory += (int) ($v['inventoryQuantity'] ?? 0);
    }
    $tags = is_array($node['tags'] ?? null) ? $node['tags'] : [];
    $erp = $sku !== '' ? ($erpBySku[$sku] ?? null) : null;
    $title = is_string($node['title'] ?? null) ? trim($node['title']) : '';
    $seo = is_array($node['seo'] ?? null) ? $node['seo'] : [];
    $seoTitle = isset($seo['title']) && is_string($seo['title']) ? trim($seo['title']) : null;
    $seoDesc = isset($seo['description']) && is_string($seo['description']) ? trim($seo['description']) : null;
    $descHtml = is_string($node['descriptionHtml'] ?? null) ? $node['descriptionHtml'] : '';
    $plainDesc = trim(preg_replace('/\s+/', ' ', strip_tags($descHtml)) ?? '');

    $rows[] = [
        'sku' => $sku,
        'handle' => is_string($node['handle'] ?? null) ? $node['handle'] : '',
        'shopify_title' => $title,
        'seo_title_explicit' => $seoTitle,
        'meta_description_explicit' => $seoDesc,
        'manufacturer' => $erp->manufacturer ?? null,
        'franchise' => $erp->franchise ?? null,
        'grade' => $erp->grade ?? null,
        'scale' => $erp->scale ?? null,
        'product_line' => $erp->product_line ?? null,
        'segment' => classifySegment($tags, $erp),
        'preorder' => $sku !== '' && isset($preorderSkus[$sku]),
        'published' => ($node['status'] ?? '') === 'ACTIVE',
        'inventory_total' => $inventory,
        'in_stock' => $inventory > 0,
        'title_issues' => titleIssues($title),
        'rendered_page_title' => renderedPageTitle($title, $seoTitle),
        'description_plain_len' => strlen($plainDesc),
        'meta_fallback_from_body' => ($seoDesc === null || $seoDesc === '') && $plainDesc !== '',
    ];
}

$titleGroups = [];
foreach ($rows as $row) {
    $key = normalizeTitleKey($row['shopify_title']);
    if ($key === '') {
        continue;
    }
    $titleGroups[$key] ??= [];
    $titleGroups[$key][] = $row['sku'];
}

$exactDupes = array_filter($titleGroups, fn ($skus) => count($skus) > 1);

$issueCounts = [
    'all_caps' => 0,
    'duplicate_words' => 0,
    'excessive_length' => 0,
    'too_short' => 0,
    'grade_scale_unclear' => 0,
    'model_number_noise' => 0,
    'preorder_suffix_po' => 0,
    'franchise_repeated' => 0,
    'manufacturer_repeated' => 0,
    'unusual_punctuation_or_script' => 0,
    'extra_whitespace' => 0,
];
$strong = 0;
foreach ($rows as $row) {
    if ($row['title_issues'] === []) {
        $strong++;

        continue;
    }
    foreach ($row['title_issues'] as $issue) {
        if (isset($issueCounts[$issue])) {
            $issueCounts[$issue]++;
        }
    }
}

$explicitSeoTitle = count(array_filter($rows, fn ($r) => $r['seo_title_explicit'] !== null && $r['seo_title_explicit'] !== ''));
$explicitMeta = count(array_filter($rows, fn ($r) => $r['meta_description_explicit'] !== null && $r['meta_description_explicit'] !== ''));
$fallbackSeo = count($rows) - $explicitSeoTitle;

$pageTitleLengths = array_map(fn ($r) => strlen($r['rendered_page_title']), $rows);
$tooLongPageTitles = count(array_filter($rows, fn ($r) => strlen($r['rendered_page_title']) > 65));

$pageTitleKeys = [];
foreach ($rows as $row) {
    $k = strtolower($row['rendered_page_title']);
    $pageTitleKeys[$k] ??= [];
    $pageTitleKeys[$k][] = $row['sku'];
}
$duplicatePageTitles = array_filter($pageTitleKeys, fn ($skus) => count($skus) > 1);

$metaDupKeys = [];
foreach ($rows as $row) {
    $d = $row['meta_description_explicit'];
    if ($d === null || $d === '') {
        continue;
    }
    $k = normalizeTitleKey($d);
    $metaDupKeys[$k] ??= [];
    $metaDupKeys[$k][] = $row['sku'];
}
$duplicateMeta = array_filter($metaDupKeys, fn ($skus) => count($skus) > 1);

$noisyMeta = count(array_filter($rows, fn ($r) => $r['meta_description_explicit'] !== null
    && preg_match('/free shipping|follow us|subscribe|#\d{3,}/i', (string) $r['meta_description_explicit'])));

$p1 = 0;
$p2 = 0;
$p3 = 0;
foreach ($rows as $row) {
    $severe = array_intersect($row['title_issues'], ['all_caps', 'too_short', 'duplicate_words']);
    $format = $row['title_issues'] !== [];
    if ($row['published'] && $row['in_stock'] && ($severe !== [] || isset($exactDupes[normalizeTitleKey($row['shopify_title'])]))) {
        $p1++;
    } elseif ($row['published'] && $format) {
        $p2++;
    } else {
        $p3++;
    }
}

$segmentCounts = [];
foreach ($rows as $row) {
    $segmentCounts[$row['segment']] = ($segmentCounts[$row['segment']] ?? 0) + 1;
}

$gmcFeedPath = storage_path('app/merchant-center/direct-feed/latest.xml');
$gmcNote = 'not_found';
if (is_readable($gmcFeedPath)) {
    $xml = file_get_contents($gmcFeedPath);
    $gmcNote = is_string($xml) ? 'latest.xml present; no local capitalization notice log in repo' : 'unreadable';
}

$report = [
    'generated_at' => gmdate('c'),
    'products_reviewed' => count($rows),
    'segment_counts' => $segmentCounts,
    'title_quality' => [
        'strong_or_acceptable' => $strong,
        'issue_counts' => $issueCounts,
        'exact_duplicate_title_groups' => count($exactDupes),
        'exact_duplicate_skus_affected' => array_sum(array_map('count', $exactDupes)),
    ],
    'seo_titles' => [
        'explicit_seo_title' => $explicitSeoTitle,
        'fallback_product_title' => $fallbackSeo,
        'rendered_suffix' => ' – Operation V Studio (theme default; no per-product SEO title override observed in Liquid)',
        'rendered_over_65_chars' => $tooLongPageTitles,
        'duplicate_rendered_page_title_groups' => count($duplicatePageTitles),
    ],
    'meta' => [
        'explicit_meta_description' => $explicitMeta,
        'missing_explicit' => count($rows) - $explicitMeta,
        'duplicate_explicit_meta_groups' => count($duplicateMeta),
        'noisy_explicit_meta' => $noisyMeta,
        'would_fallback_to_body' => count(array_filter($rows, fn ($r) => ($r['meta_description_explicit'] === null || $r['meta_description_explicit'] === '') && $r['description_plain_len'] > 0)),
    ],
    'priority' => ['p1' => $p1, 'p2' => $p2, 'p3' => $p3],
    'merchant_center_local' => $gmcNote,
    'direct_feed_title_source' => 'Shopify product title (MerchantCenterDirectFeedService); not customized in feed layer',
    'sample_exact_duplicates' => array_slice(array_map(fn ($skus, $key) => ['normalized_title' => $key, 'skus' => $skus], $exactDupes, array_keys($exactDupes)), 0, 15),
    'sample_p1' => array_values(array_filter(array_map(function ($row) {
        if (! $row['published'] || ! $row['in_stock']) {
            return null;
        }
        if (! in_array('all_caps', $row['title_issues'], true) && ! in_array('too_short', $row['title_issues'], true)) {
            return null;
        }

        return [
            'sku' => $row['sku'],
            'title' => $row['shopify_title'],
            'issues' => $row['title_issues'],
            'segment' => $row['segment'],
        ];
    }, $rows))),
];

$outPath = storage_path('app/opv-phase5a-product-title-meta-audit.json');
file_put_contents($outPath, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE).PHP_EOL);

echo json_encode([
    'written' => $outPath,
    'products_reviewed' => $report['products_reviewed'],
    'summary' => [
        'strong_titles' => $strong,
        'all_caps' => $issueCounts['all_caps'],
        'explicit_seo' => $explicitSeoTitle,
        'explicit_meta' => $explicitMeta,
        'p1' => $p1,
        'p2' => $p2,
        'p3' => $p3,
    ],
], JSON_PRETTY_PRINT).PHP_EOL;
