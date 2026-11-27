<?php

declare(strict_types=1);

use App\Support\MerchantCenter\MerchantCenterInitialBatchLoader;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

function normalizeTitleKey(string $title): string
{
    $t = strtolower($title);
    $t = preg_replace('/[^a-z0-9]+/', ' ', $t) ?? $t;
    $t = preg_replace('/\s+/', ' ', trim($t)) ?? $t;

    return $t;
}

function smartSubjectCase(string $subject): string
{
    $subject = trim($subject);
    if ($subject === '') {
        return $subject;
    }
    $upper = strtoupper($subject);
    if ($subject !== $upper) {
        return $subject;
    }
    $words = preg_split('/(\s+|\/|-)/', $subject, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$subject];
    $out = '';
    foreach ($words as $part) {
        if ($part === '' || preg_match('/^\s+$/', $part)) {
            $out .= $part;

            continue;
        }
        if (preg_match('/^[\s\/\-]+$/', $part)) {
            $out .= $part;

            continue;
        }
        if (preg_match('/^(MG|RG|HG|PG|EG|SD|EW|UC|CE|AC|FM|HGBF|HGUC|HGCE|HGGTO|XXXG|MSN|RX|GN|ASW|MBF|ZGMF|ORB|AMX|RGM|RMS|MS|RX-0|RX-78|RX-93|XXXG-00W0)$/i', $part)) {
            $out .= strtoupper($part);

            continue;
        }
        if (preg_match('/^#?\d+([\/\-]\d+)?$/', $part)) {
            $out .= $part;

            continue;
        }
        if (strlen($part) <= 4 && preg_match('/^[A-Z0-9+\-]+$/', $part)) {
            $out .= $part;

            continue;
        }
        $out .= mb_convert_case(mb_strtolower($part), MB_CASE_TITLE, 'UTF-8');
    }

    return preg_replace('/\s+/', ' ', $out) ?? $out;
}

/**
 * @return array{prefix: string, subject: string}
 */
function splitBandaiKitTitle(string $title): array
{
    $t = trim(preg_replace('/\s*\(PO\)\s*$/i', '', $title) ?? $title);
    if (preg_match('/^(MG|RG|HG|PG|EG|SD)\s+(1\/\d+)\s+(.+)$/i', $t, $m)) {
        return [
            'prefix' => strtoupper($m[1]).' '.$m[2],
            'subject' => trim($m[3]),
        ];
    }
    if (preg_match('/^(1\/\d+)\s+(HGAW|HGUC|HGCE|HGBF|HGGTO|HGIBO|HGBD|HGBD:R|HGFC|HG)\s+(.+)$/i', $t, $m)) {
        return [
            'prefix' => $m[1].' '.strtoupper(str_replace(' ', '', $m[2])),
            'subject' => trim($m[3]),
        ];
    }
    if (preg_match('/^(SD\s+[A-Z\s]+?)\s+(.+)$/i', $t, $m)) {
        return ['prefix' => trim($m[1]), 'subject' => trim($m[2])];
    }

    return ['prefix' => '', 'subject' => $t];
}

function classifyCurrentTitle(string $title, string $normalizedKey, array $dupGroups): string
{
    if (isset($dupGroups[$normalizedKey]) && count($dupGroups[$normalizedKey]) > 1) {
        return 'DUPLICATE_AMBIGUOUS';
    }
    $letters = preg_replace('/[^A-Za-z]/', '', $title) ?? '';
    $allCapsSubject = false;
    $parts = splitBandaiKitTitle($title);
    if ($parts['subject'] !== '') {
        $subLetters = preg_replace('/[^A-Za-z]/', '', $parts['subject']) ?? '';
        $allCapsSubject = $subLetters !== '' && strtoupper($subLetters) === $subLetters && strlen($subLetters) >= 6;
    }
    $issues = [];
    if ($allCapsSubject) {
        $issues[] = 'caps';
    }
    if (preg_match('/#\s*\d+/', $title)) {
        $issues[] = 'hash';
    }
    if (preg_match('/\bGUNDAM\b.*\bGUNDAM\b/i', $title)) {
        $issues[] = 'repeat';
    }
    if ($parts['prefix'] === '' && preg_match('/\bGUNDAM\b/i', $title)) {
        return 'MISSING_IMPORTANT_IDENTIFIER';
    }
    if ($issues === []) {
        return 'GOOD';
    }
    if ($issues === ['caps']) {
        return 'CAPITALIZATION_ONLY';
    }
    if (in_array('repeat', $issues, true) || in_array('hash', $issues, true)) {
        return 'STRUCTURALLY_NOISY';
    }
    if ($issues === ['caps', 'hash'] || in_array('hash', $issues, true)) {
        return 'STRUCTURALLY_NOISY';
    }

    return 'CAPITALIZATION_ONLY';
}

