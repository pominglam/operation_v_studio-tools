<?php

declare(strict_types=1);

namespace App\Support\StorePreorders;

final class StorePreorderCloseMode
{
    public const string WINDOW = 'window';

    public const string UNTIL_SOLD = 'until_sold';

    public const int ON_DEMAND_MISS_LIMIT = 2;

    public const int ON_DEMAND_ETA_DAYS = 21;

    /** @var list<string> */
    public const array ALL = [self::WINDOW, self::UNTIL_SOLD];

    public static function normalize(?string $value): string
    {
        $trimmed = strtolower(trim((string) $value));

        return in_array($trimmed, self::ALL, true) ? $trimmed : self::WINDOW;
    }

    public static function isUntilSold(?string $value): bool
    {
        return self::normalize($value) === self::UNTIL_SOLD;
    }
}
