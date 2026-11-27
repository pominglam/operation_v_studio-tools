<?php

declare(strict_types=1);

namespace App\Services\Products;

use App\Models\Product;

final class LatestArrivalAutoMarkPolicy
{
    /**
     * Whether this product belongs in Latest Arrivals auto-mark and
     * PO "Push to Shopify — Latest Arrivals order" (preview + push queue).
     *
     * Latest Arrivals is model-kit only: tools, accessories (action bases / option parts),
     * paints, and supplies stay off this path (push those from Products).
     */
    public function shouldAutoMarkLatestArrival(Product $product): bool
    {
        $department = mb_strtolower(trim((string) ($product->department ?? '')));

        /** @var array<int, string> $includeDepartments */
        $includeDepartments = config('latest_arrival.include_departments_for_auto_latest_arrival', ['model kits']);
        if ($department !== '' && $includeDepartments !== []) {
            if (! $this->valueInList($department, $includeDepartments)) {
                return false;
            }
        } elseif ($department !== '' && $this->isExcluded($department, 'exclude_departments_from_auto_latest_arrival')) {
            return false;
        }

        $accessoryKind = mb_strtolower(trim((string) ($product->accessory_kind ?? '')));
        if ($accessoryKind !== '') {
            return false;
        }

        $mainType = mb_strtolower(trim((string) ($product->main_type ?? '')));
        if ($mainType !== '' && $this->isExcluded($mainType, 'exclude_main_types_from_auto_latest_arrival')) {
            return false;
        }

        return true;
    }

    /**
     * @param  non-empty-string  $configKey
     */
    private function isExcluded(string $value, string $configKey): bool
    {
        /** @var array<int, string> $excluded */
        $excluded = config('latest_arrival.'.$configKey, []);

        return $this->valueInList($value, $excluded);
    }

    /**
     * @param  array<int, string>  $list
     */
    private function valueInList(string $value, array $list): bool
    {
        foreach ($list as $candidate) {
            if ($value === mb_strtolower(trim((string) $candidate))) {
                return true;
            }
        }

        return false;
    }
}
