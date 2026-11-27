<?php

declare(strict_types=1);

namespace App\Support\SpecialOrders;

final class SpecialOrderShopifyInvoiceLineTitle
{
    /** Shopify deposit draft line title (opaque; no product name). */
    public const string DEPOSIT_LINE_TITLE = 'toys';

    /** Legacy prefix on older deposit drafts (still recognized for payment matching). */
    private const string LEGACY_DEPOSIT_PREFIX = 'Deposit — ';

    private const string BALANCE_PREFIX = 'Balance — ';

    public static function forDeposit(string $baseTitle = ''): string
    {
        return self::DEPOSIT_LINE_TITLE;
    }

    public static function forBalance(string $baseTitle): string
    {
        $baseTitle = self::stripKnownPrefixes(trim($baseTitle));
        if ($baseTitle === '') {
            throw new \InvalidArgumentException('Line title or product name is required.');
        }

        return $baseTitle;
    }

    public static function isDepositLineTitle(string $lineTitle): bool
    {
        $lineTitle = trim($lineTitle);
        if ($lineTitle === '') {
            return false;
        }

        if (strcasecmp($lineTitle, self::DEPOSIT_LINE_TITLE) === 0) {
            return true;
        }

        return str_starts_with($lineTitle, self::LEGACY_DEPOSIT_PREFIX);
    }

    private static function stripKnownPrefixes(string $title): string
    {
        foreach ([self::LEGACY_DEPOSIT_PREFIX, self::BALANCE_PREFIX] as $prefix) {
            if (str_starts_with($title, $prefix)) {
                return trim(substr($title, strlen($prefix)));
            }
        }

        if (strcasecmp($title, self::DEPOSIT_LINE_TITLE) === 0) {
            return '';
        }

        return $title;
    }
}
