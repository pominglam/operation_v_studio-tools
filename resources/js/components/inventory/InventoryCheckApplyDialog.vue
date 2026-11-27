<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted } from 'vue';

export type ReconcileCandidate = {
    id: string;
    sku: string;
    description: string;
    taxonomy_label?: string | null;
    /** @deprecated Prefer taxonomy_label (canonical mid-bucket). */
    type?: string | null;
    available_qty: number;
};

export type OpenStorePreorderOfferRow = {
    id: string;
    sku: string;
    name: string;
};

const props = withDefaults(
    defineProps<{
        open: boolean;
        busy?: boolean;
        pullShopify: boolean;
        pushShopify: boolean;
        title?: string;
        description?: string;
        confirmLabel?: string;
        busyConfirmLabel?: string;
        titleId?: string;
        reconcileMode?: boolean;
        reconcileLoading?: boolean;
        reconcileError?: string | null;
        reconcileScopes?: string[];
        reconcileCandidates?: ReconcileCandidate[];
        zeroProductIds?: string[];
        openStorePreorders?: OpenStorePreorderOfferRow[];
        openStorePreordersLoading?: boolean;
        openStorePreordersError?: string | null;
    }>(),
    {
        title: 'Apply inventory check',
        description:
            'Updates ERP for matched lines in this session only (quantity and/or name per your toolbar choices). Shopify steps below are optional.',
        confirmLabel: 'Apply quantities',
        busyConfirmLabel: 'Applying…',
        titleId: 'inventory-check-apply-title',
        reconcileMode: false,
        reconcileLoading: false,
        reconcileError: null,
        reconcileScopes: () => [],
        reconcileCandidates: () => [],
        zeroProductIds: () => [],
        openStorePreorders: () => [],
        openStorePreordersLoading: false,
        openStorePreordersError: null,
    },
);

function candidateTaxonomyLabel(row: ReconcileCandidate): string {
    const label = (row.taxonomy_label ?? row.type ?? '').trim();
    return label !== '' ? label : '—';
}

const emit = defineEmits<{
    (e: 'update:pullShopify', value: boolean): void;
    (e: 'update:pushShopify', value: boolean): void;
    (e: 'update:zeroProductIds', value: string[]): void;
    (e: 'confirm'): void;
    (e: 'cancel'): void;
}>();

const checkedSet = computed(() => new Set(props.zeroProductIds));
const checkedCount = computed(() => props.zeroProductIds.length);
const checkedUnits = computed(() => {
    const wanted = checkedSet.value;
    return props.reconcileCandidates.reduce((sum, row) => {
        return wanted.has(row.id) ? sum + row.available_qty : sum;
    }, 0);
});

const confirmDisabled = computed(
    () =>
        Boolean(props.busy) ||
        Boolean(props.reconcileMode && props.reconcileLoading) ||
        Boolean(props.openStorePreordersLoading),
);

function onKeyDown(e: KeyboardEvent): void {
    if (!props.open) return;
    if (e.key === 'Escape') emit('cancel');
}

function toggleOne(id: string, checked: boolean): void {
    const next = new Set(props.zeroProductIds);
    if (checked) {
        next.add(id);
    } else {
        next.delete(id);
    }
    emit('update:zeroProductIds', [...next]);
}

function selectAllZeros(): void {
    emit(
        'update:zeroProductIds',
        props.reconcileCandidates.map((row) => row.id),
    );
}

function selectNoneZeros(): void {
    emit('update:zeroProductIds', []);
}

onMounted(() => {
    window.addEventListener('keydown', onKeyDown);
});

onBeforeUnmount(() => {
    window.removeEventListener('keydown', onKeyDown);
});
</script>

