<?php

declare(strict_types=1);

namespace App\Support\Storefront;

use App\Support\Products\Storefront\ModelKitCollectionFilterProfileCatalog;

final class StorefrontSearchShelfSlotResolver
{
    public static function slotForHandle(string $handle): ?string
    {
        if (str_starts_with($handle, 'gundam-') || $handle === 'g-gundam') {
            return 'series';
        }

        $profiles = ModelKitCollectionFilterProfileCatalog::handlesByProfile();
        $profile = $profiles[$handle] ?? null;

        return match ($profile) {
            'franchise-leaf', 'franchise-rollup' => 'franchise',
            'brand-leaf' => 'brand',
            'series-leaf' => 'series',
            'subline-shelf', 'grade-shelf', 'line-hub', '30mm-hub', '30mm-leaf' => self::legacyGradeOrBrandSlot($handle),
            default => self::legacyGradeOrBrandSlot($handle),
        };
    }

    private static function legacyGradeOrBrandSlot(string $handle): ?string
    {
        if (in_array($handle, ['snaa', 'kotobukiya', 'moderoid', 'plamax', 'mechatrowego', 'figure-rise'], true)) {
            return 'brand';
        }

        if (str_contains($handle, '30-minutes') || $handle === '30mm') {
            return 'line';
        }

        if ($handle === 'mgex' || preg_match('/^(entry-grade|high-grade|real-grade|perfect-grade|master-grade|mg-|sd-|hg-|re-100|full-mechanics|mega-size|gunpla-option|action-base)/', $handle) === 1) {
            return 'grade';
        }

        return null;
    }
}
