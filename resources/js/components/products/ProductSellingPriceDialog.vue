<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { RouterLink } from 'vue-router';
import { api } from '../../lib/api';
import { formatLocalDateTime } from '../../lib/datetime';
import {
    DEFAULT_CATALOG_MARGIN,
    formatMultiplier,
    formatTargetSellingPrice,
    resolveLandedUnitCost,
} from '../../lib/sellingPriceMargin';
import { formatMoney2, formatMoney2OrEmpty, parseMoney } from '../../lib/money';

export type ProductSellingPriceDialogProduct = {
    id: string;
    sku: string;
    description: string;
    selling_price?: string | null;
    latest_landed_unit_cost?: string | null;
    latest_unit_cost?: string | null;
};

type PriceResearchRow = {
    cost: string | null;
    shipping_per_unit: string | null;
    landed_cost: string | null;
    selling_price: string | null;
};

type HistoryEntry = {
    id: number;
    previous_price: string | null;
    new_price: string | null;
    source: string;
    purchase_order_uuid: string | null;
    created_at: string;
};

const props = defineProps<{
    open: boolean;
    product: ProductSellingPriceDialogProduct | null;
}>();

const emit = defineEmits<{
    close: [];
    saved: [productId: string, sellingPrice: string | null];
}>();

const draft = ref('');
const saving = ref(false);
const error = ref<string | null>(null);
const history = ref<HistoryEntry[]>([]);
const historyLoading = ref(false);
const research = ref<PriceResearchRow | null>(null);
const researchLoading = ref(false);

const landedFromProduct = computed(() =>
    resolveLandedUnitCost(
        props.product?.latest_landed_unit_cost,
        props.product?.latest_unit_cost,
    ),
);

const landedDisplay = computed(() => {
    const r = research.value;
    if (r?.landed_cost) {
        return parseMoney(r.landed_cost);
    }
    if (r?.cost) {
        const c = parseMoney(r.cost);
        const ship = parseMoney(r.shipping_per_unit);
        if (c !== null && ship !== null) {
            return c + ship;
        }
        return c;
    }
    return landedFromProduct.value;
});

const targetPrice = computed(() => formatTargetSellingPrice(landedDisplay.value, DEFAULT_CATALOG_MARGIN));

const liveMultiplier = computed(() => formatMultiplier(draft.value, landedDisplay.value));

const title = computed(() =>
    props.product ? `Selling price — ${props.product.sku}` : 'Selling price',
);

function resetDraft(): void {
    draft.value = props.product?.selling_price ?? '';
}

async function loadHistory(): Promise<void> {
    if (!props.product?.id) return;
    historyLoading.value = true;
    try {
        const res = await api.get<{ data: { entries: HistoryEntry[] } }>(
            `/api/v1/products/${props.product.id}/selling-price-history`,
            { params: { limit: 8 } },
        );
        history.value = res.data.data.entries ?? [];
    } catch {
        history.value = [];
    } finally {
        historyLoading.value = false;
    }
}

async function loadResearch(): Promise<void> {
    if (!props.product?.sku) return;
    researchLoading.value = true;
    research.value = null;
    try {
        const res = await api.get<{ data: PriceResearchRow[] }>('/api/v1/price-research/products', {
            params: { search: props.product.sku, per_page: 1 },
        });
        research.value = res.data.data[0] ?? null;
    } catch {
        research.value = null;
    } finally {
        researchLoading.value = false;
    }
}

async function loadAll(): Promise<void> {
    resetDraft();
    error.value = null;
    await Promise.all([loadHistory(), loadResearch()]);
}

function applyTargetPrice(): void {
    if (targetPrice.value) {
        draft.value = targetPrice.value;
    }
}

async function save(): Promise<void> {
    if (!props.product?.id || saving.value) return;

    saving.value = true;
    error.value = null;
    const trimmed = draft.value.trim();
    const payload = trimmed === '' ? null : trimmed;

    try {
        const res = await api.put<{ data: { selling_price: string | null } }>(
            `/api/v1/products/${props.product.id}/selling-price`,
            { selling_price: payload },
            { validateStatus: () => true },
        );
        if (res.status < 200 || res.status >= 300) {
            error.value = 'Failed to save selling price.';
            return;
        }
        const saved = res.data.data.selling_price ?? null;
        emit('saved', props.product.id, saved);
        emit('close');
    } catch {
        error.value = 'Failed to save selling price.';
    } finally {
        saving.value = false;
    }
}

watch(
    () => [props.open, props.product?.id] as const,
    ([open, id]) => {
        if (open && id) {
            void loadAll();
        }
    },
    { immediate: true },
);
</script>

