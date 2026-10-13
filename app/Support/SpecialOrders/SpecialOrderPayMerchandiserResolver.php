<?php

declare(strict_types=1);

namespace App\Support\SpecialOrders;

use App\Models\SpecialOrder;

/** Pay merchandiser (CAD) = landed + merchandiser commission — quote or reconciliation actuals. */
final class SpecialOrderPayMerchandiserResolver
{
    /**
     * @param  array{merchandiser_commission_cap_cad: string|null, opv_margin_cap_cad: string|null}  $caps
     */
    public static function payMerchandiserCad(SpecialOrder $order, array $caps): ?string
    {
        $quantity = SpecialOrderQuantity::fromOrder($order->quantity);
        $merchandiserCap = SpecialOrderQuantity::scaleCap($caps['merchandiser_commission_cap_cad'], $quantity);

        $landed = self::resolveLandedCostCad($order);
        if ($landed === null) {
            return null;
        }

        $merchandiserMultiplier = self::formatMultiplier($order->merchandiser_price_multiplier)
            ?? SpecialOrderCustomerPricing::DEFAULT_MERCHANDISER_MULTIPLIER;

        $commission = SpecialOrderCustomerPricing::merchandiserCommission(
            $landed,
            is_string($order->merchandiser_price_cad) ? $order->merchandiser_price_cad : null,
            is_string($order->merchandiser_commission_override_cad) ? $order->merchandiser_commission_override_cad : null,
            $merchandiserMultiplier,
            $merchandiserCap,
        );
        if ($commission === null) {
            return null;
        }

        return number_format((float) $landed + (float) $commission, 2, '.', '');
    }

    /**
     * @param  array{merchandiser_commission_cap_cad: string|null, opv_margin_cap_cad: string|null}  $caps
     */
    public static function missingPayAmountReason(SpecialOrder $order, array $caps): ?string
    {
        return self::payMerchandiserCad($order, $caps) === null
            ? (self::resolveLandedCostCad($order) === null
                ? 'Merchandiser quote — landed cost (product + shipping)'
                : 'Merchandiser quote — commission')
            : null;
    }

    private static function resolveLandedCostCad(SpecialOrder $order): ?string
    {
        $actual = is_string($order->actual_landed_cost_cad) ? trim($order->actual_landed_cost_cad) : '';
        if ($actual !== '' && is_numeric($actual) && (float) $actual > 0) {
            return number_format((float) $actual, 2, '.', '');
        }

        $quoted = is_string($order->landed_cost_cad) ? trim($order->landed_cost_cad) : '';
        if ($quoted === '' || ! is_numeric($quoted) || (float) $quoted <= 0) {
            return null;
        }

        return number_format((float) $quoted, 2, '.', '');
    }

    private static function formatMultiplier(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return SpecialOrderCustomerPricing::normalizeMultiplier((string) $value);
    }
}
