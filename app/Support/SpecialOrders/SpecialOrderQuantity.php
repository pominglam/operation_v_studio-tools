<?php

declare(strict_types=1);

namespace App\Support\SpecialOrders;

final class SpecialOrderQuantity
{
    public const DEFAULT = 1;

    public const MIN = 1;

    public const MAX = 999;

    public static function normalize(mixed $value): int
    {
        if ($value === null || $value === '') {
            return self::DEFAULT;
        }

        if (! is_numeric($value)) {
            throw new \InvalidArgumentException('Quantity must be a whole number.');
        }

        $asFloat = (float) $value;
        $quantity = (int) $asFloat;
        if ($asFloat !== (float) $quantity) {
            throw new \InvalidArgumentException('Quantity must be a whole number.');
        }
        if ($quantity < self::MIN || $quantity > self::MAX) {
            throw new \InvalidArgumentException('Quantity must be between 1 and 999.');
        }

        return $quantity;
    }

    public static function fromOrder(mixed $value): int
    {
        if (! is_numeric($value)) {
            return self::DEFAULT;
        }

        return max(self::MIN, (int) $value);
    }

    public static function scaleCap(?string $capCad, int $quantity): ?string
    {
        if ($capCad === null || $capCad === '') {
            return null;
        }

        $quantity = max(self::MIN, $quantity);
        if ($quantity === 1) {
            return number_format((float) $capCad, 2, '.', '');
        }

        return number_format((float) $capCad * $quantity, 2, '.', '');
    }
}