function proposeTitle(string $title, string $bucket): array
{
    $base = trim(preg_replace('/\s*\(PO\)\s*$/i', '', $title) ?? $title);
    $parts = splitBandaiKitTitle($base);
    $proposedProduct = $title;
    $proposedSeo = null;
    $changeType = 'none';
    $confidence = 'HOLD';
    $reason = 'No change proposed';

    if ($bucket === 'GOOD') {
        return compact('proposedProduct', 'proposedSeo', 'changeType', 'confidence', 'reason') + [
            'proposedProduct' => $base,
        ];
    }

    if ($bucket === 'CAPITALIZATION_ONLY' && $parts['prefix'] !== '') {
        $subject = smartSubjectCase($parts['subject']);
        $proposedProduct = $parts['prefix'].' '.$subject;
        $changeType = 'product_title';
        $confidence = 'HIGH';
        $reason = 'Preserve Bandai grade/scale prefix; title-case official ALL CAPS subject';
    } elseif ($bucket === 'CAPITALIZATION_ONLY') {
        $proposedProduct = smartSubjectCase($base);
        $changeType = 'product_title';
        $confidence = 'MEDIUM';
        $reason = 'Title-case only; prefix pattern non-standard — verify official line name';
    } elseif ($bucket === 'STRUCTURALLY_NOISY') {
        $subject = smartSubjectCase($parts['subject'] ?? $base);
        if ($parts['prefix'] !== '') {
            $subject = preg_replace('/^#\s*\d+\s+/', '', $subject) ?? $subject;
            $subject = preg_replace('/\s+/', ' ', trim($subject)) ?? $subject;
            $proposedProduct = $parts['prefix'].' '.$subject;
        } else {
            $proposedProduct = smartSubjectCase($base);
        }
        $changeType = 'product_title';
        $confidence = 'MEDIUM';
        $reason = 'Structural cleanup (hash/duplicate words); confirm against Bandai Hobby official name';
    } elseif ($bucket === 'MISSING_IMPORTANT_IDENTIFIER') {
        $changeType = 'hold';
        $confidence = 'HOLD';
        $reason = 'Missing grade/line prefix — needs official catalog + ERP line fields before rename';
        $proposedProduct = $base;
    } elseif ($bucket === 'DUPLICATE_AMBIGUOUS') {
        $changeType = 'hold';
        $confidence = 'HOLD';
        $reason = 'Duplicate title across SKUs — needs variant disambiguation from official source';
        $proposedProduct = $base;
    } else {
        $confidence = 'HOLD';
        $reason = 'Manual official-title verification required';
        $proposedProduct = $base;
    }

    $renderedSeo = $proposedProduct.' – Operation V Studio';
    if (strlen($renderedSeo) > 65 && $changeType === 'product_title') {
        $proposedSeo = $proposedProduct;
        if ($confidence === 'HIGH') {
            $confidence = 'MEDIUM';
            $reason .= '; consider explicit SEO title if HTML title remains long after capitalization fix';
        }
    }

    if ($proposedProduct === $base && $bucket !== 'GOOD') {
        $changeType = $changeType === 'product_title' ? 'none' : $changeType;
    }

    return [
        'proposedProduct' => $proposedProduct,
        'proposedSeo' => $proposedSeo,
        'changeType' => $changeType,
        'confidence' => $confidence,
        'reason' => $reason,
    ];
}

