<?php

declare(strict_types=1);

namespace App\Support\SpecialOrders;

use App\Models\Shopify\ShopifyOrder;
use App\Models\SpecialOrder;
use Illuminate\Support\Collection;

final class SpecialOrderCustomerCollectedCadResolver
{
    /**
     * @param  Collection<int, SpecialOrder>  $orders
     */
    public static function preload(Collection $orders): SpecialOrderShopifyInvoicePaymentIndex
    {
        return SpecialOrderShopifyInvoicePaymentIndex::build(
            $orders->pluck('shopify_customer_gid'),
        );
    }

    public static function resolve(SpecialOrder $order, SpecialOrderShopifyInvoicePaymentIndex $shopifyPayments): float
    {
        $customerPrice = is_string($order->customer_price_cad) ? trim($order->customer_price_cad) : '';
        $priceCap = ($customerPrice !== '' && is_numeric($customerPrice))
            ? max(0.0, (float) $customerPrice)
            : null;

        $fromErp = self::fromErpMilestones($order, $priceCap);
        $fromShopify = self::fromShopifyPaidInvoices($order, $shopifyPayments, $priceCap);

        $collected = max($fromErp, $fromShopify);
        if ($priceCap !== null) {
            $collected = min($priceCap, $collected);
        }

        return $collected;
    }

    private static function fromErpMilestones(SpecialOrder $order, ?float $priceCap): float
    {
        if ($order->balance_received_at !== null && $priceCap !== null) {
            return $priceCap;
        }

        $cash = is_string($order->cash_received_cad) ? trim($order->cash_received_cad) : '';
        if ($cash !== '' && is_numeric($cash)) {
            return max(0.0, (float) $cash);
        }

        if ($order->deposit_received_at !== null) {
            $deposit = SpecialOrderCustomerPricing::depositAmount(
                is_string($order->customer_price_cad) ? $order->customer_price_cad : null,
                is_string($order->deposit_percent) ? $order->deposit_percent : null,
                is_string($order->deposit_amount_override_cad) ? $order->deposit_amount_override_cad : null,
            );
            if ($deposit !== null && (float) $deposit > 0) {
                return (float) $deposit;
            }
        }

        return 0.0;
    }

    private static function fromShopifyPaidInvoices(
        SpecialOrder $order,
        SpecialOrderShopifyInvoicePaymentIndex $shopifyPayments,
        ?float $priceCap,
    ): float {
        $productName = is_string($order->product_name) ? trim($order->product_name) : '';
        if ($productName === '') {
            return 0.0;
        }

        $depositDue = SpecialOrderCustomerPricing::depositAmount(
            is_string($order->customer_price_cad) ? $order->customer_price_cad : null,
            is_string($order->deposit_percent) ? $order->deposit_percent : null,
            is_string($order->deposit_amount_override_cad) ? $order->deposit_amount_override_cad : null,
        );
        $balanceDue = SpecialOrderCustomerPricing::balance(
            is_string($order->customer_price_cad) ? $order->customer_price_cad : null,
            is_string($order->deposit_percent) ? $order->deposit_percent : null,
            is_string($order->deposit_amount_override_cad) ? $order->deposit_amount_override_cad : null,
        );

        $depositPaid = 0.0;
        $balancePaid = 0.0;

        foreach ($shopifyPayments->forCustomer($order->shopify_customer_gid) as $shopifyOrder) {
            if (self::matchesDeposit($shopifyOrder, $productName, $depositDue)) {
                $depositPaid = max($depositPaid, self::subtotal($shopifyOrder));
            }

            if (self::matchesBalance($shopifyOrder, $productName, $balanceDue)) {
                $balancePaid = max($balancePaid, self::subtotal($shopifyOrder));
            }
        }

        $total = $depositPaid + $balancePaid;
        if ($priceCap !== null) {
            $total = min($priceCap, $total);
        }

        return $total;
    }

    private static function matchesDeposit(
        ShopifyOrder $shopifyOrder,
        string $productName,
        ?string $depositDue,
    ): bool {
        if (! SpecialOrderShopifyInvoicePaymentIndex::isDepositInvoiceOrder($shopifyOrder)) {
            return false;
        }

        if (! self::amountMatches($shopifyOrder, $depositDue)) {
            return false;
        }

        return self::lineTitleMatchesProduct($shopifyOrder, $productName, 'deposit');
    }

    private static function matchesBalance(
        ShopifyOrder $shopifyOrder,
        string $productName,
        ?string $balanceDue,
    ): bool {
        if (! SpecialOrderShopifyInvoicePaymentIndex::isBalanceInvoiceOrder($shopifyOrder)) {
            return false;
        }

        if (! self::amountMatches($shopifyOrder, $balanceDue)) {
            return false;
        }

        return self::lineTitleMatchesProduct($shopifyOrder, $productName, 'balance');
    }

    private static function amountMatches(ShopifyOrder $shopifyOrder, ?string $expectedCad): bool
    {
        if ($expectedCad === null || ! is_numeric($expectedCad)) {
            return false;
        }

        $subtotal = self::subtotal($shopifyOrder);
        if ($subtotal <= 0) {
            return false;
        }

        return abs($subtotal - (float) $expectedCad) <= 0.02;
    }

    private static function lineTitleMatchesProduct(ShopifyOrder $shopifyOrder, string $productName, string $kind): bool
    {
        $lineTitle = SpecialOrderShopifyInvoicePaymentIndex::lineTitle($shopifyOrder);
        if ($lineTitle === '') {
            return false;
        }

        if ($kind === 'deposit') {
            // New drafts are titled "toys"; legacy drafts used "Deposit — {product}".
            if (SpecialOrderShopifyInvoiceLineTitle::isDepositLineTitle($lineTitle)) {
                if (strcasecmp($lineTitle, SpecialOrderShopifyInvoiceLineTitle::DEPOSIT_LINE_TITLE) === 0) {
                    return true;
                }

                return str_contains(strtolower($lineTitle), strtolower($productName));
            }

            return false;
        }

        try {
            $expected = SpecialOrderShopifyInvoiceLineTitle::forBalance($productName);
        } catch (\InvalidArgumentException) {
            return false;
        }

        if (strcasecmp($lineTitle, $expected) === 0) {
            return true;
        }

        return str_contains(strtolower($lineTitle), strtolower($productName));
    }

    private static function subtotal(ShopifyOrder $shopifyOrder): float
    {
        $amount = $shopifyOrder->subtotal_shop_amount;

        return is_numeric($amount) ? max(0.0, (float) $amount) : 0.0;
    }
}
