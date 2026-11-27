<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Services\Products\ProductNotArrivedQtyService;
use App\Support\Products\Storefront\ModelKitSdSublineResolver;
use App\Support\Products\StorePreorderCatalogExclusion;
use Illuminate\Support\Facades\DB;

final class InventoryByMainTypeReportService
{
    /** Receipts newer than this are excluded from the mature sold-% view. */
    public const RECEIVED_MATURITY_DAYS = 28;

    public function __construct(
        private readonly ProductNotArrivedQtyService $notArrivedQty,
        private readonly ModelKitSdSublineResolver $sdSubline,
    ) {}

    /**
     * @return array{
     *     data_source: string,
     *     scope: string,
     *     currency: string,
     *     received_maturity_days: int,
     *     rows: list<array<string, mixed>>,
     *     totals: array<string, int|string>,
     *     not_arrived_includes_draft_pos: bool
     * }
     */
    public function report(): array
    {
        $notArrivedExpr = $this->notArrivedQty->sqlExpressionForProductsGrid();
        $includesDraftPos = $this->notArrivedQty->productsGridIncludesDraftPurchaseOrders();
        $receivedQtyExpr = $this->totalReceivedQtyExpression();
        $maturityCutoff = $this->maturityCutoffDate();
        $receivedRecentExpr = $this->receivedQtyExpression("po.received_date > '{$maturityCutoff}'");
        $receivedMatureExpr = $this->receivedQtyExpression("po.received_date <= '{$maturityCutoff}'");
        $soldQtyExpr = $this->nonNegativeExpression(
            "({$receivedQtyExpr}) - coalesce(products.available_qty, 0)",
        );
        $soldMatureExpr = $this->matureSoldQtyExpression($receivedMatureExpr, $receivedRecentExpr);
        $soldRevenueExpr = $this->soldRevenueFromOrdersExpression();
        $sublineExpr = $this->sdSubline->sqlExpression();

        $productsQuery = DB::table('products')->whereNull('archived_at');
        StorePreorderCatalogExclusion::applyToBaseQuery($productsQuery);

        $rawRows = $productsQuery
            ->selectRaw("COALESCE(NULLIF(TRIM(department), ''), '') as main_type")
            ->selectRaw("COALESCE(NULLIF(TRIM(department), ''), '') as department")
            ->selectRaw("COALESCE(NULLIF(TRIM(product_line), ''), '') as product_line")
            ->selectRaw("COALESCE(NULLIF(TRIM(workshop_shelf), ''), '') as workshop_shelf")
            ->selectRaw("COALESCE(NULLIF(TRIM(grade), ''), '') as grade")
            ->selectRaw($sublineExpr.' as subline')
            ->selectRaw("COALESCE(NULLIF(TRIM(series), ''), '') as series")
            ->selectRaw("COALESCE(NULLIF(TRIM(accessory_kind), ''), '') as accessory_kind")
            ->selectRaw('COUNT(*) as catalog_skus')
            ->selectRaw('SUM(CASE WHEN available_qty > 0 THEN 1 ELSE 0 END) as skus_on_hand')
            ->selectRaw('SUM(CASE WHEN available_qty > 0 THEN available_qty ELSE 0 END) as quantity_on_hand')
            ->selectRaw("SUM(CASE WHEN ({$notArrivedExpr}) > 0 THEN 1 ELSE 0 END) as not_arrived_skus")
            ->selectRaw("SUM({$notArrivedExpr}) as not_arrived")
            ->selectRaw(
                'SUM(CASE WHEN available_qty > 0 AND latest_landed_unit_cost IS NOT NULL '
                .'THEN available_qty * latest_landed_unit_cost ELSE 0 END) as estimated_landed_value',
            )
            ->selectRaw(
                'SUM(CASE WHEN latest_landed_unit_cost IS NOT NULL '
                ."THEN ({$notArrivedExpr}) * latest_landed_unit_cost ELSE 0 END) as estimated_not_landed_value",
            )
            ->selectRaw(
                'SUM(CASE WHEN available_qty > 0 AND latest_landed_unit_cost IS NULL THEN 1 ELSE 0 END) '
                .'as skus_missing_landed_cost',
            )
            ->selectRaw("SUM({$receivedQtyExpr}) as units_received")
            ->selectRaw("SUM({$soldQtyExpr}) as units_sold")
            ->selectRaw("SUM({$receivedMatureExpr}) as units_received_mature")
            ->selectRaw("SUM({$soldMatureExpr}) as units_sold_mature")
            ->selectRaw(
                'SUM(CASE WHEN latest_landed_unit_cost IS NOT NULL '
                ."THEN ({$receivedQtyExpr}) * latest_landed_unit_cost ELSE 0 END) as received_cost_value",
            )
            ->selectRaw(
                'SUM(CASE WHEN latest_landed_unit_cost IS NOT NULL '
                ."THEN ({$soldQtyExpr}) * latest_landed_unit_cost ELSE 0 END) as sold_cost_value",
            )
            ->selectRaw("SUM({$soldRevenueExpr}) as sold_revenue_value")
            ->groupBy(
                'main_type',
                'department',
                'product_line',
                'workshop_shelf',
                'grade',
                'series',
                'accessory_kind',
            )
            ->groupBy(DB::raw($sublineExpr))
            ->orderByDesc('quantity_on_hand')
            ->orderBy('department')
            ->orderBy('grade')
            ->orderBy('series')
            ->get()
            ->all();

        return $this->assembleReport($rawRows, $includesDraftPos);
    }

