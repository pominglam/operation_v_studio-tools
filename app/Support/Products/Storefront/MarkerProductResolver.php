<?php

declare(strict_types=1);

namespace App\Support\Products\Storefront;

use App\Models\Product;

final class MarkerProductResolver
{
    public function belongsToMarkersDepartment(Product $product): bool
    {
        $sku = strtoupper(trim((string) $product->sku));
        $type = strtoupper(trim((string) ($product->type ?? '')));
        $description = strtolower(trim((string) $product->description));
        if ($this->isExcludedFromMarkers($sku, $type, $description)) {
            return false;
        }

        if ($type === 'BUNDLES' && str_starts_with($sku, 'OVSM-')) {
            return true;
        }

        return $type === 'MARKERS'
            || preg_match('/^(?:MK|MKF|MKM|DMM|MA)-/', $sku) === 1
            || preg_match('/^MS-(?:57|6[0-7]|7[0-7])$/', $sku) === 1
            || in_array($sku, ['42328', '45107'], true);
    }

    /**
     * @return 'bundle'|null
     */
    public function resolveMarkerProduct(Product $product): ?string
    {
        if (! $this->belongsToMarkersDepartment($product)) {
            return null;
        }

        $sku = strtoupper(trim((string) $product->sku));
        $description = strtolower(trim((string) $product->description));

        if (str_starts_with($sku, 'OVSM-') || $sku === '42328') {
            return 'bundle';
        }

        if (str_contains($description, 'marker set') || str_contains($description, 'markers set')) {
            return 'bundle';
        }

        return null;
    }

    /**
     * @return 'solid'|'metallic'|'fluorescent'|'clear'|null
     */
    public function resolveMarkerType(Product $product): ?string
    {
        if (! $this->belongsToMarkersDepartment($product)) {
            return null;
        }

        $sku = strtoupper(trim((string) $product->sku));
        $description = strtolower(trim((string) $product->description));

        if (preg_match('/^MKF-/', $sku) === 1 || str_contains($description, 'fluorescent')) {
            return 'fluorescent';
        }

        if ($this->isMetallicMarker($sku, $description)) {
            return 'metallic';
        }

        if (preg_match('/\bclear\b/', $description) === 1) {
            return 'clear';
        }

        return 'solid';
    }

    /**
     * @return 'soft'|'hard'|null
     */
    public function resolveMarkerTip(Product $product): ?string
    {
        if (! $this->belongsToMarkersDepartment($product)) {
            return null;
        }

        $sku = strtoupper(trim((string) $product->sku));
        $description = strtolower(trim((string) $product->description));

        if (str_contains($description, 'hard tip') || str_contains($description, 'hard-tip')) {
            return 'hard';
        }

        if (
            str_contains($description, 'soft tip')
            || str_contains($description, 'soft-tip')
            || str_contains($description, 'soft tipped')
        ) {
            return 'soft';
        }

        if (preg_match('/^(?:MK|MKF|MKM)-/', $sku) === 1) {
            return 'soft';
        }

        if (preg_match('/^(?:DMM|MA|MS)-/', $sku) === 1) {
            return 'hard';
        }

        return null;
    }

    /**
     * @return 'dspiae'|'stedi'|'gaahleri'|null
     */
    public function resolveMarkerBrand(Product $product): ?string
    {
        if (! $this->belongsToMarkersDepartment($product)) {
            return null;
        }

        $sku = strtoupper(trim((string) $product->sku));

        if (in_array($sku, ['42328', '45107'], true)) {
            return 'gaahleri';
        }

        if (preg_match('/^(?:MK|MKF|MKM)-/', $sku) === 1) {
            return 'dspiae';
        }

        if (preg_match('/^(?:DMM|MA)-/', $sku) === 1) {
            return 'stedi';
        }

        if (preg_match('/^MS-(?:57|6[0-7]|7[0-7])$/', $sku) === 1) {
            return 'stedi';
        }

        $manufacturer = strtolower(trim((string) ($product->manufacturer ?? '')));
        $vendor = strtolower(trim((string) ($product->vendor ?? '')));
        if (str_contains($manufacturer, 'gaahleri') || str_contains($vendor, 'gaahleri')) {
            return 'gaahleri';
        }

        if (str_contains($vendor, 'dspiae') || str_contains($manufacturer, 'dspiae')) {
            return 'dspiae';
        }

        if (str_contains($vendor, 'stedi') || str_contains($manufacturer, 'stedi')) {
            return 'stedi';
        }

        return null;
    }

    private function isExcludedFromMarkers(string $sku, string $type, string $description): bool
    {
        if (str_starts_with($sku, 'E2E-')) {
            return true;
        }

        if ($sku === 'MS-58') {
            return true;
        }

        if ($type === 'PANEL LINER' || str_contains($description, 'panel liner')) {
            return true;
        }

        return preg_match('/^MP-(?:1\d|2\d)/', $sku) === 1;
    }

    private function isMetallicMarker(string $sku, string $description): bool
    {
        if (preg_match('/^(?:MKM-|MA-)/', $sku) === 1) {
            return true;
        }

        if (preg_match('/^DMM-\d+$/', $sku) === 1) {
            return true;
        }

        if (preg_match('/^MS-7[0-7]$/', $sku) === 1) {
            return true;
        }

        return str_contains($description, 'metallic') || str_contains($description, 'laser');
    }
}
