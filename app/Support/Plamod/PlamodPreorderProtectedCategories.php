<?php

declare(strict_types=1);

namespace App\Support\Plamod;

/**
 * Categories imported from the Plamod preorders hub "Plastic Model Kits" filter
 * must stay on the default pick list (operator hides figures via finer facets).
 *
 * @see docs/features/screens/preorders.md
 */
final class PlamodPreorderProtectedCategories
{
    /** @var array<int, string> */
    private const HUB_PLASTIC_MODEL_KITS_EXACT = [
        'Plastic Model Kits',
        'Plastic Model Kit',
        'Plastic Kit',
        'Plastic Kits',
        'Plastic Models',
        'Snap Scene',
        'Scale Kit',
        'M.S.G',
        'BRICKROID',
        'Moderoid',
        'Warhammer 40K',
    ];

    public static function isHubPlasticModelKitCategory(?string $category): bool
    {
        if ($category === null) {
            return false;
        }

        $trimmed = trim($category);
        if ($trimmed === '') {
            return false;
        }

        foreach (self::HUB_PLASTIC_MODEL_KITS_EXACT as $exact) {
            if (strcasecmp($exact, $trimmed) === 0) {
                return true;
            }
        }

        $lower = strtolower($trimmed);

        return str_starts_with($lower, 'plastic model kit')
            || str_starts_with($lower, 'plastic kit')
            || $lower === 'plastic models';
    }

    /**
     * @param  array<int, string>  $excluded
     * @return array<int, string>
     */
    public static function filterExcluded(array $excluded): array
    {
        $kept = [];
        foreach ($excluded as $category) {
            if (! is_string($category)) {
                continue;
            }
            $v = trim($category);
            if ($v === '' || self::isHubPlasticModelKitCategory($v)) {
                continue;
            }
            $kept[] = $v;
        }

        return array_values(array_unique($kept));
    }
}