<template>
    <div
        v-if="open && product"
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4"
        data-testid="product-selling-price-dialog"
        @click.self="emit('close')"
    >
        <div
            class="max-h-[90vh] w-full max-w-lg overflow-y-auto rounded-lg border border-slate-200 bg-white p-5 shadow-xl"
            role="dialog"
            aria-modal="true"
        >
            <div class="flex items-start justify-between gap-4">
                <div class="min-w-0">
                    <h2 class="text-lg font-semibold text-slate-900">{{ title }}</h2>
                    <p class="mt-1 truncate text-sm text-slate-600" :title="product.description">
                        {{ product.description }}
                    </p>
                </div>
                <button
                    type="button"
                    class="shrink-0 text-slate-600 hover:text-slate-900"
                    aria-label="Close"
                    @click="emit('close')"
                >
                    ✕
                </button>
            </div>

            <div class="mt-4 grid grid-cols-2 gap-3 text-sm">
                <div class="rounded-md border border-slate-200 p-3">
                    <div class="text-xs uppercase tracking-wide text-slate-500">Landed (unit)</div>
                    <div class="mt-1 font-semibold tabular-nums text-slate-900">
                        {{
                            landedDisplay !== null
                                ? formatMoney2(landedDisplay)
                                : researchLoading
                                  ? '…'
                                  : '—'
                        }}
                    </div>
                    <div v-if="research?.cost" class="mt-1 text-xs text-slate-500 tabular-nums">
                        PO cost {{ formatMoney2OrEmpty(research.cost) || '—' }}
                        <span v-if="research.shipping_per_unit">
                            + ship {{ formatMoney2(research.shipping_per_unit) }}
                        </span>
                    </div>
                </div>
                <div class="rounded-md border border-slate-200 p-3">
                    <div class="text-xs uppercase tracking-wide text-slate-500">
                        Target ({{ DEFAULT_CATALOG_MARGIN }}× landed)
                    </div>
                    <div class="mt-1 font-semibold tabular-nums text-slate-900">
                        {{ targetPrice ?? '—' }}
                    </div>
                    <button
                        v-if="targetPrice"
                        type="button"
                        class="mt-2 text-xs font-medium text-sky-700 hover:text-sky-900"
                        @click="applyTargetPrice"
                    >
                        Use {{ targetPrice }}
                    </button>
                </div>
            </div>

            <label class="mt-4 block">
                <span class="text-xs font-semibold uppercase tracking-wide text-slate-600"
                    >Selling price (CAD)</span
                >
                <input
                    v-model="draft"
                    type="text"
                    inputmode="decimal"
                    class="mt-1 w-full rounded-md border border-slate-200 px-3 py-2 text-right text-lg tabular-nums text-slate-900"
                    data-testid="product-selling-price-dialog-input"
                    :disabled="saving"
                    @keydown.enter.prevent="save()"
                />
                <p class="mt-1 text-xs text-slate-500 tabular-nums">
                    Multiplier vs landed:
                    <span class="font-medium text-slate-800">{{ liveMultiplier ?? '—' }}</span>
                </p>
            </label>

            <div
                v-if="error"
                class="mt-3 rounded-md border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-800"
            >
                {{ error }}
            </div>

            <div class="mt-4 flex flex-wrap items-center gap-2">
                <button
                    type="button"
                    class="rounded-md bg-sky-700 px-4 py-2 text-sm font-medium text-white hover:bg-sky-800 disabled:opacity-50"
                    data-testid="product-selling-price-dialog-save"
                    :disabled="saving"
                    @click="save()"
                >
                    {{ saving ? 'Saving…' : 'Save' }}
                </button>
                <button
                    type="button"
                    class="rounded-md border border-slate-200 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    :disabled="saving"
                    @click="emit('close')"
                >
                    Cancel
                </button>
                <RouterLink
                    :to="{ name: 'price-research', query: { search: product.sku } }"
                    class="ml-auto text-sm font-medium text-sky-700 hover:text-sky-900"
                >
                    Open in Price research →
                </RouterLink>
            </div>

            <div class="mt-6">
                <h3 class="text-sm font-medium text-slate-900">Recent price changes</h3>
                <p v-if="historyLoading" class="mt-2 text-sm text-slate-600">Loading history…</p>
                <p v-else-if="history.length === 0" class="mt-2 text-sm text-slate-500">
                    No history recorded yet.
                </p>
                <ul v-else class="mt-2 divide-y divide-slate-100 rounded-md border border-slate-200">
                    <li
                        v-for="entry in history"
                        :key="entry.id"
                        class="flex flex-wrap items-baseline justify-between gap-2 px-3 py-2 text-sm"
                    >
                        <span class="tabular-nums text-slate-800">
                            {{ formatMoney2(entry.previous_price) }} →
                            {{ formatMoney2(entry.new_price) }}
                        </span>
                        <span class="text-xs text-slate-500">
                            {{ entry.source.replace(/_/g, ' ') }} ·
                            {{ formatLocalDateTime(entry.created_at) }}
                        </span>
                    </li>
                </ul>
            </div>
        </div>
    </div>
</template>