    /**
     * @param  list<object>  $rawRows
     * @return array{
     *     data_source: string,
     *     scope: string,
     *     currency: string,
     *     received_maturity_days: int,
     *     rows: list<array<string, mixed>>,
     *     totals: array<string, int|string>,
     *     not_arrived_includes_draft_pos: bool
     * }
     */
    private function assembleReport(array $rawRows, bool $includesDraftPos): array
    {
        $rows = [];
        $totals = $this->emptyTotals();
        $moneyKeys = [
            'estimated_landed_value',
            'estimated_not_landed_value',
            'received_cost_value',
            'sold_cost_value',
            'sold_revenue_value',
        ];
        $moneyCents = array_fill_keys($moneyKeys, 0);

        foreach ($rawRows as $rawRow) {
            $row = $this->mapRawRow($rawRow);
            $rows[] = $row;

            foreach ($totals as $key => $value) {
                if (is_int($value)) {
                    $totals[$key] = $value + (int) $row[$key];
                }
            }

            foreach ($moneyKeys as $moneyKey) {
                $moneyCents[$moneyKey] += $this->moneyToCents((string) $row[$moneyKey]);
            }
        }

        foreach ($moneyKeys as $moneyKey) {
            $totals[$moneyKey] = $this->money2FromCents($moneyCents[$moneyKey]);
        }

        return [
            'data_source' => 'products',
            'scope' => 'active_products_on_hand_available_qty',
            'currency' => 'CAD',
            'received_maturity_days' => self::RECEIVED_MATURITY_DAYS,
            'rows' => $rows,
            'totals' => $totals,
            'not_arrived_includes_draft_pos' => $includesDraftPos,
        ];
    }

    /**
     * @return array<string, int|string>
     */
    private function emptyTotals(): array
    {
        return [
            'catalog_skus' => 0,
            'skus_on_hand' => 0,
            'quantity_on_hand' => 0,
            'not_arrived_skus' => 0,
            'not_arrived' => 0,
            'estimated_landed_value' => '0.00',
            'estimated_not_landed_value' => '0.00',
            'skus_missing_landed_cost' => 0,
            'units_received' => 0,
            'units_sold' => 0,
            'units_received_mature' => 0,
            'units_sold_mature' => 0,
            'received_cost_value' => '0.00',
            'sold_cost_value' => '0.00',
            'sold_revenue_value' => '0.00',
        ];
    }

