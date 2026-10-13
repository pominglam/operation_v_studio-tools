<?php

declare(strict_types=1);

namespace App\Services\SpecialOrders;

use App\Services\PriceResearch\FxRateService;
use App\Support\SpecialOrders\SpecialOrderCurrency;
use Illuminate\Support\Carbon;

final class SpecialOrderLandedCostService
{
    public function __construct(
        private readonly FxRateService $fxRates,
    ) {}

    /**
     * @return array{
     *   landed_cost_cad: string|null,
     *   product_fx_rate_to_cad: string|null,
     *   shipping_fx_rate_to_cad: string|null,
     *   fx_rate_date: Carbon|null
     * }
     */
    public function compute(
        ?string $productAmount,
        ?string $productCurrency,
        ?string $shippingAmount,
        ?string $shippingCurrency,
        int $quantity = 1,
    ): array {
        if ($productAmount === null || $productCurrency === null || $shippingAmount === null || $shippingCurrency === null) {
            return [
                'landed_cost_cad' => null,
                'product_fx_rate_to_cad' => null,
                'shipping_fx_rate_to_cad' => null,
                'fx_rate_date' => null,
            ];
        }

        $productCurrency = SpecialOrderCurrency::frankfurterCode($productCurrency);
        $shippingCurrency = SpecialOrderCurrency::frankfurterCode($shippingCurrency);

        $productFx = $this->fxRates->rate($productCurrency, SpecialOrderCurrency::CAD);
        $shippingFx = $this->fxRates->rate($shippingCurrency, SpecialOrderCurrency::CAD);

        $quantity = max(1, $quantity);
        $unitProductCad = round((float) $productAmount * $productFx, 2);
        $unitShippingCad = round((float) $shippingAmount * $shippingFx, 2);
        $productCad = round($unitProductCad * $quantity, 2);
        $shippingCad = round($unitShippingCad * $quantity, 2);
        $landed = round($productCad + $shippingCad, 2);

        return [
            'landed_cost_cad' => number_format($landed, 2, '.', ''),
            'product_fx_rate_to_cad' => number_format($productFx, 6, '.', ''),
            'shipping_fx_rate_to_cad' => number_format($shippingFx, 6, '.', ''),
            'fx_rate_date' => Carbon::today(),
        ];
    }
}
