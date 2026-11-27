<?php

declare(strict_types=1);

namespace App\Services\Products;

use App\Models\Product;
use App\Support\Products\ProductBandaiCatalogClassifier;
use Illuminate\Support\Facades\DB;

/**
 * Fill empty manufacturer/department (and Action Base accessory_kind) from Bandai catalog rules.
 * Never changes vendor (supplier). Skips Gundam Assemble (tabletop — leave alone).
 */
final class ProductBandaiCatalogTaxonomyApplyService
{
    public function __construct(
        private readonly ProductBandaiCatalogClassifier $classifier,
    ) {}

    /**
     * @return array{
     *     scanned: int,
     *     updated: int,
     *     skipped_assemble: int,
     *     skipped_no_hint: int,
     *     skipped_no_empty_fields: int,
     *     by_kind: array<string, int>
     * }
     */
    public function apply(bool $dryRun = true): array
    {
        $stats = [
            'scanned' => 0,
            'updated' => 0,
            'skipped_assemble' => 0,
            'skipped_no_hint' => 0,
            'skipped_no_empty_fields' => 0,
            'by_kind' => [],
        ];

        Product::query()
            ->whereNull('archived_at')
            ->orderBy('id')
            ->chunkById(200, function ($products) use (&$stats, $dryRun): void {
                foreach ($products as $product) {
                    $stats['scanned']++;
                    $hint = $this->classifier->classify($product);
                    if ($hint === null) {
                        $stats['skipped_no_hint']++;

                        continue;
                    }
                    if ($hint['kind'] === 'skip_assemble') {
                        $stats['skipped_assemble']++;

                        continue;
                    }

                    $patch = $this->patchForEmptyFields($product, $hint);
                    if ($patch === []) {
                        $stats['skipped_no_empty_fields']++;

                        continue;
                    }

                    $stats['by_kind'][$hint['kind']] = ($stats['by_kind'][$hint['kind']] ?? 0) + 1;
                    $stats['updated']++;

                    if ($dryRun) {
                        continue;
                    }

                    DB::transaction(function () use ($product, $patch): void {
                        $product->fill($patch);
                        $product->save();
                    });
                }
            });

        return $stats;
    }

    /**
     * @param  array{
     *     kind: string,
     *     department: string|null,
     *     manufacturer: string,
     *     accessory_kind: string|null,
     *     product_line: string|null
     * }  $hint
     * @return array<string, string>
     */
    private function patchForEmptyFields(Product $product, array $hint): array
    {
        $patch = [];

        if ($this->isBlank($product->manufacturer)) {
            $patch['manufacturer'] = $hint['manufacturer'];
        }

        if ($hint['department'] !== null && $this->isBlank($product->department)) {
            $patch['department'] = $hint['department'];
        }

        // TCG: also move misc → tcg when manufacturer is Bandai / being set
        if ($hint['kind'] === 'tcg'
            && $hint['department'] !== null
            && in_array($this->nullable($product->department), [null, 'misc', ''], true)
        ) {
            $patch['department'] = $hint['department'];
        }

        if ($hint['accessory_kind'] !== null && $this->isBlank($product->accessory_kind)) {
            $patch['accessory_kind'] = $hint['accessory_kind'];
        }

        if ($hint['product_line'] !== null && $this->isBlank($product->product_line)) {
            $patch['product_line'] = $hint['product_line'];
        }

        return $patch;
    }

    private function isBlank(mixed $value): bool
    {
        return $this->nullable($value) === null;
    }

    private function nullable(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $trimmed = trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }
}
