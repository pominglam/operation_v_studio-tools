<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import { api } from '../lib/api';

type PickListRow = {
    order_name: string;
    first_name: string;
    last_name: string;
    email: string;
    phone: string;
    qty: number;
    price: string;
    deposit: string;
    balance: string;
    preorder_date: string;
    fulfillment: string;
};

type PickListProduct = {
    sku: string;
    name: string;
    row_count: number;
    rows: PickListRow[];
};

type PickListPayload = {
    po_uuid: string;
    po_label: string;
    print_date: string;
    amounts_before_tax: boolean;
    products: PickListProduct[];
};

const route = useRoute();
const poId = computed(() => String(route.params.id ?? ''));

const loading = ref(true);
const error = ref<string | null>(null);
const data = ref<PickListPayload | null>(null);

const totalRows = computed(() =>
    (data.value?.products ?? []).reduce((sum, product) => sum + product.row_count, 0),
);

async function load(): Promise<void> {
    loading.value = true;
    error.value = null;
    try {
        const res = await api.get<{ ok: boolean; data: PickListPayload }>(
            `/api/v1/purchase-orders/${poId.value}/preorder-pick-list`,
            { validateStatus: () => true },
        );
        if (res.status !== 200 || !res.data?.ok) {
            throw new Error(`Failed to load preorder pick list (HTTP ${res.status}).`);
        }
        data.value = res.data.data;
    } catch (e: unknown) {
        error.value = e instanceof Error ? e.message : 'Failed to load preorder pick list.';
        data.value = null;
    } finally {
        loading.value = false;
    }
}

function printList(): void {
    window.print();
}

onMounted(() => {
    void load();
});
</script>

