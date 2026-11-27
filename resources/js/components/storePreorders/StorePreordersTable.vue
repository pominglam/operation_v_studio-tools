<script setup lang="ts">
import { computed } from 'vue';
import { RouterLink } from 'vue-router';
import SortableColumnHeader from '../ui/SortableColumnHeader.vue';
import { useClientTableSort } from '../../composables/useClientTableSort';
import { formatTorontoDate, formatTorontoDateTime } from '../../lib/datetime';
import { formatMoney2, formatMoney2OrEmpty, parseMoney } from '../../lib/money';
import { buildPlamodPdpUrl } from '../../lib/pdpSources';
import { shopifyStorePreorderOrdersHref } from '../../lib/shopifyOrders';
import {
    estimatedLandedFromCost,
    estimatedShippingFromCost,
    formatShippingPercentLabel,
} from '../../lib/storePreorderPricing';
import type { StorePreorderRow } from '../../types/storePreorder';

type SortKey =
    | 'product'
    | 'status'
    | 'units'
    | 'ordered'
    | 'cap'
    | 'deposit'
    | 'sell'
    | 'ship'
    | 'landed'
    | 'opened'
    | 'closing'
    | 'eta';

const props = withDefaults(
    defineProps<{
        rows: StorePreorderRow[];
        loading: boolean;
        selectedIds: string[];
        capDraftById: Record<string, string>;
        savingCapId: string | null;
        orderedDraftById: Record<string, string>;
        savingOrderedId: string | null;
        etaDraftById: Record<string, string>;
        savingEtaId: string | null;
        showCosts?: boolean;
        shippingPercent?: number;
    }>(),
    {
        showCosts: false,
        shippingPercent: 5,
    },
);

const emit = defineEmits<{
    (e: 'toggle-page', checked: boolean): void;
    (e: 'toggle-row', id: string, checked: boolean): void;
    (e: 'update-cap-draft', row: StorePreorderRow, value: string): void;
    (e: 'save-cap', row: StorePreorderRow): void;
    (e: 'update-ordered-draft', row: StorePreorderRow, value: string): void;
    (e: 'save-ordered', row: StorePreorderRow): void;
    (e: 'update-eta-draft', row: StorePreorderRow, value: string): void;
    (e: 'save-eta', row: StorePreorderRow): void;
    (e: 'close-row', row: StorePreorderRow): void;
    (e: 'delete-row', row: StorePreorderRow): void;
}>();

const { sortBy, toggleSort, sortIndicator, sortItems } = useClientTableSort<SortKey>(
    'closing',
    'asc',
);

const allPageSelected = computed(
    () => props.rows.length > 0 && props.rows.every((row) => props.selectedIds.includes(row.id)),
);
const somePageSelected = computed(
    () => props.rows.some((row) => props.selectedIds.includes(row.id)) && !allPageSelected.value,
);

const shipHeaderLabel = computed(
    () => `Ship (${formatShippingPercentLabel(props.shippingPercent)})`,
);

const colCount = computed(() => (props.showCosts ? 15 : 13));

const sortedRows = computed(() => sortItems(props.rows, (row, column) => sortValue(row, column)));

function shipEst(row: StorePreorderRow): string | null {
    return estimatedShippingFromCost(row.po_cost_cad, props.shippingPercent);
}

function landedEst(row: StorePreorderRow): string | null {
    return estimatedLandedFromCost(row.po_cost_cad, props.shippingPercent);
}

function sortValue(
    row: StorePreorderRow,
    column: SortKey,
): string | number | boolean | null | undefined {
    switch (column) {
        case 'product':
            return (row.product_name ?? row.sku ?? '').toLowerCase();
        case 'status':
            return row.status;
        case 'units':
            return row.unit_qty;
        case 'ordered':
            return row.already_ordered_qty ?? 0;
        case 'cap':
            return row.cap_qty ?? Number.POSITIVE_INFINITY;
        case 'deposit':
            return parseMoney(row.deposit_percent) ?? 0;
        case 'sell':
            return parseMoney(row.selling_price_cad);
        case 'ship':
            return parseMoney(shipEst(row));
        case 'landed':
            return parseMoney(landedEst(row));
        case 'opened':
            return row.opened_at ?? '';
        case 'closing':
            if (row.close_mode === 'until_sold') {
                return '9999-12-31';
            }
            return row.window_ends_on ?? '9999-12-30';
        case 'eta':
            return row.eta_date ?? '';
        default:
            return null;
    }
}

