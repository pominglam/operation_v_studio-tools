<script setup lang="ts">
import { computed, ref, watch } from 'vue';

export type BulkStorePreorderSettings = {
    deposit_percent: string;
    cap_qty: number | null;
    window_ends_on: string | null;
    eta_date: string | null;
};

export type BulkStorePreorderResult = {
    opened: number;
    reopened: number;
    skipped_open: number;
    skipped_missing_price: number;
    skipped_missing_price_skus: string[];
    skipped_archived: number;
    skipped_archived_skus: string[];
    shopify_queued: number;
};

const props = defineProps<{
    open: boolean;
    selectedCount: number;
    busy: boolean;
    defaultDepositPercent: string;
    error: string | null;
}>();

const emit = defineEmits<{
    (event: 'cancel'): void;
    (event: 'confirm', settings: BulkStorePreorderSettings): void;
}>();

const depositPercent = ref('');
const capQty = ref('');
const windowEndsOn = ref('');
const etaDate = ref('');
const localError = ref<string | null>(null);

watch(
    () => props.open,
    (open) => {
        if (!open) return;
        depositPercent.value = props.defaultDepositPercent;
        capQty.value = '';
        windowEndsOn.value = '';
        etaDate.value = '';
        localError.value = null;
    },
);

const overLimit = computed(() => props.selectedCount > 100);

function confirm(): void {
    localError.value = null;
    const deposit = Number(depositPercent.value);
    if (!Number.isFinite(deposit) || deposit < 1 || deposit > 100) {
        localError.value = 'Deposit percent must be between 1 and 100.';
        return;
    }

    const capText = String(capQty.value).trim();
    const cap = capText === '' ? null : Number(capText);
    if (cap !== null && (!Number.isInteger(cap) || cap < 1 || cap > 9999)) {
        localError.value = 'Cap must be blank or a whole number from 1 to 9999.';
        return;
    }

    emit('confirm', {
        deposit_percent: deposit.toFixed(2),
        cap_qty: cap,
        window_ends_on: windowEndsOn.value || null,
        eta_date: etaDate.value || null,
    });
}
</script>

<template>
    <Teleport to="body">
        <div
            v-if="open"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4"
            role="dialog"
            aria-modal="true"
            data-testid="bulk-store-preorder-dialog"
            @click.self="emit('cancel')"
        >
            <div class="w-full max-w-lg rounded-lg bg-white p-4 shadow-xl">
                <h2 class="text-base font-semibold text-slate-900">
                    Offer selected products as preorders
                </h2>
                <p class="mt-1 text-sm text-slate-600">
                    Opens or reopens
                    <span class="font-semibold text-slate-900">{{ selectedCount }}</span>
                    existing product(s) on the Pre-orders shelf. Existing catalog prices, products,
                    images, handles, and sales history are preserved. Shopify checkout charges the
                    deposit.
                </p>

                <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <label class="block text-sm text-slate-700">
                        Deposit %
                        <input
                            v-model="depositPercent"
                            type="number"
                            min="1"
                            max="100"
                            step="1"
                            class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2"
                            data-testid="bulk-store-preorder-deposit"
                        />
                    </label>
                    <label class="block text-sm text-slate-700">
                        Cap per product
                        <input
                            v-model="capQty"
                            type="number"
                            min="1"
                            max="9999"
                            step="1"
                            placeholder="No cap"
                            class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2"
                            data-testid="bulk-store-preorder-cap"
                        />
                    </label>
                    <label class="block text-sm text-slate-700">
                        Closing date
                        <input
                            v-model="windowEndsOn"
                            type="date"
                            class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2"
                            data-testid="bulk-store-preorder-closing"
                        />
                    </label>
                    <label class="block text-sm text-slate-700">
                        ETA
                        <input
                            v-model="etaDate"
                            type="date"
                            class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2"
                            data-testid="bulk-store-preorder-eta"
                        />
                    </label>
                </div>

                <p class="mt-3 text-xs text-slate-500">
                    A blank cap allows unlimited preorder checkout until the offer is closed.
                    Archived products and products without a selling price are skipped.
                </p>
                <p v-if="overLimit" class="mt-3 text-sm text-rose-700">
                    Select at most 100 products at a time.
                </p>
                <p v-if="localError" class="mt-3 text-sm text-rose-700">{{ localError }}</p>
                <p v-else-if="error" class="mt-3 text-sm text-rose-700">{{ error }}</p>

                <div class="mt-4 flex justify-end gap-2">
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
                        class="rounded-md bg-violet-700 px-3 py-2 text-sm font-medium text-white hover:bg-violet-800 disabled:opacity-50"
                        :disabled="busy || selectedCount < 1 || overLimit"
                        data-testid="bulk-store-preorder-confirm"
                        @click="confirm"
                    >
                        {{ busy ? 'Opening and pushing…' : 'Open & push to Shopify' }}
                    </button>
                </div>
            </div>
        </div>
    </Teleport>
</template>
