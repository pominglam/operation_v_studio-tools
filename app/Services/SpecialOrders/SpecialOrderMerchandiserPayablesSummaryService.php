<?php

declare(strict_types=1);

namespace App\Services\SpecialOrders;

use App\Models\SpecialOrder;
use App\Support\SpecialOrders\SpecialOrderCustomerCollectedCadResolver;
use App\Support\SpecialOrders\SpecialOrderPayMerchandiserResolver;
use Illuminate\Database\Eloquent\Builder;

final class SpecialOrderMerchandiserPayablesSummaryService
{
    public function __construct(
        private readonly SpecialOrderPricingCapsService $pricingCaps,
    ) {}

    /**
     * @return array{
     *     order_count: int,
     *     unit_count: int,
     *     pay_merchandiser_cad_total: string,
     *     missing_pay_amount_count: int,
     *     missing_pay_amount_reasons: array<string, int>,
     *     customer_collected_cad_total: string,
     * }
     */
    public function summarizeCommittedOrdered(): array
    {
        $caps = $this->pricingCaps->getCaps();
        $orders = $this->committedOrderedQuery()->get();
        $shopifyPayments = SpecialOrderCustomerCollectedCadResolver::preload($orders);

        $orderCount = 0;
        $unitCount = 0;
        $payTotal = 0.0;
        $missingPay = 0;
        /** @var array<string, int> $missingReasons */
        $missingReasons = [];
        $collectedTotal = 0.0;

        foreach ($orders as $order) {
            assert($order instanceof SpecialOrder);
            $orderCount++;
            $unitCount += max(1, (int) $order->quantity);
            $collectedTotal += SpecialOrderCustomerCollectedCadResolver::resolve($order, $shopifyPayments);

            $pay = SpecialOrderPayMerchandiserResolver::payMerchandiserCad($order, $caps);
            if ($pay === null) {
                $missingPay++;
                $reason = SpecialOrderPayMerchandiserResolver::missingPayAmountReason($order, $caps);
                if (is_string($reason) && $reason !== '') {
                    $missingReasons[$reason] = ($missingReasons[$reason] ?? 0) + 1;
                }

                continue;
            }

            $payTotal += (float) $pay;
        }

        return [
            'order_count' => $orderCount,
            'unit_count' => $unitCount,
            'pay_merchandiser_cad_total' => number_format($payTotal, 2, '.', ''),
            'missing_pay_amount_count' => $missingPay,
            'missing_pay_amount_reasons' => $missingReasons,
            'customer_collected_cad_total' => number_format($collectedTotal, 2, '.', ''),
        ];
    }

    /** Merchandiser ordered, not rejected, not Done (paid in full + in hand). */
    private function committedOrderedQuery(): Builder
    {
        return SpecialOrder::query()
            ->whereNotNull('merchandiser_ordered_at')
            ->whereNull('rejected_at')
            ->where(function (Builder $query): void {
                $query->whereNull('balance_received_at')
                    ->orWhereNull('product_received_at');
            });
    }
}
