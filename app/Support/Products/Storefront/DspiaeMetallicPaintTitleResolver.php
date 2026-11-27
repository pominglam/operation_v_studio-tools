<?php

declare(strict_types=1);

namespace App\Support\Products\Storefront;

use App\Models\Product;

/**
 * Canonical ERP/Shopify titles for DSPIAE XSM metallic / NAZCA pre-thinned paints.
 * Matches solid XG naming: "{SKU} - {Paint Name} - DSPIAE - 50ml".
 * NAZCA line keeps "NAZCA" in the paint name.
 */
final class DspiaeMetallicPaintTitleResolver
{
    /** @var array<string, string> */
    private const array COLOR_NAMES = [
        'XSM-001' => 'Metallic Red',
        'XSM-002' => 'Metallic Crimson',
        'XSM-003' => 'Metallic Emerald Green',
        'XSM-004' => 'Metallic Teal',
        'XSM-005' => 'Metallic Sea Blue',
        'XSM-006' => 'Metallic Blue',
        'XSM-007' => 'Metallic Deep Space Blue',
        'XSM-008' => 'Metallic Purple',
        'XSM-009' => 'NAZCA Pearl Metallic Red',
        'XSM-101' => 'Shimmering Gold',
        'XSM-102' => 'Gold Plating',
        'XSM-103' => 'Champagne Gold',
        'XSM-104' => 'Shimmering Brass',
        'XSM-105' => 'Titanium Gold',
        'XSM-106' => 'Brownish Gold',
        'XSM-107' => 'Burnt Gold',
        'XSM-108' => 'Elegant Gold',
        'XSM-201' => 'Shimmering Champagne Silver',
        'XSM-202' => 'Silver',
        'XSM-203' => 'Dark Steel',
        'XSM-204' => 'Dark Iron',
        'XSM-205' => 'Siderite',
        'XSM-206' => 'Burnt Iron',
        'XSM-207' => 'NAZCA Matt Metallic Gray',
        'XSM-208' => 'NAZCA Cold Steel Metallic',
    ];

    public function resolveTitle(Product $product): ?string
    {
        $sku = strtoupper(trim((string) $product->sku));
        $color = self::COLOR_NAMES[$sku] ?? null;
        if ($color === null) {
            return null;
        }

        return "{$sku} - {$color} - DSPIAE - 50ml";
    }

    /**
     * @return list<string>
     */
    public function supportedSkus(): array
    {
        return array_keys(self::COLOR_NAMES);
    }
}