<template>
    <Teleport to="body">
        <div
            v-if="open"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4"
            role="dialog"
            aria-modal="true"
            :aria-labelledby="titleId"
            @click.self="emit('cancel')"
        >
            <div
                class="flex max-h-[90vh] w-full flex-col rounded-lg bg-white p-4 shadow-xl"
                :class="reconcileMode ? 'max-w-3xl' : 'max-w-lg'"
            >
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <div :id="titleId" class="text-sm font-semibold text-slate-900">
                            {{ title }}
                        </div>
                        <p class="mt-1 text-sm text-slate-600">
                            {{ description }}
                        </p>
                    </div>
                    <button
                        type="button"
                        class="rounded px-2 py-1 text-sm text-slate-500 hover:bg-slate-100"
                        :disabled="busy"
                        @click="emit('cancel')"
                    >
                        Close
                    </button>
                </div>

                <div
                    v-if="reconcileMode"
                    class="mt-4 min-h-0 flex-1 space-y-3 overflow-hidden rounded-md border border-amber-200 bg-amber-50/60 p-3 text-sm text-amber-950"
                    data-testid="inventory-check-reconcile-panel"
                >
                    <p>
                        Reconcile will overwrite scanned lines, then set
                        <span class="font-semibold">available qty to 0</span> for unscanned
                        products in the scanned
                        <span class="font-semibold">taxonomy group(s)</span>
                        <span v-if="reconcileScopes.length">
                            ({{ reconcileScopes.join(', ') }})
                        </span>
                        that still show stock (same mid-level buckets as Inventory by type:
                        grade, product line, shelf, and so on). Open store preorders and
                        preorder-only shells (never received on a PO) are omitted. Uncheck
                        anything that should keep its qty.
                    </p>
                    <p v-if="reconcileLoading" class="text-amber-900">Loading products to zero…</p>
                    <p v-else-if="reconcileError" class="text-rose-700">{{ reconcileError }}</p>
                    <template v-else>
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <p class="text-xs text-amber-900">
                                Zeroing {{ checkedCount }} / {{ reconcileCandidates.length }} product(s)
                                · {{ checkedUnits }} unit(s)
                            </p>
                            <div class="flex gap-2 text-xs">
                                <button
                                    type="button"
                                    class="underline disabled:opacity-50"
                                    :disabled="busy || reconcileCandidates.length === 0"
                                    data-testid="inventory-check-reconcile-select-all"
                                    @click="selectAllZeros"
                                >
                                    Select all
                                </button>
                                <button
                                    type="button"
                                    class="underline disabled:opacity-50"
                                    :disabled="busy || checkedCount === 0"
                                    data-testid="inventory-check-reconcile-select-none"
                                    @click="selectNoneZeros"
                                >
                                    Select none
                                </button>
                            </div>
                        </div>
                        <div
                            v-if="reconcileCandidates.length === 0"
                            class="rounded border border-amber-200 bg-white/70 px-3 py-2 text-xs text-amber-900"
                        >
                            No unscanned products with qty &gt; 0 for these taxonomy groups.
                            Apply will only overwrite scanned lines.
                        </div>
                        <div
                            v-else
                            class="max-h-64 overflow-auto rounded border border-amber-200 bg-white"
                            data-testid="inventory-check-reconcile-list"
                        >
                            <table class="min-w-full text-left text-xs">
                                <thead class="sticky top-0 bg-amber-100/90 text-amber-950">
                                    <tr>
                                        <th class="px-2 py-1.5 w-8" aria-label="Zero" />
                                        <th class="px-2 py-1.5">SKU</th>
                                        <th class="px-2 py-1.5">Product</th>
                                        <th class="px-2 py-1.5">Taxonomy</th>
                                        <th class="px-2 py-1.5 text-right">Qty</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr
                                        v-for="row in reconcileCandidates"
                                        :key="row.id"
                                        class="border-t border-amber-100"
                                    >
                                        <td class="px-2 py-1.5">
                                            <input
                                                type="checkbox"
                                                class="h-4 w-4 rounded border-slate-300"
                                                :checked="checkedSet.has(row.id)"
                                                :disabled="busy"
                                                :data-testid="`inventory-check-reconcile-zero-${row.sku}`"
                                                @change="
                                                    toggleOne(
                                                        row.id,
                                                        ($event.target as HTMLInputElement).checked,
                                                    )
                                                "
                                            />
                                        </td>
                                        <td class="px-2 py-1.5 font-mono tabular-nums">
                                            {{ row.sku }}
                                        </td>
                                        <td class="px-2 py-1.5">{{ row.description }}</td>
                                        <td class="px-2 py-1.5">{{ candidateTaxonomyLabel(row) }}</td>
                                        <td class="px-2 py-1.5 text-right tabular-nums">
                                            {{ row.available_qty }}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </template>
                </div>

                <div
                    v-if="openStorePreordersLoading || openStorePreordersError || openStorePreorders.length > 0"
                    class="mt-4 space-y-2 rounded-md border border-amber-200 bg-amber-50/70 p-3 text-sm text-amber-950"
                    data-testid="po-apply-received-open-store-preorders"
                >
                    <p v-if="openStorePreordersLoading">Checking open store-preorder offers…</p>
                    <p v-else-if="openStorePreordersError" class="text-rose-700">
                        {{ openStorePreordersError }}
                    </p>
                    <template v-else>
                        <p class="font-medium text-amber-950">
                            Confirming closes
                            {{ openStorePreorders.length }}
                            open store-preorder
                            {{ openStorePreorders.length === 1 ? 'offer' : 'offers' }}
                            and switches Shopify to retail. Deposit orders stay; fulfill them from
                            this stock.
                        </p>
                        <ul
                            class="max-h-40 list-disc space-y-1 overflow-auto pl-5 text-xs text-amber-950"
                            data-testid="po-apply-received-open-store-preorders-list"
                        >
                            <li v-for="row in openStorePreorders" :key="row.id">
                                <span class="font-medium">{{ row.name }}</span>
                                <span class="font-mono text-amber-900"> ({{ row.sku }})</span>
                            </li>
                        </ul>
                    </template>
                </div>

                <div
                    class="mt-4 space-y-3 rounded-md border border-slate-200 bg-slate-50/80 p-3 text-sm text-slate-800"
                >
                    <label class="flex cursor-pointer items-start gap-2">
                        <input
                            :checked="pullShopify"
                            type="checkbox"
                            class="mt-0.5 h-4 w-4 rounded border-slate-300"
                            :disabled="busy"
                            @change="
                                emit('update:pullShopify', ($event.target as HTMLInputElement).checked)
                            "
                        />
                        <span>
                            <span class="font-medium text-slate-900"
                                >Get latest quantity from Shopify before applying</span
                            >
                            <span class="mt-0.5 block text-xs text-slate-600">
                                Refreshes ERP available qty from Shopify first (respects hold). Helps
                                increment mode use a current baseline.
                            </span>
                        </span>
                    </label>
                    <label class="flex cursor-pointer items-start gap-2">
                        <input
                            :checked="pushShopify"
                            type="checkbox"
                            class="mt-0.5 h-4 w-4 rounded border-slate-300"
                            :disabled="busy"
                            @change="
                                emit('update:pushShopify', ($event.target as HTMLInputElement).checked)
                            "
                        />
                        <span>
                            <span class="font-medium text-slate-900"
                                >Push updated quantities to Shopify after applying</span
                            >
                            <span class="mt-0.5 block text-xs text-slate-600">
                                Writes sellable qty (available minus hold) to the default Shopify
                                location.
                            </span>
                        </span>
                    </label>
                </div>

                <div class="mt-4 flex items-center justify-end gap-2">
                    <button
                        type="button"
                        class="rounded-md border border-slate-200 bg-white px-3 py-2 text-sm font-medium text-slate-900 hover:bg-slate-50 disabled:opacity-50"
                        :disabled="busy"
                        @click="emit('cancel')"
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        class="rounded-md bg-slate-900 px-3 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                        data-testid="inventory-check-apply-confirm"
                        :disabled="confirmDisabled"
                        @click="emit('confirm')"
                    >
                        {{ busy ? busyConfirmLabel : confirmLabel }}
                    </button>
                </div>
            </div>
        </div>
    </Teleport>
</template>
