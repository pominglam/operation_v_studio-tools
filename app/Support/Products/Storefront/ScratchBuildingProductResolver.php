<?php

declare(strict_types=1);

namespace App\Support\Products\Storefront;

use App\Models\Product;

final class ScratchBuildingProductResolver
{
    /** @var list<string> */
    private const PLA_PLATE_SKUS = [
        'PC-03GY',
        'PC-05GY',
        'PC-08GY',
        'PC-10GY',
    ];

    public function belongsToScratchBuildingDepartment(Product $product): bool
    {
        $sku = strtoupper(trim((string) $product->sku));
        if (in_array($sku, self::PLA_PLATE_SKUS, true)) {
            return true;
        }

        $description = mb_strtolower(trim((string) $product->description));

        return str_contains($description, 'pla plate')
            || str_contains($description, 'pla-plate')
            || str_contains($description, 'plastic card for modelling')
            || str_contains($description, 'styrene sheet');
    }

    public function resolveType(Product $product): ?string
    {
        return $this->belongsToScratchBuildingDepartment($product) ? 'pla-plate' : null;
    }
}
