<?php

declare(strict_types=1);

namespace App\Services\SpecialOrders;

use App\Models\SpecialOrder;

final class SpecialOrderOfferUnlockPolicy
{
    public function assertCanUnlock(SpecialOrder $order): void
    {
        if ($order->isRejected()) {
            throw new \InvalidArgumentException('Rejected orders cannot unlock the customer offer.');
        }

        if ($order->product_received_at !== null) {
            throw new \InvalidArgumentException('Cannot unlock the offer after the product is received.');
        }

        if ($this->hasCustomerPayment($order)) {
            throw new \InvalidArgumentException('Cannot unlock the offer after a customer payment is received.');
        }

        if ($this->hasShopifyInvoice($order)) {
            throw new \InvalidArgumentException('Cannot unlock the offer while a Shopify invoice exists.');
        }
    }

    private function hasCustomerPayment(SpecialOrder $order): bool
    {
        return $order->deposit_received_at !== null
            || $order->balance_received_at !== null
            || (float) ($order->cash_received_cad ?? 0) > 0;
    }

    private function hasShopifyInvoice(SpecialOrder $order): bool
    {
        return $order->shopify_deposit_draft_order_gid !== null
            || $order->shopify_balance_draft_order_gid !== null;
    }
}