$rows = DB::table('products as p')
    ->join('shopify_product_variants as v', 'v.sku', '=', 'p.sku')
    ->join('shopify_products as sp', 'sp.gid', '=', 'v.product_gid')
    ->where('p.manufacturer', '=', 'Bandai Spirits')
    ->whereIn('p.grade', ['HG', 'RG', 'MG'])
    ->where('p.published_on_shopify', '=', 1)
    ->whereNull('p.archived_at')
    ->where('sp.status', '=', 'ACTIVE')
    ->where('v.inventory_quantity', '>', 0)
    ->select([
        'p.id as erp_product_id',
        'p.sku',
        'p.description as erp_description',
        'p.grade',
        'p.scale',
        'p.franchise',
        'p.product_line',
        'p.series',
        'p.barcode as gtin',
        'sp.gid as shopify_product_gid',
        'sp.legacy_numeric_id as shopify_legacy_id',
        'sp.title as current_title',
        'sp.handle as current_handle',
        DB::raw('SUM(v.inventory_quantity) as inventory_total'),
    ])
    ->groupBy([
        'p.id', 'p.sku', 'p.description', 'p.grade', 'p.scale', 'p.franchise',
        'p.product_line', 'p.series', 'p.barcode', 'sp.gid', 'sp.legacy_numeric_id', 'sp.title', 'sp.handle',
    ])
    ->orderBy('p.sku')
    ->get();

$batchPath = base_path((string) config('merchant_center.initial_batch_csv'));
$gmcSkus = [];
if (is_readable($batchPath)) {
    $loader = app(MerchantCenterInitialBatchLoader::class);
    foreach ($loader->loadValidated($batchPath) as $row) {
        $gmcSkus[(string) $row['sku']] = 'initial_batch';
    }
}

$titleGroups = [];
foreach ($rows as $row) {
    $key = normalizeTitleKey((string) $row->current_title);
    $titleGroups[$key] ??= [];
    $titleGroups[$key][] = (string) $row->sku;
}

$bucketCounts = [
    'GOOD' => 0,
    'CAPITALIZATION_ONLY' => 0,
    'STRUCTURALLY_NOISY' => 0,
    'MISSING_IMPORTANT_IDENTIFIER' => 0,
    'DUPLICATE_AMBIGUOUS' => 0,
    'NEEDS_OFFICIAL_TITLE_VERIFICATION' => 0,
];

$confidenceCounts = ['HIGH' => 0, 'MEDIUM' => 0, 'HOLD' => 0];
$productTitleChanges = 0;
$seoOnlyChanges = 0;
$proposals = [];

foreach ($rows as $row) {
    $title = (string) $row->current_title;
    $key = normalizeTitleKey($title);
    $bucket = classifyCurrentTitle($title, $key, $titleGroups);
    if ($bucket === 'STRUCTURALLY_NOISY' && preg_match('/Ver\.Ka|Full Mechanics|EW|Revive|HGBF|HGUC|HGCE/i', $title)) {
        $bucket = 'NEEDS_OFFICIAL_TITLE_VERIFICATION';
    }
    $bucketCounts[$bucket] = ($bucketCounts[$bucket] ?? 0) + 1;

    $proposal = proposeTitle($title, $bucket);
    $confidenceCounts[$proposal['confidence']] = ($confidenceCounts[$proposal['confidence']] ?? 0) + 1;
    if ($proposal['changeType'] === 'product_title' && $proposal['proposedProduct'] !== trim(preg_replace('/\s*\(PO\)\s*$/i', '', $title) ?? $title)) {
        $productTitleChanges++;
    }
    if ($proposal['proposedSeo'] !== null && $proposal['changeType'] !== 'product_title') {
        $seoOnlyChanges++;
    }

    $modelNumber = null;
    if (preg_match('/\b([A-Z]{2,4}[- ]?\d{2,3}(?:[-\w]+)?)\b/', $title, $mm)) {
        $modelNumber = $mm[1];
    }
    if (preg_match('/#\s*(\d+)/', $title, $hm)) {
        $modelNumber = '#'.$hm[1];
    }

    $proposals[] = [
        'erp_product_id' => (int) $row->erp_product_id,
        'shopify_product_gid' => (string) $row->shopify_product_gid,
        'shopify_legacy_id' => $row->shopify_legacy_id,
        'sku' => (string) $row->sku,
        'current_title' => $title,
        'grade' => (string) $row->grade,
        'scale' => $row->scale,
        'model_number_hint' => $modelNumber,
        'franchise' => $row->franchise,
        'product_line' => $row->product_line,
        'series' => $row->series,
        'gtin' => $row->gtin,
        'current_handle' => (string) $row->current_handle,
        'inventory_total' => (int) $row->inventory_total,
        'gmc_status' => $gmcSkus[(string) $row->sku] ?? 'not_in_initial_batch_csv',
        'current_quality_bucket' => $bucket,
        'proposed_product_title' => $proposal['proposedProduct'],
        'proposed_seo_title' => $proposal['proposedSeo'],
        'change_type' => $proposal['changeType'],
        'confidence' => $proposal['confidence'],
        'official_source' => $proposal['confidence'] === 'HIGH'
            ? 'ERP/Shopify Bandai prefix pattern + title-case normalization (Bandai Hobby page check recommended before apply)'
            : ($proposal['confidence'] === 'MEDIUM'
                ? 'Requires Bandai Hobby / distributor corroboration'
                : 'HOLD — official catalog verification required'),
        'canada_search_evidence' => 'Phase 5B: use OPV GSC (CA) + MC + Amazon.ca at apply time; plan assumes shoppers search grade tokens (HG/RG/MG) + kit name',
        'reason' => $proposal['reason'],
    ];
}