    /**
     * @param  object{
     *     main_type: mixed,
     *     department: mixed,
     *     product_line: mixed,
     *     workshop_shelf: mixed,
     *     grade: mixed,
     *     subline: mixed,
     *     series: mixed,
     *     accessory_kind: mixed,
     *     catalog_skus: mixed,
     *     skus_on_hand: mixed,
     *     quantity_on_hand: mixed,
     *     not_arrived_skus: mixed,
     *     not_arrived: mixed,
     *     estimated_landed_value: mixed,
     *     estimated_not_landed_value: mixed,
     *     skus_missing_landed_cost: mixed,
     *     units_received: mixed,
     *     units_sold: mixed,
     *     units_received_mature: mixed,
     *     units_sold_mature: mixed,
     *     received_cost_value: mixed,
     *     sold_cost_value: mixed,
     *     sold_revenue_value: mixed
     * }  $rawRow
     * @return array<string, int|string>
     */
    private function mapRawRow(object $rawRow): array
    {
        $landedCents = $this->moneyToCents((string) ($rawRow->estimated_landed_value ?? '0'));
        $notLandedCents = $this->moneyToCents((string) ($rawRow->estimated_not_landed_value ?? '0'));
        $receivedCostCents = $this->moneyToCents((string) ($rawRow->received_cost_value ?? '0'));
        $soldCostCents = $this->moneyToCents((string) ($rawRow->sold_cost_value ?? '0'));
        $soldRevenueCents = $this->moneyToCents((string) ($rawRow->sold_revenue_value ?? '0'));
        $categoryLabel = $this->categoryLabelForRow($rawRow);

        return [
            // Legacy keys kept for SPA sort compatibility; values are canonical category labels.
            'type' => $categoryLabel,
            'type_label' => $categoryLabel === '' ? '(unset)' : $categoryLabel,
            'main_type' => (string) $rawRow->main_type,
            'department' => (string) $rawRow->department,
            'product_line' => (string) $rawRow->product_line,
            'workshop_shelf' => (string) $rawRow->workshop_shelf,
            'grade' => (string) $rawRow->grade,
            'subline' => (string) $rawRow->subline,
            'series' => (string) $rawRow->series,
            'accessory_kind' => (string) $rawRow->accessory_kind,
            'catalog_skus' => (int) $rawRow->catalog_skus,
            'skus_on_hand' => (int) $rawRow->skus_on_hand,
            'quantity_on_hand' => (int) $rawRow->quantity_on_hand,
            'not_arrived_skus' => (int) $rawRow->not_arrived_skus,
            'not_arrived' => max(0, (int) $rawRow->not_arrived),
            'estimated_landed_value' => $this->money2FromCents($landedCents),
            'estimated_not_landed_value' => $this->money2FromCents($notLandedCents),
            'skus_missing_landed_cost' => (int) $rawRow->skus_missing_landed_cost,
            'units_received' => max(0, (int) $rawRow->units_received),
            'units_sold' => max(0, (int) $rawRow->units_sold),
            'units_received_mature' => max(0, (int) $rawRow->units_received_mature),
            'units_sold_mature' => max(0, (int) $rawRow->units_sold_mature),
            'received_cost_value' => $this->money2FromCents($receivedCostCents),
            'sold_cost_value' => $this->money2FromCents($soldCostCents),
            'sold_revenue_value' => $this->money2FromCents($soldRevenueCents),
        ];
    }

    private function categoryLabelForRow(object $rawRow): string
    {
        $parts = array_values(array_filter([
            trim((string) ($rawRow->grade ?? '')),
            trim((string) ($rawRow->subline ?? '')),
            trim((string) ($rawRow->series ?? '')),
            trim((string) ($rawRow->product_line ?? '')),
            trim((string) ($rawRow->workshop_shelf ?? '')),
            trim((string) ($rawRow->accessory_kind ?? '')),
        ], static fn (string $part): bool => $part !== ''));

        if ($parts === []) {
            return trim((string) ($rawRow->department ?? ''));
        }

        return implode(' / ', $parts);
    }

