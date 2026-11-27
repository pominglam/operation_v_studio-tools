<?php

declare(strict_types=1);

namespace App\Support\Shopify\Admin\Orders;

final class ShopifyOrderGraphQlLineMoney
{
    /**
     * Line total in shop currency after discounts (what the customer paid for that line).
     *
     * @param  array<string, mixed>  $lineNode
     */
    public static function discountedTotalShopAmount(array $lineNode): ?string
    {
        $fromDiscounted = self::shopMoneyAmount($lineNode['discountedTotalSet'] ?? null);
        if ($fromDiscounted !== null) {
            return $fromDiscounted;
        }

        $unit = self::shopMoneyAmount($lineNode['originalUnitPriceSet'] ?? null);
        if ($unit === null) {
            return null;
        }

        $qty = isset($lineNode['quantity']) && is_numeric($lineNode['quantity'])
            ? max(0, (int) $lineNode['quantity'])
            : 0;
        if ($qty <= 0) {
            return null;
        }

        return number_format((float) $unit * $qty, 2, '.', '');
    }

    private static function shopMoneyAmount(mixed $priceSet): ?string
    {
        if (! is_array($priceSet)) {
            return null;
        }

        $money = $priceSet['shopMoney'] ?? null;
        if (! is_array($money)) {
            return null;
        }

        $amount = is_string($money['amount'] ?? null) ? trim($money['amount']) : '';
        if ($amount === '' || ! is_numeric($amount)) {
            return null;
        }

        return number_format((float) $amount, 2, '.', '');
    }
}
