<script setup lang="ts">
import { computed } from 'vue';
import { useClientTableSort } from '../../composables/useClientTableSort';
import { formatRepeatRate, formatRetentionMoney } from '../../lib/customerRetention';
import ColumnHeaderHelp from '../ColumnHeaderHelp.vue';
import type { CustomerRetentionMonthRow } from '../../types/customerRetention';

const props = defineProps<{
    months: CustomerRetentionMonthRow[];
    currency: string;
}>();

type MonthSortKey =
    | 'month'
    | 'acquired'
    | 'returning_buyers'
    | 'buyer_return_rate'
    | 'acquired_now_repeat'
    | 'orders'
    | 'spend'
    | 'acquired_spend'
    | 'returning_spend'
    | 'spend_mix'
    | 'aov';

const sort = useClientTableSort<MonthSortKey>();
sort.sortBy.value = 'month';
sort.sortDir.value = 'desc';

const sortedMonths = computed(() =>
    sort.sortedRows(props.months, compareMonthRows),
);

function compareMonthRows(
    left: CustomerRetentionMonthRow,
    right: CustomerRetentionMonthRow,
    column: MonthSortKey,
): number {
    switch (column) {
        case 'month':
            return left.month.localeCompare(right.month);
        case 'acquired':
            return left.acquired - right.acquired;
        case 'returning_buyers':
            return left.returning_buyers - right.returning_buyers;
        case 'buyer_return_rate':
            return Number(left.buyer_return_rate) - Number(right.buyer_return_rate);
        case 'acquired_now_repeat':
            return acquiredNowRepeatSortValue(left) - acquiredNowRepeatSortValue(right);
        case 'orders':
            return left.orders - right.orders;
        case 'spend':
            return Number(left.spend) - Number(right.spend);
        case 'acquired_spend':
            return Number(left.acquired_spend) - Number(right.acquired_spend);
        case 'returning_spend':
            return Number(left.returning_spend) - Number(right.returning_spend);
        case 'spend_mix':
            return returningSpendShare(left) - returningSpendShare(right);
        case 'aov':
            return Number(left.aov) - Number(right.aov);
        default:
            return 0;
    }
}

function acquiredNowRepeatSortValue(row: CustomerRetentionMonthRow): number {
    if (row.acquired <= 0) {
        return -1;
    }

    return row.acquired_now_repeat / row.acquired;
}

function returningSpendShare(row: CustomerRetentionMonthRow): number {
    const spend = Number(row.spend);
    if (spend <= 0) {
        return 0;
    }

    return Number(row.returning_spend) / spend;
}

function barWidth(part: number, whole: number): string {
    if (whole <= 0) return '0%';
    return `${Math.round((part / whole) * 100)}%`;
}

function sortButtonClass(column: MonthSortKey, align: 'left' | 'right'): string {
    const alignClass = align === 'right' ? 'w-full justify-end' : '';
    return [
        'inline-flex items-center gap-0.5 uppercase tracking-wide hover:underline',
        alignClass,
        sort.headerClass(column),
    ].join(' ');
}
</script>