<template>
    <div class="pick-list-root min-h-screen bg-white text-slate-900">
        <div class="no-print border-b border-slate-200 bg-slate-50 px-4 py-3">
            <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3">
                <div class="text-sm text-slate-700">
                    <router-link
                        :to="`/purchase-orders/${poId}`"
                        class="text-sky-700 hover:underline"
                    >
                        ← Back to PO
                    </router-link>
                </div>
                <button
                    type="button"
                    class="rounded-md bg-slate-900 px-3 py-1.5 text-sm font-medium text-white hover:bg-slate-800 disabled:cursor-not-allowed disabled:opacity-60"
                    data-testid="po-preorder-pick-list-print"
                    :disabled="loading || !!error || !data || data.products.length === 0"
                    @click="printList"
                >
                    Print
                </button>
            </div>
        </div>

        <div
            class="pick-list-body mx-auto max-w-6xl px-4 py-6"
            data-testid="po-preorder-pick-list"
        >
            <p v-if="loading" class="text-sm text-slate-600">Loading preorder pick list…</p>
            <p v-else-if="error" class="text-sm text-rose-700">{{ error }}</p>
            <template v-else-if="data">
                <header class="mb-6">
                    <h1 class="text-xl font-semibold">PO {{ data.po_label }}</h1>
                    <p class="mt-1 text-sm text-slate-700">Print date: {{ data.print_date }}</p>
                    <p class="mt-1 text-sm font-medium text-slate-800">Amounts before tax</p>
                    <p v-if="data.products.length === 0" class="mt-3 text-sm text-slate-600">
                        No unfulfilled store-preorder units on this PO.
                    </p>
                    <p v-else class="mt-1 text-sm text-slate-600">
                        {{ data.products.length }} product{{ data.products.length === 1 ? '' : 's' }},
                        {{ totalRows }} row{{ totalRows === 1 ? '' : 's' }}
                    </p>
                </header>

                <section
                    v-for="product in data.products"
                    :key="product.sku"
                    class="pick-list-product mb-8 break-inside-avoid"
                >
                    <h2 class="mb-2 text-base font-semibold">
                        {{ product.name }} · {{ product.sku }} · {{ product.row_count }} row{{
                            product.row_count === 1 ? '' : 's'
                        }}
                    </h2>
                    <div class="pick-list-table-wrap overflow-x-auto">
                        <table class="pick-list-table w-full border-collapse text-left text-xs">
                            <thead>
                                <tr class="border-b border-slate-300">
                                    <th class="py-1.5 pr-2 font-semibold">Order</th>
                                    <th class="py-1.5 pr-2 font-semibold">First</th>
                                    <th class="py-1.5 pr-2 font-semibold">Last</th>
                                    <th class="py-1.5 pr-2 font-semibold">Email</th>
                                    <th class="py-1.5 pr-2 font-semibold">Phone</th>
                                    <th class="py-1.5 pr-2 text-right font-semibold">Qty</th>
                                    <th class="py-1.5 pr-2 text-right font-semibold">Price</th>
                                    <th class="py-1.5 pr-2 text-right font-semibold">Deposit</th>
                                    <th class="py-1.5 pr-2 text-right font-semibold">Balance</th>
                                    <th class="py-1.5 pr-2 font-semibold">Preorder date</th>
                                    <th class="py-1.5 font-semibold">Fulfillment</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="(row, idx) in product.rows"
                                    :key="`${product.sku}-${row.order_name}-${idx}`"
                                    class="border-b border-slate-200 align-top"
                                >
                                    <td class="cell-nowrap py-1.5 pr-2 whitespace-nowrap">
                                        {{ row.order_name }}
                                    </td>
                                    <td class="py-1.5 pr-2">{{ row.first_name }}</td>
                                    <td class="py-1.5 pr-2">{{ row.last_name }}</td>
                                    <td class="cell-email py-1.5 pr-2">{{ row.email }}</td>
                                    <td class="cell-nowrap py-1.5 pr-2 whitespace-nowrap">
                                        {{ row.phone }}
                                    </td>
                                    <td class="py-1.5 pr-2 text-right tabular-nums">{{ row.qty }}</td>
                                    <td class="py-1.5 pr-2 text-right tabular-nums">
                                        {{ row.price }}
                                    </td>
                                    <td class="py-1.5 pr-2 text-right tabular-nums">
                                        {{ row.deposit }}
                                    </td>
                                    <td class="py-1.5 pr-2 text-right tabular-nums">
                                        {{ row.balance }}
                                    </td>
                                    <td class="cell-nowrap py-1.5 pr-2 whitespace-nowrap">
                                        {{ row.preorder_date }}
                                    </td>
                                    <td class="cell-fulfillment py-1.5">{{ row.fulfillment }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            </template>
        </div>
    </div>
</template>

<style scoped>
@media print {
    @page {
        size: portrait;
        margin: 0.35in;
    }

    .no-print {
        display: none !important;
    }

    .pick-list-root,
    .pick-list-body {
        max-width: none !important;
        width: 100% !important;
        margin: 0 !important;
        padding: 0 !important;
    }

    .pick-list-body header h1 {
        font-size: 12pt !important;
    }

    .pick-list-body header p,
    .pick-list-product h2 {
        font-size: 8pt !important;
        margin-top: 2px !important;
        margin-bottom: 4px !important;
    }

    .pick-list-table-wrap {
        overflow: visible !important;
        width: 100% !important;
    }

    .pick-list-table {
        width: 100% !important;
        table-layout: fixed !important;
        font-size: 6.5pt !important;
    }

    .pick-list-table th,
    .pick-list-table td {
        padding: 1px 2px !important;
        overflow-wrap: anywhere;
        word-break: break-word;
        white-space: normal !important;
        vertical-align: top;
    }

    .pick-list-table .cell-nowrap {
        white-space: normal !important;
    }

    .pick-list-product {
        break-inside: avoid;
        page-break-inside: avoid;
    }

    :global(body) {
        background: white !important;
    }

    :global(html),
    :global(body),
    :global(#app),
    :global(main) {
        width: 100% !important;
        max-width: none !important;
        overflow: visible !important;
    }
}
</style>
