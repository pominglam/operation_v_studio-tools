<?php

declare(strict_types=1);

namespace App\Services\SpecialOrders;

use App\Models\SpecialOrder;
use App\Support\SpecialOrders\SpecialOrderCurrency;
use App\Support\SpecialOrders\SpecialOrderQuantity;
use App\Support\SpecialOrders\SpecialOrderShippingCost;

final class SpecialOrderShippingStampService
{
    public function __construct(
        private readonly SpecialOrderLandedCostService $landedCost,
        private readonly SpecialOrderPricingCapsService $pricingCaps,
    ) {}

    /**
     * Refresh quote shipping CAD / FX stamps from current quote amounts before freeze-on-lock.
     *
     * @return array<string, mixed>
     */
    public function finalizeQuoteShippingStamps(SpecialOrder $order): array
    {
        if ($order->shipping_cost_amount === null || $order->shipping_cost_currency === null) {
            return [];
        }

        $costs = $this->landedCost->compute(
            is_string($order->product_cost_amount) ? $order->product_cost_amount : null,
            is_string($order->product_cost_currency) ? $order->product_cost_currency : null,
            $order->shipping_cost_amount,
            $order->shipping_cost_currency,
            SpecialOrderQuantity::fromOrder($order->quantity),
        );

        $attributes = [
            'landed_cost_cad' => $costs['landed_cost_cad'],
            'product_fx_rate_to_cad' => $costs['product_fx_rate_to_cad'],
            'shipping_fx_rate_to_cad' => $costs['shipping_fx_rate_to_cad'],
            'shipping_cost_cad' => $costs['shipping_cost_cad'],
            'fx_rate_date' => $costs['fx_rate_date'],
        ];

        if (
            SpecialOrderShippingCost::normalizeMode($order->shipping_cost_input_mode) === SpecialOrderShippingCost::MODE_WEIGHT
            && $order->shipping_cost_per_kg_cny === null
        ) {
            $attributes['shipping_cost_per_kg_cny'] = $this->pricingCaps->getCaps()['default_shipping_cost_per_kg_cny'];
        }

        return $attributes;
    }

    /**
     * Copy merchandiser quote costs into reconciliation actuals when actuals are still unset.
     *
     * @return array<string, mixed>
     */
    public function seedReconciliationFromQuoteAttributes(SpecialOrder $order): array
    {
        $attributes = [];

        $actualProductAmount = $order->actual_product_cost_amount;
        $actualProductCurrency = $order->actual_product_cost_currency;
        $actualShippingAmount = $order->actual_shipping_cost_amount;
        $actualShippingCurrency = $order->actual_shipping_cost_currency;

        if ($actualProductAmount === null && $order->product_cost_amount !== null) {
            $attributes['actual_product_cost_amount'] = $order->product_cost_amount;
            $attributes['actual_product_cost_currency'] = $order->product_cost_currency ?? SpecialOrderCurrency::CNY;
            $actualProductAmount = $attributes['actual_product_cost_amount'];
            $actualProductCurrency = $attributes['actual_product_cost_currency'];
        }

        if ($actualShippingAmount === null && $order->shipping_cost_amount !== null) {
            $mode = SpecialOrderShippingCost::normalizeMode($order->shipping_cost_input_mode);
            $attributes['actual_shipping_cost_amount'] = $order->shipping_cost_amount;
            $attributes['actual_shipping_cost_currency'] = $order->shipping_cost_currency ?? SpecialOrderCurrency::CNY;
            $attributes['actual_shipping_cost_input_mode'] = $mode;
            $attributes['actual_shipping_weight_kg'] = $order->shipping_weight_kg;
            $attributes['actual_shipping_cost_per_kg_cny'] = $order->shipping_cost_per_kg_cny
                ?? ($mode === SpecialOrderShippingCost::MODE_WEIGHT
                    ? $this->pricingCaps->getCaps()['default_shipping_cost_per_kg_cny']
                    : null);
            $actualShippingAmount = $attributes['actual_shipping_cost_amount'];
            $actualShippingCurrency = $attributes['actual_shipping_cost_currency'];
        }

        if ($attributes === []) {
            return [];
        }

        $actualCosts = $this->landedCost->compute(
            is_string($actualProductAmount) ? $actualProductAmount : null,
            is_string($actualProductCurrency) ? $actualProductCurrency : null,
            is_string($actualShippingAmount) ? $actualShippingAmount : null,
            is_string($actualShippingCurrency) ? $actualShippingCurrency : null,
            SpecialOrderQuantity::fromOrder($order->quantity),
        );

        return array_merge($attributes, [
            'actual_landed_cost_cad' => $actualCosts['landed_cost_cad'],
            'actual_product_fx_rate_to_cad' => $actualCosts['product_fx_rate_to_cad'],
            'actual_shipping_fx_rate_to_cad' => $actualCosts['shipping_fx_rate_to_cad'],
            'actual_shipping_cost_cad' => $actualCosts['shipping_cost_cad']
                ?? $order->shipping_cost_cad,
            'actual_fx_rate_date' => $actualCosts['fx_rate_date'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function quoteLandedAttributes(
        SpecialOrder $order,
        ?string $productAmount,
        ?string $productCurrency,
        ?string $shippingAmount,
        ?string $shippingCurrency,
        int $quantity,
    ): array {
        if ($order->isOfferLocked()) {
            return $this->landedCost->computeWithFrozenShippingCad(
                $productAmount,
                $productCurrency,
                is_string($order->shipping_cost_cad) ? $order->shipping_cost_cad : null,
                is_string($order->shipping_fx_rate_to_cad) ? $order->shipping_fx_rate_to_cad : null,
                $quantity,
            );
        }

        return $this->landedCost->compute(
            $productAmount,
            $productCurrency,
            $shippingAmount,
            $shippingCurrency,
            $quantity,
        );
    }

    public function maintenanceRatePerKgCny(): string
    {
        return $this->pricingCaps->getCaps()['default_shipping_cost_per_kg_cny'];
    }
}