<template>
    <div
        class="max-h-[70vh] overflow-auto rounded-lg border border-slate-200 bg-white"
        data-testid="customer-retention-monthly-table-scroll"
    >
        <div class="border-b border-slate-100 px-3 py-2">
            <h2 class="text-sm font-semibold text-slate-900">Month by month</h2>
            <p class="mt-0.5 text-xs text-slate-500">
                New = first identified order that month (acquisition). Returning = bought again
                after an earlier month. New revenue / Returning revenue split that month’s identified
                revenue the same way. Months use Eastern Time (Montreal). Recent “now 2+” rates stay
                low until people have had time to come back. Click a column header to sort.
            </p>
        </div>
        <table class="min-w-full text-left text-sm" data-testid="customer-retention-monthly-table">
            <thead
                class="sticky top-0 z-20 bg-slate-50 text-xs uppercase tracking-wide text-slate-500 shadow-sm"
                data-testid="customer-retention-monthly-table-header"
            >
                <tr>
                    <th class="px-3 py-2 font-medium">
                        <button
                            type="button"
                            :class="sortButtonClass('month', 'left')"
                            data-testid="customer-retention-month-sort-month"
                            :aria-sort="
                                sort.sortBy.value === 'month'
                                    ? sort.sortDir.value === 'asc'
                                        ? 'ascending'
                                        : 'descending'
                                    : 'none'
                            "
                            @click="sort.toggleSort('month')"
                        >
                            Month{{ sort.sortIndicator('month') }}
                        </button>
                    </th>
                    <th class="px-3 py-2 text-right font-medium">
                        <button
                            type="button"
                            :class="sortButtonClass('acquired', 'right')"
                            data-testid="customer-retention-month-sort-acquired"
                            @click="sort.toggleSort('acquired')"
                        >
                            New{{ sort.sortIndicator('acquired') }}
                        </button>
                    </th>
                    <th class="px-3 py-2 text-right font-medium">
                        <button
                            type="button"
                            :class="sortButtonClass('returning_buyers', 'right')"
                            data-testid="customer-retention-month-sort-returning"
                            @click="sort.toggleSort('returning_buyers')"
                        >
                            Returning{{ sort.sortIndicator('returning_buyers') }}
                        </button>
                    </th>
                    <th class="px-3 py-2 text-right font-medium">
                        <span class="inline-flex items-center justify-end gap-1">
                            <button
                                type="button"
                                :class="sortButtonClass('buyer_return_rate', 'right')"
                                data-testid="customer-retention-month-sort-return-rate"
                                @click="sort.toggleSort('buyer_return_rate')"
                            >
                                Return rate{{ sort.sortIndicator('buyer_return_rate') }}
                            </button>
                            <ColumnHeaderHelp
                                label="Share of identified buyers that month who already had an earlier order. A busy new-customer month can look low even if regulars still came."
                            />
                        </span>
                    </th>
                    <th class="px-3 py-2 text-right font-medium">
                        <span class="inline-flex items-center justify-end gap-1">
                            <button
                                type="button"
                                :class="sortButtonClass('acquired_now_repeat', 'right')"
                                data-testid="customer-retention-month-sort-now-repeat"
                                @click="sort.toggleSort('acquired_now_repeat')"
                            >
                                Those new, now 2+{{ sort.sortIndicator('acquired_now_repeat') }}
                            </button>
                            <ColumnHeaderHelp
                                label="Of people whose first order was that month, how many have a second order by today. Newer months will look weaker until more time passes."
                            />
                        </span>
                    </th>
                    <th class="px-3 py-2 text-right font-medium">
                        <span class="inline-flex items-center justify-end gap-1">
                            <button
                                type="button"
                                :class="sortButtonClass('orders', 'right')"
                                data-testid="customer-retention-month-sort-orders"
                                @click="sort.toggleSort('orders')"
                            >
                                Orders{{ sort.sortIndicator('orders') }}
                            </button>
                            <ColumnHeaderHelp
                                label="Count of identified eligible Shopify orders whose order time falls in this calendar month (Eastern Time, Montreal). Eligible = not cancelled and not voided, same as Orders. One person can add more than one order in the same month. Formula: orders = count of identified eligible orders in the month."
                            />
                        </span>
                    </th>
                    <th class="px-3 py-2 text-right font-medium">
                        <span class="inline-flex items-center justify-end gap-1">
                            <button
                                type="button"
                                :class="sortButtonClass('spend', 'right')"
                                data-testid="customer-retention-month-sort-spend"
                                @click="sort.toggleSort('spend')"
                            >
                                Revenue{{ sort.sortIndicator('spend') }}
                            </button>
                            <ColumnHeaderHelp
                                label="Sum of those orders’ subtotal before tax and shipping (subtotal_shop_amount). Unidentified Quick Sale tickets are not included. Formula: revenue = Σ order.subtotal for identified eligible orders in the month."
                            />
                        </span>
                    </th>
                    <th class="px-3 py-2 text-right font-medium">
                        <span class="inline-flex items-center justify-end gap-1">
                            <button
                                type="button"
                                :class="sortButtonClass('acquired_spend', 'right')"
                                data-testid="customer-retention-month-sort-new-spend"
                                @click="sort.toggleSort('acquired_spend')"
                            >
                                New revenue{{ sort.sortIndicator('acquired_spend') }}
                            </button>
                            <ColumnHeaderHelp
                                label="Identified revenue that month from people whose first eligible order is that month. A second ticket in the same first month still counts as New revenue. New revenue + Returning revenue = Revenue."
                            />
                        </span>
                    </th>
                    <th class="px-3 py-2 text-right font-medium">
                        <span class="inline-flex items-center justify-end gap-1">
                            <button
                                type="button"
                                :class="sortButtonClass('returning_spend', 'right')"
                                data-testid="customer-retention-month-sort-returning-spend"
                                @click="sort.toggleSort('returning_spend')"
                            >
                                Returning revenue{{ sort.sortIndicator('returning_spend') }}
                            </button>
                            <ColumnHeaderHelp
                                label="Identified revenue that month from people who already had an eligible order in an earlier month. Regulars carrying the month show up here."
                            />
                        </span>
                    </th>
                    <th class="min-w-[8rem] px-3 py-2 font-medium">
                        <button
                            type="button"
                            :class="sortButtonClass('spend_mix', 'left')"
                            data-testid="customer-retention-month-sort-spend-mix"
                            @click="sort.toggleSort('spend_mix')"
                        >
                            Revenue mix{{ sort.sortIndicator('spend_mix') }}
                        </button>
                    </th>
                    <th class="px-3 py-2 text-right font-medium">
                        <span class="inline-flex items-center justify-end gap-1">
                            <button
                                type="button"
                                :class="sortButtonClass('aov', 'right')"
                                data-testid="customer-retention-month-sort-aov"
                                @click="sort.toggleSort('aov')"
                            >
                                AOV{{ sort.sortIndicator('aov') }}
                            </button>
                            <ColumnHeaderHelp
                                label="Average order value for that month. Formula: AOV = revenue ÷ orders. Same identified eligible rows as the Orders and Revenue columns."
                            />
                        </span>
                    </th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="row in sortedMonths" :key="row.month" class="border-t border-slate-100">
                    <td class="px-3 py-2 font-medium tabular-nums text-slate-900">
                        {{ row.month }}
                    </td>
                    <td class="px-3 py-2 text-right tabular-nums">{{ row.acquired }}</td>
                    <td class="px-3 py-2 text-right tabular-nums">{{ row.returning_buyers }}</td>
                    <td class="px-3 py-2 text-right tabular-nums">
                        {{ formatRepeatRate(row.buyer_return_rate) }}
                    </td>
                    <td class="px-3 py-2 text-right tabular-nums text-slate-600">
                        {{ row.acquired > 0 ? `${row.acquired_now_repeat}/${row.acquired}` : '—' }}
                    </td>
                    <td class="px-3 py-2 text-right tabular-nums">{{ row.orders }}</td>
                    <td class="px-3 py-2 text-right tabular-nums">
                        {{ formatRetentionMoney(row.spend, currency) }}
                    </td>
                    <td class="px-3 py-2 text-right tabular-nums">
                        {{ formatRetentionMoney(row.acquired_spend, currency) }}
                    </td>
                    <td class="px-3 py-2 text-right tabular-nums">
                        {{ formatRetentionMoney(row.returning_spend, currency) }}
                    </td>
                    <td class="px-3 py-2">
                        <div class="flex h-2 overflow-hidden rounded bg-slate-100">
                            <div
                                class="bg-sky-400"
                                :style="{
                                    width: barWidth(Number(row.acquired_spend), Number(row.spend)),
                                }"
                                title="New revenue"
                            />
                            <div
                                class="bg-emerald-500"
                                :style="{
                                    width: barWidth(Number(row.returning_spend), Number(row.spend)),
                                }"
                                title="Returning revenue"
                            />
                        </div>
                    </td>
                    <td class="px-3 py-2 text-right tabular-nums">
                        {{ row.orders > 0 ? formatRetentionMoney(row.aov, currency) : '—' }}
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
