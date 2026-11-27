<?php

declare(strict_types=1);

namespace App\Services\Products;

use App\Models\Product;
use Illuminate\Support\Facades\DB;

final class WorkshopTaxonomyLeftoversApplyService
{
    /**
     * @return array{
     *   matched:int,
     *   changed:int,
     *   duplicate_merged:bool,
     *   preview:array<int, array{sku:string, old:string, new:string, type:string, main_type:string, department:string, manufacturer:string}>,
     *   push_skus:list<string>
     * }
     */
    public function apply(bool $apply): array
    {
        $preview = [];
        $changed = 0;
        $matched = 0;
        $pushSkus = [];
        $duplicateMerged = false;

        foreach ($this->catalog() as $skuKey => $row) {
            // Numeric SKUs (e.g. 40867) become int keys in PHP arrays — always stringify.
            $sku = (string) $skuKey;
            $product = Product::query()->where('sku', $sku)->first();
            if ($product === null) {
                continue;
            }

            $matched++;
            $old = (string) $product->description;
            $new = $row['description'] ?? $old;
            $needs = $new !== $old
                || strtoupper(trim((string) ($product->type ?? ''))) !== strtoupper($row['type'])
                || strtolower(trim((string) ($product->main_type ?? ''))) !== strtolower($row['main_type'])
                || strtolower(trim((string) ($product->department ?? ''))) !== strtolower($row['department'])
                || trim((string) ($product->manufacturer ?? '')) !== $row['manufacturer'];

            if (! $needs) {
                continue;
            }

            $preview[] = [
                'sku' => $sku,
                'old' => $old,
                'new' => $new,
                'type' => $row['type'],
                'main_type' => $row['main_type'],
                'department' => $row['department'],
                'manufacturer' => $row['manufacturer'],
            ];

            if ($apply) {
                $product->description = $new;
                $product->type = $row['type'];
                $product->main_type = $row['main_type'];
                $product->department = $row['department'];
                $product->manufacturer = $row['manufacturer'];
                $product->save();
            }

            $changed++;
            $pushSkus[] = $sku;
        }

        if ($apply) {
            $duplicateMerged = $this->mergeBarcodeDuplicateIntoGs0215();
            if ($duplicateMerged && ! in_array('GS-0215', $pushSkus, true)) {
                $pushSkus[] = 'GS-0215';
            }
        }

        return [
            'matched' => $matched,
            'changed' => $changed,
            'duplicate_merged' => $duplicateMerged,
            'preview' => $preview,
            'push_skus' => $pushSkus,
        ];
    }

    /**
     * @return array<string, array{description?:string, type:string, main_type:string, department:string, manufacturer:string}>
     */
    private function catalog(): array
    {
        return [
            'PT-RDB' => [
                'description' => 'DSPIAE PT-RDB Retractable Dust Brush',
                'type' => 'BRUSHES',
                'main_type' => 'tools',
                'department' => 'tools',
                'manufacturer' => 'Dspiae',
            ],
            'B530' => [
                'description' => 'Mr Super Smooth Clear Flat',
                'type' => 'PAINT',
                'main_type' => 'supplies',
                'department' => 'paints',
                'manufacturer' => 'GSI Creos',
            ],
            '40867' => [
                'description' => 'Gaahleri Premium Series GHPM-Mobius 0.3mm Airbrush',
                'type' => 'AIRBRUSH',
                'main_type' => 'tools',
                'department' => 'tools',
                'manufacturer' => 'Gaahleri',
            ],
            '42328' => [
                'description' => 'Gaahleri Metallic Series Marker Set',
                'type' => 'MARKERS',
                'main_type' => 'supplies',
                'department' => 'supplies',
                'manufacturer' => 'Gaahleri',
            ],
            '45107' => [
                'description' => 'Gaahleri Metallic Series Marker Eraser (2)',
                'type' => 'MARKERS',
                'main_type' => 'supplies',
                'department' => 'supplies',
                'manufacturer' => 'Gaahleri',
            ],
            'GH-KS2-KB' => [
                'type' => 'SANDING',
                'main_type' => 'tools',
                'department' => 'tools',
                'manufacturer' => 'GodHand',
            ],
            'GH-KS5-KB' => [
                'type' => 'SANDING',
                'main_type' => 'tools',
                'department' => 'tools',
                'manufacturer' => 'GodHand',
            ],
            'ST-C2-GSR2026' => [
                'type' => 'NIPPER',
                'main_type' => 'tools',
                'department' => 'tools',
                'manufacturer' => 'Stedi',
            ],
            'MP-05' => [
                'description' => 'DSPIAE MP-05 Infiltrating Palette Paper (50)',
                'type' => 'TOOLS',
                'main_type' => 'supplies',
                'department' => 'supplies',
                'manufacturer' => 'Dspiae',
            ],
        ];
    }

    private function mergeBarcodeDuplicateIntoGs0215(): bool
    {
        return DB::transaction(function (): bool {
            $canonical = Product::query()->where('sku', 'GS-0215')->lockForUpdate()->first();
            $duplicate = Product::query()->where('sku', '6977151547019')->lockForUpdate()->first();
            if ($canonical === null || $duplicate === null) {
                return false;
            }

            $dupQty = (int) ($duplicate->available_qty ?? 0);
            $changed = false;

            if ($dupQty > 0) {
                $canonical->available_qty = (int) ($canonical->available_qty ?? 0) + $dupQty;
                $duplicate->available_qty = 0;
                $changed = true;
            }

            if (trim((string) ($canonical->barcode ?? '')) === '') {
                $canonical->barcode = '6977151547019';
                $changed = true;
            }

            if ($duplicate->archived_at === null) {
                $duplicate->archived_at = now();
                $changed = true;
            }

            if ($changed) {
                $canonical->save();
                $duplicate->save();
            }

            return $changed;
        });
    }
}