    /**
     * Lifetime received units per SKU — same SQL as Products grid total_ordered.
     */
    private function totalReceivedQtyExpression(): string
    {
        return $this->receivedQtyExpression(null);
    }

    private function maturityCutoffDate(): string
    {
        return now('America/Toronto')->subDays(self::RECEIVED_MATURITY_DAYS)->toDateString();
    }

    private function receivedQtyExpression(?string $extraAnd): string
    {
        $extra = $extraAnd !== null ? "\n              and {$extraAnd}" : '';

        return "(
            select coalesce(sum(coalesce(poi.qty_received, 0)), 0)
            from purchase_order_items poi
            inner join purchase_orders po on po.id = poi.purchase_order_id
            where poi.product_id = products.id
              and po.received_date is not null{$extra}
        )";
    }

    /**
     * FIFO-style mature sell-through: on-hand is attributed to the newest receipts first,
     * so recent arrivals do not inflate unsold mature stock.
     */
    private function matureSoldQtyExpression(string $receivedMatureExpr, string $receivedRecentExpr): string
    {
        $remainingMature = $this->nonNegativeExpression(
            "coalesce(products.available_qty, 0) - ({$receivedRecentExpr})",
        );

        return $this->nonNegativeExpression("({$receivedMatureExpr}) - ({$remainingMature})");
    }

    private function nonNegativeExpression(string $expression): string
    {
        return "case when ({$expression}) < 0 then 0 else ({$expression}) end";
    }

    /**
     * Sold revenue = Shopify discounted line totals + applied inventory-scan overwrite removals
     * (negative difference × selling_price_snapshot at scan time).
     */
    private function soldRevenueFromOrdersExpression(): string
    {
        $fromOrders = "(
            select coalesce(sum(coalesce(soli.discounted_total_shop_amount, 0)), 0)
            from shopify_order_line_items soli
            inner join shopify_orders so on so.gid = soli.order_gid
            where soli.product_id = products.id
              and soli.discounted_total_shop_amount is not null
              and so.cancelled_at is null
              and (
                so.display_financial_status is null
                or so.display_financial_status != 'VOIDED'
              )
        )";

        // Overwrite apply sets available to quantity_in_store; difference = qty_in_store - available_at_scan.
        // Apply mode is not historically stored; overwrite is the default (and reconcile maps to overwrite).
        $fromScanOverwrite = '(
            select coalesce(sum(
                case
                    when ici.difference < 0 and ici.selling_price_snapshot is not null
                    then (-ici.difference) * ici.selling_price_snapshot
                    else 0
                end
            ), 0)
            from inventory_check_items ici
            where ici.product_id = products.id
              and ici.applied = 1
              and ici.difference < 0
        )';

        return "(({$fromOrders}) + ({$fromScanOverwrite}))";
    }

    private function moneyToCents(string $value): int
    {
        $clean = preg_replace('/[^0-9\.\-]/', '', trim($value)) ?? '';
        if ($clean === '' || $clean === '-' || ! preg_match('/^-?\d+(\.\d+)?$/', $clean)) {
            return 0;
        }

        $neg = str_starts_with($clean, '-');
        if ($neg) {
            $clean = substr($clean, 1);
        }

        [$whole, $frac] = array_pad(explode('.', $clean, 2), 2, '');
        $whole = $whole === '' ? '0' : $whole;
        $frac = str_pad($frac, 3, '0', STR_PAD_RIGHT);
        $cents = ((int) $whole) * 100 + (int) substr($frac, 0, 2);
        if ((int) ($frac[2] ?? '0') >= 5) {
            $cents++;
        }

        return $neg ? -$cents : $cents;
    }

    private function money2FromCents(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $cents = abs($cents);
        $dollars = intdiv($cents, 100);
        $rem = $cents % 100;

        return $sign.$dollars.'.'.str_pad((string) $rem, 2, '0', STR_PAD_LEFT);
    }
}