$highSamples = array_values(array_filter($proposals, fn ($p) => $p['confidence'] === 'HIGH'));
$highSamples = array_slice($highSamples, 0, 25);

$report = [
    'generated_at' => gmdate('c'),
    'phase' => '5B-read-only',
    'batch_criteria' => [
        'manufacturer' => 'Bandai Spirits',
        'grades' => ['HG', 'RG', 'MG'],
        'shopify_status' => 'ACTIVE',
        'published_on_shopify' => true,
        'inventory_quantity' => '> 0',
        'archived_at' => null,
    ],
    'products_reviewed' => count($proposals),
    'bucket_counts' => $bucketCounts,
    'confidence_counts' => $confidenceCounts,
    'product_title_changes_recommended' => $productTitleChanges,
    'seo_title_only_recommended' => $seoOnlyChanges,
    'handles_to_change' => 0,
    'canada_search_findings' => [
        'hg_terminology' => 'Canadian retailers and search results commonly use "HG" + scale (1/144) + kit name; "High Grade" appears in educational copy but "HG Gundam" / "HGUC" dominate product listings on Amazon.ca and hobby shops.',
        'rg_terminology' => '"RG" / "Real Grade" paired with 1/144 and character/MS name; RG run numbers (#nn) are Bandai-internal and weak as primary search tokens in CA retail listings.',
        'mg_terminology' => '"MG" / "Master Grade" + 1/100 + mobile suit name; Ver.Ka and EW suffixes are commercially meaningful and should stay when official.',
        'other_patterns' => 'Preserve line codes (HGUC, HGBF, HGCE, HGGTO, Full Mechanics) when present in official naming; do not append "Bandai" to titles (brand is separate in GMC).',
        'data_gaps' => 'OPV Google Search Console (Canada) and Merchant Center search terms were not exported in this run — wire before production for term validation.',
    ],
    'gmc_title_warnings' => [
        'local_notices' => 0,
        'note' => 'No GMC capitalization notice export in repo; feed g:title mirrors Shopify product title — ALL CAPS subjects may trigger excessive capitalization in Merchant Center.',
        'addressed_by_high_confidence_plan' => count(array_filter($proposals, fn ($p) => $p['confidence'] === 'HIGH' && $p['change_type'] === 'product_title')),
    ],
    'recommended_first_production_batch' => [
        'count' => count(array_filter($proposals, fn ($p) => $p['confidence'] === 'HIGH' && $p['change_type'] === 'product_title')),
        'criteria' => 'CAPITALIZATION_ONLY with standard MG/RG/HG 1/nnn prefix; ERP description update then ShopifyProductUpsertFromErpService; handles frozen; spot-check 10 SKUs against bandai-hobby.net before bulk apply',
    ],
    'sample_high_confidence_proposals' => $highSamples,
    'proposals' => $proposals,
];

$out = storage_path('app/opv-phase5b-bandai-hgrgmg-title-plan.json');
file_put_contents($out, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE).PHP_EOL);

echo json_encode([
    'written' => $out,
    'products_reviewed' => count($proposals),
    'bucket_counts' => $bucketCounts,
    'confidence_counts' => $confidenceCounts,
    'product_title_changes' => $productTitleChanges,
    'high_production_batch' => $report['recommended_first_production_batch']['count'],
], JSON_PRETTY_PRINT).PHP_EOL;