function remainingLabel(row: StorePreorderRow): string {
    if (row.cap_qty === null) {
        return row.status === 'open' ? 'No cap' : '—';
    }

    return `${row.remaining_qty ?? 0} / ${row.cap_qty}`;
}

function capDraft(row: StorePreorderRow): string {
    return props.capDraftById[row.id] ?? (row.cap_qty === null ? '' : String(row.cap_qty));
}

function orderedDraft(row: StorePreorderRow): string {
    return props.orderedDraftById[row.id] ?? String(row.already_ordered_qty ?? 0);
}

function etaDraft(row: StorePreorderRow): string {
    return props.etaDraftById[row.id] ?? row.eta_date ?? '';
}

function isSelected(id: string): boolean {
    return props.selectedIds.includes(id);
}

function isPlamodRow(row: StorePreorderRow): boolean {
    const vendor = (row.vendor ?? '').trim().toLowerCase();
    if (vendor === 'plamod') {
        return true;
    }
    if (vendor !== '') {
        return false;
    }
    const sku = (row.sku || row.plamod_sku || '').trim();
    return sku !== '' && !sku.toUpperCase().startsWith('OVS-');
}

function isSortActive(column: SortKey): boolean {
    return sortBy.value === column;
}

function headerIndicator(column: SortKey): string {
    return sortIndicator(column);
}
</script>

