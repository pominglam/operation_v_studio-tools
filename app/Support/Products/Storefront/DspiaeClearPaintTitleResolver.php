<?php

declare(strict_types=1);

namespace App\Support\Products\Storefront;

use App\Models\Product;

/**
 * Canonical ERP/Shopify titles for DSPIAE XSC clear/transparent pre-thinned paints.
 * Matches solid XG naming: "{SKU} - {Paint Name} - DSPIAE - 50ml".
 */
final class DspiaeClearPaintTitleResolver
{
    /** @var array<string, string> */
    private const array COLOR_NAMES = [
        'XSC-002' => 'Clear Black',
        'XSC-101' => 'Clear Red',
        'XSC-102' => 'Clear Crimson Red',
        'XSC-103' => 'Clear Electric Pink',
        'XSC-201' => 'Clear Orange',
        'XSC-202' => 'Clear Mandarin Orange Yellow',
        'XSC-203' => 'Clear Yellow',
        'XSC-204' => 'Clear Lemon Yellow',
        'XSC-301' => 'Clear Green',
        'XSC-401' => 'Clear Ice Blue',
        'XSC-402' => 'Clear Blue',
        'XSC-403' => 'Clear Turquoise',
        'XSC-501' => 'Clear Purple',
        'XSC-601' => 'Clear Amber',
        'XSC-602' => 'Clear Caramel',
        'XSC-603' => 'Clear Smoke Gray',
        'XSC-901' => 'Clear Pearl',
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
