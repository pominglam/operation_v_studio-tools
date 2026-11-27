<?php

declare(strict_types=1);

namespace App\Services\Reports;

use Illuminate\Support\Facades\DB;

final class ProductTaxonomyCensusService
{
    private const PREORDER_EXISTS = 'EXISTS (
        SELECT 1 FROM store_preorders sp
        WHERE sp.product_id = products.id AND sp.status = \'open\'
    )';

    /** @var array<int, string> */
    private const TAXONOMY_FIELDS = [
        'department',
        'manufacturer',
        'franchise',
        'product_line',
        'subline',
        'grade',
        'series',
        'scale',
        'workshop_shelf',
        'accessory_kind',
    ];

    /**
     * @return array<string, mixed>
     */
    public function report(): array
    {
        $publishedTotal = $this->publishedCount();
        $baseSelect = $this->aggregateSelectSql();

        $byField = [];
        $coverage = [];
        $distribution = [];

        foreach (self::TAXONOMY_FIELDS as $field) {
            $rows = $this->valueCountsForField($field, $baseSelect, $publishedTotal);
            $byField[$field] = $rows;
            $coverage[$field] = $this->coverageForField($field, $publishedTotal);
            $distribution[$field] = $this->publishedDistribution($rows);
        }

        return [
            'generated_at' => now()->toIso8601String(),
            'definitions' => $this->definitions(),
            'catalogue' => $this->catalogueSummary(),
            'coverage' => $coverage,
            'distribution' => $distribution,
            'by_field' => $byField,
            'manufacturer_detail' => $this->manufacturerDetail($byField['manufacturer']),
            'franchise_detail' => $this->franchiseDetail($byField['franchise']),
            'hierarchy' => $this->hierarchyPairs(),
            'workshop_facets' => $this->workshopFacetsSummary(),
            'quality_flags' => $this->qualityFlags(),
            'frontend_decision_dataset' => $this->frontendDecisionDataset($byField, $publishedTotal),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function definitions(): array
    {
        return [
            'ACTIVE' => 'archived_at IS NULL',
            'PUBLISHED' => 'published_on_shopify = 1 AND archived_at IS NULL',
            'IN_STOCK' => 'PUBLISHED plus available_qty > 0',
            'PREORDER' => 'PUBLISHED plus open store_preorders.status = open',
        ];
    }

    /**
     * @return array<string, int>
     */
    private function catalogueSummary(): array
    {
        return [
            'total' => (int) DB::table('products')->count(),
            'active' => (int) DB::table('products')->whereNull('archived_at')->count(),
            'published' => $this->publishedCount(),
            'published_in_stock' => (int) DB::table('products')
                ->whereNull('archived_at')
                ->where('published_on_shopify', 1)
                ->where('available_qty', '>', 0)
                ->count(),
            'published_preorder' => (int) DB::table('products')
                ->whereNull('archived_at')
                ->where('published_on_shopify', 1)
                ->whereRaw(self::PREORDER_EXISTS)
                ->count(),
        ];
    }

    private function publishedCount(): int
    {
        return (int) DB::table('products')
            ->whereNull('archived_at')
            ->where('published_on_shopify', 1)
            ->count();
    }

    private function aggregateSelectSql(): string
    {
        return '
            COUNT(*) AS total_cnt,
            SUM(CASE WHEN products.archived_at IS NULL THEN 1 ELSE 0 END) AS active_cnt,
            SUM(CASE WHEN products.published_on_shopify = 1 AND products.archived_at IS NULL THEN 1 ELSE 0 END) AS published_cnt,
            SUM(CASE WHEN products.published_on_shopify = 1 AND products.archived_at IS NULL AND COALESCE(products.available_qty, 0) > 0 THEN 1 ELSE 0 END) AS instock_cnt,
            SUM(CASE WHEN products.published_on_shopify = 1 AND products.archived_at IS NULL AND '.self::PREORDER_EXISTS.' THEN 1 ELSE 0 END) AS preorder_cnt
        ';
    }

    /**
     * @return list<array<string, int|float|string>>
     */
    private function valueCountsForField(string $field, string $baseSelect, int $publishedTotal): array
    {
        $rows = DB::table('products')
            ->selectRaw("COALESCE(NULLIF(TRIM({$field}), ''), '(empty)') AS val")
            ->selectRaw($baseSelect)
            ->groupBy('val')
            ->orderByDesc('published_cnt')
            ->orderByDesc('active_cnt')
            ->get();

        $out = [];
        foreach ($rows as $row) {
            $published = (int) $row->published_cnt;
            $out[] = [
                'value' => (string) $row->val,
                'total' => (int) $row->total_cnt,
                'active' => (int) $row->active_cnt,
                'published' => $published,
                'in_stock' => (int) $row->instock_cnt,
                'preorder' => (int) $row->preorder_cnt,
                'pct_published' => $publishedTotal > 0 ? round(100 * $published / $publishedTotal, 2) : 0.0,
            ];
        }

        return $out;
    }

    /**
     * @return array<string, int|float>
     */
    private function coverageForField(string $field, int $publishedTotal): array
    {
        $classified = (int) DB::table('products')
            ->whereNull('archived_at')
            ->where('published_on_shopify', 1)
            ->whereNotNull($field)
            ->whereRaw("TRIM({$field}) <> ''")
            ->count();

        $distinct = (int) DB::table('products')
            ->whereNull('archived_at')
            ->where('published_on_shopify', 1)
            ->whereNotNull($field)
            ->whereRaw("TRIM({$field}) <> ''")
            ->distinct()
            ->count(DB::raw("TRIM({$field})"));

        $missing = $publishedTotal - $classified;

        return [
            'distinct_values' => $distinct,
            'published_classified' => $classified,
            'published_missing' => $missing,
            'coverage_pct' => $publishedTotal > 0 ? round(100 * $classified / $publishedTotal, 2) : 0.0,
        ];
    }

    /**
     * @param  list<array<string, int|float|string>>  $rows
     * @return array<string, int>
     */
    private function publishedDistribution(array $rows): array
    {
        $buckets = [
            '50+' => 0,
            '25-49' => 0,
            '10-24' => 0,
            '5-9' => 0,
            '1-4' => 0,
            '0 published' => 0,
        ];

        foreach ($rows as $row) {
            if ($row['value'] === '(empty)') {
                continue;
            }
            $buckets[$this->publishedBucket((int) $row['published'])]++;
        }

        return $buckets;
    }

    private function publishedBucket(int $published): string
    {
        if ($published >= 50) {
            return '50+';
        }
        if ($published >= 25) {
            return '25-49';
        }
        if ($published >= 10) {
            return '10-24';
        }
        if ($published >= 5) {
            return '5-9';
        }
        if ($published >= 1) {
            return '1-4';
        }

        return '0 published';
    }

    /**
     * @param  list<array<string, int|float|string>>  $manufacturerRows
     * @return list<array<string, int|string>>
     */
    private function manufacturerDetail(array $manufacturerRows): array
    {
        $detail = [];
        foreach ($manufacturerRows as $m) {
            if ($m['value'] === '(empty)') {
                continue;
            }
            $man = (string) $m['value'];
            $detail[] = [
                'manufacturer' => $man,
                'published' => (int) $m['published'],
                'in_stock' => (int) $m['in_stock'],
                'preorder' => (int) $m['preorder'],
                'departments' => $this->distinctPublishedValues('department', 'manufacturer', $man),
                'product_lines' => $this->distinctPublishedValues('product_line', 'manufacturer', $man),
            ];
        }

        return $detail;
    }

    /**
     * @param  list<array<string, int|float|string>>  $franchiseRows
     * @return list<array<string, int|string>>
     */
    private function franchiseDetail(array $franchiseRows): array
    {
        $detail = [];
        foreach ($franchiseRows as $f) {
            if ($f['value'] === '(empty)') {
                continue;
            }
            $fr = (string) $f['value'];
            $base = DB::table('products')
                ->whereNull('archived_at')
                ->where('published_on_shopify', 1)
                ->whereRaw('TRIM(franchise) = ?', [$fr]);

            $detail[] = [
                'franchise' => $fr,
                'published' => (int) $f['published'],
                'in_stock' => (int) $f['in_stock'],
                'preorder' => (int) $f['preorder'],
                'manufacturers' => $this->topPublishedGrouped($base, 'manufacturer', 8),
                'product_lines' => $this->topPublishedGrouped($base, 'product_line', 8),
                'departments' => $this->distinctPublishedOnQuery($base, 'department'),
            ];
        }

        return $detail;
    }

    /**
     * @return list<string>
     */
    private function distinctPublishedValues(string $targetField, string $filterField, string $filterValue): array
    {
        return DB::table('products')
            ->whereNull('archived_at')
            ->where('published_on_shopify', 1)
            ->whereRaw("TRIM({$filterField}) = ?", [$filterValue])
            ->whereNotNull($targetField)
            ->whereRaw("TRIM({$targetField}) <> ''")
            ->distinct()
            ->orderBy($targetField)
            ->pluck($targetField)
            ->map(static fn ($v) => trim((string) $v))
            ->values()
            ->all();
    }

    /**
     * @param  \Illuminate\Database\Query\Builder  $base
     */
    private function topPublishedGrouped($base, string $field, int $limit): string
    {
        $items = (clone $base)
            ->whereNotNull($field)
            ->whereRaw("TRIM({$field}) <> ''")
            ->selectRaw("TRIM({$field}) AS label, COUNT(*) AS c")
            ->groupBy('label')
            ->orderByDesc('c')
            ->limit($limit)
            ->pluck('label')
            ->map(static fn ($v) => trim((string) $v))
            ->all();

        return implode('; ', $items);
    }

    /**
     * @param  \Illuminate\Database\Query\Builder  $base
     */
    private function distinctPublishedOnQuery($base, string $field): string
    {
        $items = (clone $base)
            ->whereNotNull($field)
            ->whereRaw("TRIM({$field}) <> ''")
            ->distinct()
            ->orderBy($field)
            ->pluck($field)
            ->map(static fn ($v) => trim((string) $v))
            ->all();

        return implode('; ', $items);
    }

    /**
     * @return list<array<string, int|string>>
     */
    private function hierarchyPairs(): array
    {
        $pairs = [];

        foreach (
            [
                ['manufacturer', 'product_line', 'manufacturer→product_line'],
                ['franchise', 'product_line', 'franchise→product_line'],
                ['product_line', 'subline', 'product_line→subline'],
            ] as [$parent, $child, $relation]
        ) {
            $rows = DB::table('products')
                ->whereNull('archived_at')
                ->where('published_on_shopify', 1)
                ->whereNotNull($parent)
                ->whereRaw("TRIM({$parent}) <> ''")
                ->whereNotNull($child)
                ->whereRaw("TRIM({$child}) <> ''")
                ->selectRaw("TRIM({$parent}) AS parent, TRIM({$child}) AS child, COUNT(*) AS published_cnt")
                ->groupBy('parent', 'child')
                ->orderByDesc('published_cnt')
                ->get();

            foreach ($rows as $row) {
                $pairs[] = [
                    'relation' => $relation,
                    'parent' => (string) $row->parent,
                    'child' => (string) $row->child,
                    'published' => (int) $row->published_cnt,
                ];
            }
        }

        return $pairs;
    }

    /**
     * @return array<string, array<string, int>>
     */
    private function workshopFacetsSummary(): array
    {
        /** @var array<string, array<string, int>> $facetDimValues */
        $facetDimValues = [];

        $rows = DB::table('products')
            ->whereNull('archived_at')
            ->where('published_on_shopify', 1)
            ->whereNotNull('workshop_facets')
            ->select('workshop_facets')
            ->get();

        foreach ($rows as $row) {
            $raw = $row->workshop_facets;
            $decoded = is_string($raw) ? json_decode($raw, true) : $raw;
            if (! is_array($decoded)) {
                continue;
            }

            foreach ($decoded as $dim => $val) {
                if (! is_string($dim) || trim($dim) === '') {
                    continue;
                }
                $dim = trim($dim);
                $this->accumulateFacetValue($facetDimValues, $dim, $val);
            }
        }

        foreach ($facetDimValues as $dim => $vals) {
            arsort($vals);
            $facetDimValues[$dim] = $vals;
        }

        ksort($facetDimValues);

        return $facetDimValues;
    }

    /**
     * @param  array<string, array<string, int>>  $facetDimValues
     */
    private function accumulateFacetValue(array &$facetDimValues, string $dim, mixed $val): void
    {
        if (is_string($val) && trim($val) !== '') {
            $key = trim($val);
            $facetDimValues[$dim][$key] = ($facetDimValues[$dim][$key] ?? 0) + 1;

            return;
        }

        if (! is_array($val)) {
            return;
        }

        foreach ($val as $item) {
            if (is_string($item) && trim($item) !== '') {
                $key = trim($item);
                $facetDimValues[$dim][$key] = ($facetDimValues[$dim][$key] ?? 0) + 1;
            }
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function qualityFlags(): array
    {
        $flags = [];

        foreach (self::TAXONOMY_FIELDS as $field) {
            $groups = DB::table('products')
                ->whereNull('archived_at')
                ->where('published_on_shopify', 1)
                ->whereNotNull($field)
                ->whereRaw("TRIM({$field}) <> ''")
                ->selectRaw("TRIM({$field}) AS v, COUNT(*) AS c")
                ->groupBy('v')
                ->get();

            $byLower = [];
            foreach ($groups as $row) {
                $lk = mb_strtolower((string) $row->v);
                $byLower[$lk][] = ['label' => (string) $row->v, 'count' => (int) $row->c];
            }

            foreach ($byLower as $variants) {
                if (count($variants) > 1) {
                    $flags[] = [
                        'type' => 'case_spelling_variant',
                        'field' => $field,
                        'detail' => $variants,
                    ];
                }
            }
        }

        return $flags;
    }

    /**
     * @param  array<string, list<array<string, int|float|string>>>  $byField
     * @return list<array<string, int|float|string>>
     */
    private function frontendDecisionDataset(array $byField, int $publishedTotal): array
    {
        $out = [];
        foreach (self::TAXONOMY_FIELDS as $field) {
            foreach ($byField[$field] as $row) {
                if ($row['value'] === '(empty)' || (int) $row['published'] < 1) {
                    continue;
                }
                $out[] = [
                    'dimension' => $field,
                    'value' => (string) $row['value'],
                    'published' => (int) $row['published'],
                    'in_stock' => (int) $row['in_stock'],
                    'depth_note' => sprintf('%s%% of published catalogue', $row['pct_published']),
                ];
            }
        }

        usort($out, static fn (array $a, array $b): int => ($b['published'] <=> $a['published'])
            ?: strcmp((string) $a['dimension'], (string) $b['dimension']));

        return $out;
    }
}