<template>
    <div
        class="max-h-[70vh] overflow-auto rounded-lg border border-slate-200 bg-white"
        data-testid="store-preorders-table-scroll"
    >
        <table class="min-w-full text-left text-sm" data-testid="store-preorders-table">
            <thead
                class="sticky top-0 z-20 border-b border-slate-200 bg-slate-50 text-xs uppercase tracking-wide text-slate-600 shadow-sm"
                data-testid="store-preorders-table-header"
            >
                <tr>
                    <th class="w-10 px-3 py-2">
                        <input
                            type="checkbox"
                            class="rounded border-slate-300"
                            :checked="allPageSelected"
                            :indeterminate="somePageSelected"
                            :disabled="rows.length === 0"
                            aria-label="Select all on this page"
                            data-testid="store-preorders-select-page"
                            @change="
                                emit('toggle-page', ($event.target as HTMLInputElement).checked)
                            "
                        />
                    </th>
                    <th class="px-3 py-2">Image</th>
                    <SortableColumnHeader
                        label="Product"
                        :indicator="headerIndicator('product')"
                        :active="isSortActive('product')"
                        @sort="toggleSort('product')"
                    />
                    <SortableColumnHeader
                        label="Status"
                        :indicator="headerIndicator('status')"
                        :active="isSortActive('status')"
                        @sort="toggleSort('status')"
                    />
                    <SortableColumnHeader
                        label="Units"
                        :indicator="headerIndicator('units')"
                        :active="isSortActive('units')"
                        @sort="toggleSort('units')"
                    />
                    <SortableColumnHeader
                        label="Ordered"
                        :indicator="headerIndicator('ordered')"
                        :active="isSortActive('ordered')"
                        @sort="toggleSort('ordered')"
                    />
                    <SortableColumnHeader
                        label="Cap"
                        :indicator="headerIndicator('cap')"
                        :active="isSortActive('cap')"
                        @sort="toggleSort('cap')"
                    />
                    <SortableColumnHeader
                        label="Deposit"
                        :indicator="headerIndicator('deposit')"
                        :active="isSortActive('deposit')"
                        @sort="toggleSort('deposit')"
                    />
                    <SortableColumnHeader
                        label="Sell $"
                        :indicator="headerIndicator('sell')"
                        :active="isSortActive('sell')"
                        @sort="toggleSort('sell')"
                    />
                    <SortableColumnHeader
                        v-if="showCosts"
                        :label="shipHeaderLabel"
                        :indicator="headerIndicator('ship')"
                        :active="isSortActive('ship')"
                        data-testid="store-preorders-col-ship"
                        @sort="toggleSort('ship')"
                    />
                    <SortableColumnHeader
                        v-if="showCosts"
                        label="Landed"
                        :indicator="headerIndicator('landed')"
                        :active="isSortActive('landed')"
                        data-testid="store-preorders-col-landed"
                        @sort="toggleSort('landed')"
                    />
                    <SortableColumnHeader
                        label="On store"
                        :indicator="headerIndicator('opened')"
                        :active="isSortActive('opened')"
                        @sort="toggleSort('opened')"
                    />
                    <SortableColumnHeader
                        label="Closing"
                        :indicator="headerIndicator('closing')"
                        :active="isSortActive('closing')"
                        @sort="toggleSort('closing')"
                    />
                    <SortableColumnHeader
                        label="ETA"
                        :indicator="headerIndicator('eta')"
                        :active="isSortActive('eta')"
                        @sort="toggleSort('eta')"
                    />
                    <th class="px-3 py-2"></th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="row in sortedRows"
                    :key="row.id"
                    class="border-b border-slate-100 hover:bg-slate-50"
                >
                    <td class="px-3 py-2 align-middle">
                        <input
                            type="checkbox"
                            class="rounded border-slate-300"
                            :checked="isSelected(row.id)"
                            :aria-label="`Select ${row.sku}`"
                            :data-testid="`store-preorder-select-${row.plamod_sku}`"
                            @change="
                                emit(
                                    'toggle-row',
                                    row.id,
                                    ($event.target as HTMLInputElement).checked,
                                )
                            "
                        />
                    </td>
                    <td class="px-3 py-2 align-middle">
                        <img
                            v-if="row.image_url"
                            :src="row.image_url"
                            :alt="row.product_name ?? row.sku"
                            class="h-16 w-16 rounded border border-slate-200 bg-white object-contain"
                            loading="lazy"
                        />
                    </td>
                    <td class="max-w-[28rem] px-3 py-2 align-middle">
                        <div class="font-medium text-slate-900">
                            {{ row.product_name ?? '—' }}
                        </div>
                        <div class="mt-0.5 font-mono text-xs text-slate-600">
                            <a
                                v-if="isPlamodRow(row)"
                                :href="buildPlamodPdpUrl(row.sku) ?? undefined"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="text-sky-700 hover:text-sky-900 hover:underline"
                                data-testid="store-preorder-plamod-link"
                                :title="`Open ${row.sku} on Plamod`"
                            >
                                {{ row.sku }}
                            </a>
                            <template v-else>{{ row.sku }}</template>
                        </div>
                    </td>
                    <td class="px-3 py-2 align-middle">
                        <span
                            class="rounded px-1.5 py-0.5 text-[10px] font-semibold uppercase"
                            :class="
                                row.status === 'open'
                                    ? 'bg-emerald-100 text-emerald-800'
                                    : 'bg-slate-200 text-slate-700'
                            "
                        >
                            {{ row.status }}
                        </span>
                    </td>
                    <td class="whitespace-nowrap px-3 py-2 align-middle">
                        <div class="font-medium text-slate-900">
                            {{ row.unit_qty }} {{ row.unit_qty === 1 ? 'unit' : 'units' }}
                        </div>
                        <div class="text-xs text-slate-500">
                            <RouterLink
                                v-if="row.order_count > 0"
                                :to="shopifyStorePreorderOrdersHref(row.sku)"
                                class="text-slate-600 underline decoration-slate-300 underline-offset-2 hover:text-slate-900 hover:decoration-slate-600"
                                :title="`View preorder orders for ${row.sku}`"
                                :data-testid="`store-preorder-orders-link-${row.plamod_sku}`"
                            >
                                {{ row.order_count }}
                                {{ row.order_count === 1 ? 'order' : 'orders' }}
                            </RouterLink>
                            <span v-else>
                                {{ row.order_count }}
                                {{ row.order_count === 1 ? 'order' : 'orders' }}
                            </span>
                        </div>
                    </td>
                    <td class="px-3 py-2 align-middle">
                        <label class="block">
                            <span class="sr-only">Already ordered for {{ row.sku }}</span>
                            <input
                                :value="orderedDraft(row)"
                                type="text"
                                inputmode="numeric"
                                :aria-label="`Already ordered for ${row.sku}`"
                                placeholder="0"
                                class="h-8 w-20 rounded-md border border-slate-300 bg-white px-2 text-sm text-slate-900 disabled:opacity-60"
                                :disabled="savingOrderedId === row.id"
                                :data-testid="`store-preorder-ordered-${row.plamod_sku}`"
                                @input="
                                    emit(
                                        'update-ordered-draft',
                                        row,
                                        ($event.target as HTMLInputElement).value,
                                    )
                                "
                                @keydown.enter.prevent="emit('save-ordered', row)"
                                @blur="emit('save-ordered', row)"
                            />
                        </label>
                    </td>
                    <td class="px-3 py-2 align-middle">
                        <label v-if="row.status === 'open'" class="block">
                            <span class="sr-only">Cap for {{ row.sku }}</span>
                            <input
                                :value="capDraft(row)"
                                type="number"
                                min="1"
                                max="9999"
                                step="1"
                                :aria-label="`Cap for ${row.sku}`"
                                placeholder="No cap"
                                class="h-8 w-20 rounded-md border border-slate-300 bg-white px-2 text-sm text-slate-900 disabled:opacity-60"
                                :disabled="savingCapId === row.id"
                                :data-testid="`store-preorder-cap-${row.plamod_sku}`"
                                @input="
                                    emit(
                                        'update-cap-draft',
                                        row,
                                        ($event.target as HTMLInputElement).value,
                                    )
                                "
                                @keydown.enter.prevent="emit('save-cap', row)"
                                @blur="emit('save-cap', row)"
                            />
                        </label>
                        <span v-else>{{ remainingLabel(row) }}</span>
                    </td>
                    <td class="px-3 py-2 align-middle">
                        {{ row.deposit_percent }}%
                        <span v-if="row.deposit_amount_cad" class="text-slate-500">
                            ({{ formatMoney2OrEmpty(row.deposit_amount_cad) }})
                        </span>
                    </td>
                    <td class="px-3 py-2 align-middle">
                        {{ formatMoney2OrEmpty(row.selling_price_cad) }}
                    </td>
                    <td
                        v-if="showCosts"
                        class="px-3 py-2 align-middle tabular-nums"
                        :data-testid="`store-preorder-ship-${row.plamod_sku}`"
                    >
                        {{ formatMoney2(shipEst(row)) }}
                    </td>
                    <td
                        v-if="showCosts"
                        class="px-3 py-2 align-middle tabular-nums"
                        :data-testid="`store-preorder-landed-${row.plamod_sku}`"
                    >
                        {{ formatMoney2(landedEst(row)) }}
                    </td>
                    <td
                        class="px-3 py-2 whitespace-nowrap align-middle"
                        :title="row.opened_at ? formatTorontoDateTime(row.opened_at) : undefined"
                    >
                        {{ row.opened_at ? formatTorontoDate(row.opened_at) : '—' }}
                    </td>
                    <td class="px-3 py-2 whitespace-nowrap align-middle">
                        <span v-if="row.close_mode === 'until_sold'">Until sold</span>
                        <span v-else>{{
                            row.window_ends_on ? formatTorontoDate(row.window_ends_on) : '—'
                        }}</span>
                    </td>
                    <td class="px-3 py-2 whitespace-nowrap align-middle">
                        <label v-if="row.status === 'open'" class="block">
                            <span class="sr-only">ETA for {{ row.sku }}</span>
                            <input
                                :value="etaDraft(row)"
                                type="date"
                                :aria-label="`ETA for ${row.sku}`"
                                class="h-8 rounded-md border border-slate-300 bg-white px-2 text-sm text-slate-900 disabled:opacity-60"
                                :disabled="savingEtaId === row.id"
                                :data-testid="`store-preorder-eta-${row.plamod_sku}`"
                                @input="
                                    emit(
                                        'update-eta-draft',
                                        row,
                                        ($event.target as HTMLInputElement).value,
                                    )
                                "
                                @keydown.enter.prevent="emit('save-eta', row)"
                                @change="emit('save-eta', row)"
                            />
                        </label>
                        <span v-else>{{
                            row.eta_date ? formatTorontoDate(row.eta_date) : '—'
                        }}</span>
                    </td>
                    <td class="px-3 py-2 align-middle">
                        <div class="flex flex-wrap gap-1">
                            <button
                                v-if="row.status === 'open'"
                                type="button"
                                class="rounded-md border border-rose-200 bg-rose-50 px-2 py-1 text-xs font-medium text-rose-800 hover:bg-rose-100"
                                :data-testid="`store-preorder-close-${row.plamod_sku}`"
                                @click="emit('close-row', row)"
                            >
                                Close
                            </button>
                            <button
                                type="button"
                                class="rounded-md border border-slate-300 bg-white px-2 py-1 text-xs font-medium text-slate-800 hover:bg-slate-100"
                                :data-testid="`store-preorder-delete-${row.plamod_sku}`"
                                @click="emit('delete-row', row)"
                            >
                                Delete
                            </button>
                        </div>
                    </td>
                </tr>
                <tr v-if="!loading && rows.length === 0">
                    <td :colspan="colCount" class="px-3 py-8 text-center text-slate-500">
                        No store preorders yet.
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
