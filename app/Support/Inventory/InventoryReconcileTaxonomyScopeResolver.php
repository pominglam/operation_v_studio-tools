<?php

declare(strict_types=1);

namespace App\Support\Inventory;

use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;

/**
 * Resolves reconcile scopes from canonical product taxonomy only.
 *
 * @see resources/js/lib/inventoryByMainTypeTree.ts placeModelKitRow / placeToolsRow mid buckets
 */
final class InventoryReconcileTaxonomyScopeResolver
{
    public function resolve(?Product $product): ?InventoryReconcileTaxonomyScope
    {
        if ($product === null) {
            return null;
        }

        $department = $this->norm((string) ($product->department ?? ''));
        $grade = $this->norm((string) ($product->grade ?? ''));
        $subline = $this->norm((string) ($product->subline ?? ''));
        $productLine = $this->norm((string) ($product->product_line ?? ''));
        $series = $this->norm((string) ($product->series ?? ''));
        $accessoryKind = $this->norm((string) ($product->accessory_kind ?? ''));
        $workshopShelf = $this->norm((string) ($product->workshop_shelf ?? ''));

        if ($this->isActionBase($accessoryKind, $productLine)) {
            return new InventoryReconcileTaxonomyScope(
                'action-bases',
                'Action bases',
                'accessory_kind',
                ['action base', 'action bases'],
            );
        }

        if ($this->isOptionParts($accessoryKind, $productLine)) {
            return new InventoryReconcileTaxonomyScope(
                'option-parts',
                'Option parts',
                'accessory_kind',
                ['option parts', 'option part'],
            );
        }

        if ($this->isToolsDepartment($department) || $workshopShelf !== '') {
            if ($workshopShelf !== '') {
                return new InventoryReconcileTaxonomyScope(
                    'shelf:'.$workshopShelf,
                    $this->titleCaseShelf((string) $product->workshop_shelf),
                    'workshop_shelf',
                    [$workshopShelf],
                );
            }
        }

        $gradeFamily = $this->gradeFamily($grade, $subline);
        if ($gradeFamily !== null) {
            return $gradeFamily;
        }

        $lineScope = $this->productLineScope($productLine, $grade);
        if ($lineScope !== null) {
            return $lineScope;
        }

        if ($productLine !== '') {
            $rawLine = trim((string) $product->product_line);

            return new InventoryReconcileTaxonomyScope(
                'line:'.$productLine,
                $rawLine !== '' ? $rawLine : $productLine,
                'product_line',
                [$productLine],
            );
        }

        if ($series !== '') {
            $rawSeries = trim((string) $product->series);

            return new InventoryReconcileTaxonomyScope(
                'series:'.$series,
                $rawSeries !== '' ? $rawSeries : $series,
                'series',
                [$series],
            );
        }

        if (in_array($department, ['figures', 'accessories', 'misc'], true)) {
            return new InventoryReconcileTaxonomyScope(
                'dept:'.$department,
                trim((string) $product->department) !== ''
                    ? trim((string) $product->department)
                    : $department,
                'department',
                [$department],
            );
        }

        if ($department !== '') {
            return new InventoryReconcileTaxonomyScope(
                'dept:'.$department,
                trim((string) $product->department) !== ''
                    ? trim((string) $product->department)
                    : $department,
                'department',
                [$department],
            );
        }

        return null;
    }

