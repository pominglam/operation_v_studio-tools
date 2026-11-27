<?php

declare(strict_types=1);

namespace App\Support\Plamod;

final class PlamodWatchStockState
{
    public const string IN_STOCK = 'in_stock';

    public const string OUT_OF_STOCK = 'out_of_stock';

    public const string PREORDER_ONLY = 'preorder_only';

    public const string UNKNOWN = 'unknown';

    public static function normalize(?string $raw): string
    {
        $value = strtolower(trim((string) $raw));

        return match ($value) {
            self::IN_STOCK, 'instock', 'in-stock' => self::IN_STOCK,
            self::PREORDER_ONLY, 'preorder', 'pre-order' => self::PREORDER_ONLY,
            self::OUT_OF_STOCK, 'out', 'oos' => self::OUT_OF_STOCK,
            default => self::UNKNOWN,
        };
    }

    public static function isInStock(string $state): bool
    {
        return self::normalize($state) === self::IN_STOCK;
    }

    /**
     * Notify when Plamod stock becomes orderable (in-stock signal).
     */
    public static function shouldNotifyTransition(?string $previous, string $current): bool
    {
        if (! self::isInStock($current)) {
            return false;
        }

        $prev = $previous === null || trim($previous) === ''
            ? null
            : self::normalize($previous);

        if ($prev === self::IN_STOCK) {
            return false;
        }

        return true;
    }
}