    /**
     * @param  list<InventoryReconcileTaxonomyScope>  $scopes
     * @param  Builder<\App\Models\Product>  $query
     * @return Builder<\App\Models\Product>
     */
    public function constrainQuery(Builder $query, array $scopes): Builder
    {
        if ($scopes === []) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $outer) use ($scopes): void {
            foreach ($scopes as $scope) {
                if (! $scope instanceof InventoryReconcileTaxonomyScope || $scope->matchValues === []) {
                    continue;
                }
                $column = $scope->matchColumn;
                $values = $scope->matchValues;
                $allowed = [
                    'grade',
                    'product_line',
                    'series',
                    'department',
                    'workshop_shelf',
                    'accessory_kind',
                    'product_line_or_grade',
                ];
                if (! in_array($column, $allowed, true)) {
                    continue;
                }
                $outer->orWhere(function (Builder $inner) use ($column, $values): void {
                    if ($column === 'product_line_or_grade') {
                        $inner->where(function (Builder $col) use ($values): void {
                            foreach (['product_line', 'grade'] as $field) {
                                foreach ($values as $value) {
                                    $col->orWhereRaw(
                                        'LOWER(TRIM(COALESCE('.$field.', \'\'))) = ?',
                                        [$value],
                                    );
                                }
                            }
                        });

                        return;
                    }

                    $inner->where(function (Builder $col) use ($column, $values): void {
                        foreach ($values as $index => $value) {
                            $sql = 'LOWER(TRIM(COALESCE('.$column.', \'\'))) = ?';
                            if ($index === 0) {
                                $col->whereRaw($sql, [$value]);
                            } else {
                                $col->orWhereRaw($sql, [$value]);
                            }
                        }
                    });
                });
            }
        });
    }

    private function gradeFamily(string $grade, string $subline): ?InventoryReconcileTaxonomyScope
    {
        if ($grade === 'eg' || $grade === 'entry grade') {
            return new InventoryReconcileTaxonomyScope(
                'entry-grade',
                'Entry Grade',
                'grade',
                ['eg', 'entry grade'],
            );
        }
        if ($grade === 'sd') {
            return new InventoryReconcileTaxonomyScope('sd-gundam', 'SD Gundam', 'grade', ['sd']);
        }
        if ($grade === 'hg' || $grade === 'high grade') {
            return new InventoryReconcileTaxonomyScope(
                'high-grade',
                'High Grade',
                'grade',
                ['hg', 'high grade'],
            );
        }
        if ($grade === 'rg' || $grade === 'real grade') {
            return new InventoryReconcileTaxonomyScope(
                'real-grade',
                'Real Grade',
                'grade',
                ['rg', 'real grade'],
            );
        }
        if (
            $grade === 'mg'
            || $grade === 'master grade'
            || $grade === 'mgex'
            || $grade === 'mgsd'
            || $subline === 'ver.ka'
            || $subline === 'ver ka'
            || $subline === 'ver_ka'
            || $subline === 'mgex'
            || $subline === 'mgsd'
        ) {
            return new InventoryReconcileTaxonomyScope(
                'master-grade',
                'Master Grade',
                'grade',
                ['mg', 'master grade', 'mgex', 'mgsd'],
            );
        }
        if ($grade === 'pg' || $grade === 'perfect grade') {
            return new InventoryReconcileTaxonomyScope(
                'perfect-grade',
                'Perfect Grade',
                'grade',
                ['pg', 'perfect grade'],
            );
        }
        if ($grade === 'fm' || $grade === 'full mechanics') {
            return new InventoryReconcileTaxonomyScope(
                'full-mechanics',
                'Full Mechanics',
                'grade',
                ['fm', 'full mechanics'],
            );
        }
        if ($grade === 're' || $grade === 're/100' || $grade === 're_100') {
            return new InventoryReconcileTaxonomyScope(
                're-100',
                'RE/100',
                'grade',
                ['re', 're/100', 're_100'],
            );
        }
        if ($grade === 'mega' || $grade === 'mega size' || $grade === 'mega_size') {
            return new InventoryReconcileTaxonomyScope(
                'mega-size',
                'Mega Size',
                'grade',
                ['mega', 'mega size', 'mega_size'],
            );
        }
        if ($grade === 'ng' || $grade === 'no grade') {
            return new InventoryReconcileTaxonomyScope(
                'no-grade',
                'No Grade',
                'grade',
                ['ng', 'no grade'],
            );
        }
        if ($grade === 'fg' || $grade === 'first grade') {
            return new InventoryReconcileTaxonomyScope(
                'first-grade',
                'First Grade',
                'grade',
                ['fg', 'first grade'],
            );
        }

        return null;
    }

    private function productLineScope(string $productLine, string $grade): ?InventoryReconcileTaxonomyScope
    {
        if (
            str_contains($productLine, '30 minutes missions')
            || $grade === '30mm'
            || $productLine === '30mm'
        ) {
            return new InventoryReconcileTaxonomyScope(
                '30mm',
                '30 Minutes Missions',
                'product_line_or_grade',
                $this->lineMatchValues('30 minutes missions', '30mm'),
            );
        }
        if (
            str_contains($productLine, '30 minutes sisters')
            || $grade === '30ms'
            || $productLine === '30ms'
        ) {
            return new InventoryReconcileTaxonomyScope(
                '30ms',
                '30 Minutes Sisters',
                'product_line_or_grade',
                $this->lineMatchValues('30 minutes sisters', '30ms'),
            );
        }
        if (
            str_contains($productLine, '30 minutes fantasy')
            || $grade === '30mf'
            || $productLine === '30mf'
        ) {
            return new InventoryReconcileTaxonomyScope(
                '30mf',
                '30 Minutes Fantasy',
                'product_line_or_grade',
                $this->lineMatchValues('30 minutes fantasy', '30mf'),
            );
        }
        if (
            str_contains($productLine, '30 minutes preference')
            || $grade === '30mp'
            || $productLine === '30mp'
        ) {
            return new InventoryReconcileTaxonomyScope(
                '30mp',
                '30 Minutes Preference',
                'product_line_or_grade',
                $this->lineMatchValues('30 minutes preference', '30mp'),
            );
        }
        if (str_contains($productLine, 'pokemon') || $grade === 'pokemon') {
            return new InventoryReconcileTaxonomyScope(
                'pokemon',
                'Pokémon',
                'product_line_or_grade',
                $this->lineMatchValues('pokemon'),
            );
        }
        if ($productLine === 'moderoid' || str_contains($productLine, 'moderoid')) {
            return new InventoryReconcileTaxonomyScope(
                'moderoid',
                'MODEROID',
                'product_line_or_grade',
                $this->lineMatchValues('moderoid'),
            );
        }
        if (str_contains($productLine, 'keroro')) {
            return new InventoryReconcileTaxonomyScope(
                'keroro',
                'Keroro',
                'product_line_or_grade',
                $this->lineMatchValues('keroro'),
            );
        }
        if ($productLine === 'snaa') {
            return new InventoryReconcileTaxonomyScope(
                'snaa',
                'SNAA',
                'product_line_or_grade',
                ['snaa'],
            );
        }
        if ($productLine === 'mechatrowego') {
            return new InventoryReconcileTaxonomyScope(
                'mechatrowego',
                'MechatroWeGo',
                'product_line_or_grade',
                ['mechatrowego'],
            );
        }
        if ($productLine === 'plamax' || $grade === 'plamax' || str_contains($productLine, 'plamax')) {
            return new InventoryReconcileTaxonomyScope(
                'plamax',
                'PLAMAX',
                'product_line_or_grade',
                $this->lineMatchValues('plamax'),
            );
        }
        if (str_contains($productLine, 'evangelion')) {
            return new InventoryReconcileTaxonomyScope(
                'evangelion',
                'Evangelion',
                'product_line_or_grade',
                $this->lineMatchValues('evangelion'),
            );
        }
        if ($productLine === 'kotobukiya' || $grade === 'kotobukiya' || str_contains($productLine, 'kotobukiya')) {
            return new InventoryReconcileTaxonomyScope(
                'kotobukiya',
                'Kotobukiya',
                'product_line_or_grade',
                $this->lineMatchValues('kotobukiya'),
            );
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function lineMatchValues(string ...$values): array
    {
        $out = [];
        foreach ($values as $value) {
            $n = $this->norm($value);
            if ($n !== '') {
                $out[$n] = $n;
            }
        }

        return array_values($out);
    }

    private function isActionBase(string $accessoryKind, string $productLine): bool
    {
        return str_contains($accessoryKind, 'action base')
            || str_contains($productLine, 'action base');
    }

    private function isOptionParts(string $accessoryKind, string $productLine): bool
    {
        return str_contains($accessoryKind, 'option part')
            || str_contains($productLine, 'option part');
    }

    private function isToolsDepartment(string $department): bool
    {
        return in_array($department, ['tools', 'supplies', 'paints'], true);
    }

    private function titleCaseShelf(string $raw): string
    {
        $trimmed = trim($raw);

        return $trimmed !== '' ? $trimmed : 'Workshop shelf';
    }

    private function norm(string $value): string
    {
        return strtolower(trim($value));
    }
}
