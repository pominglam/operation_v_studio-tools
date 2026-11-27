<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import ConfirmDialog from '../components/ui/ConfirmDialog.vue';
import { api, extractApiError } from '../lib/api';

type PlamodStockWatchRow = {
    id: string;
    plamod_sku: string;
    pdp_url: string;
    product_name: string | null;
    enabled: boolean;
    last_stock_state: string | null;
    last_checked_at: string | null;
    notified_at: string | null;
};

const rows = ref<PlamodStockWatchRow[]>([]);
const loading = ref(false);
const savingUrls = ref(false);
const runningCheck = ref(false);
const pdpUrlsText = ref('');
const errorMessage = ref<string | null>(null);
const successMessage = ref<string | null>(null);
const confirmDelete = ref<PlamodStockWatchRow | null>(null);
const togglingId = ref<string | null>(null);
const listFilter = ref('');

function stockLabel(state: string | null): string {
    if (!state) {
        return '—';
    }
    return state.replace(/_/g, ' ');
}

function rowSearchHaystack(row: PlamodStockWatchRow): string {
    const status = row.enabled ? stockLabel(row.last_stock_state) : 'not monitored';
    const watch = row.enabled ? 'on' : 'off';

    return [
        row.plamod_sku,
        row.product_name ?? '',
        status,
        watch,
        row.pdp_url,
    ]
        .join(' ')
        .toLowerCase();
}

const filteredRows = computed(() => {
    const needle = listFilter.value.trim().toLowerCase();
    if (needle === '') {
        return rows.value;
    }

    return rows.value.filter((row) => rowSearchHaystack(row).includes(needle));
});

async function fetchRows(): Promise<void> {
    loading.value = true;
    errorMessage.value = null;
    try {
        const res = await api.get<{ data: PlamodStockWatchRow[] }>('/api/v1/plamod/stock-watches');
        rows.value = res.data.data ?? [];
    } catch (err) {
        errorMessage.value = extractApiError(err);
    } finally {
        loading.value = false;
    }
}

async function addWatches(): Promise<void> {
    const text = pdpUrlsText.value.trim();
    if (text === '' || savingUrls.value) {
        return;
    }
    savingUrls.value = true;
    errorMessage.value = null;
    successMessage.value = null;
    try {
        const res = await api.post<{
            data: PlamodStockWatchRow[];
            skipped_duplicates: string[];
            skipped_watch_off: string[];
            invalid_lines: string[];
        }>('/api/v1/plamod/stock-watches', { pdp_urls_text: text });
        const parts: string[] = [];
        const created = res.data.data?.length ?? 0;
        if (created > 0) {
            parts.push(`Added ${created} watch${created === 1 ? '' : 'es'}.`);
        }
        if (res.data.skipped_duplicates?.length) {
            parts.push(`Already watching: ${res.data.skipped_duplicates.join(', ')}.`);
        }
        if (res.data.skipped_watch_off?.length) {
            parts.push(
                `On list with watch off (not re-enabled): ${res.data.skipped_watch_off.join(', ')}.`,
            );
        }
        if (res.data.invalid_lines?.length) {
            parts.push(`Invalid lines: ${res.data.invalid_lines.join('; ')}.`);
        }
        successMessage.value = parts.join(' ') || 'Nothing new to add.';
        pdpUrlsText.value = '';
        await fetchRows();
    } catch (err) {
        errorMessage.value = extractApiError(err);
    } finally {
        savingUrls.value = false;
    }
}

async function setEnabled(row: PlamodStockWatchRow, enabled: boolean): Promise<void> {
    if (togglingId.value === row.id) {
        return;
    }
    togglingId.value = row.id;
    errorMessage.value = null;
    try {
        const res = await api.patch<{ data: PlamodStockWatchRow }>(
            `/api/v1/plamod/stock-watches/${row.id}`,
            { enabled },
        );
        const updated = res.data.data;
        rows.value = rows.value.map((item) => (item.id === row.id ? updated : item));
    } catch (err) {
        errorMessage.value = extractApiError(err);
    } finally {
        togglingId.value = null;
    }
}

async function deleteRow(row: PlamodStockWatchRow): Promise<void> {
    errorMessage.value = null;
    try {
        await api.delete(`/api/v1/plamod/stock-watches/${row.id}`);
        rows.value = rows.value.filter((item) => item.id !== row.id);
        successMessage.value = `Removed watch for ${row.plamod_sku}.`;
    } catch (err) {
        errorMessage.value = extractApiError(err);
    } finally {
        confirmDelete.value = null;
    }
}

async function runCheckNow(): Promise<void> {
    if (runningCheck.value) {
        return;
    }
    runningCheck.value = true;
    errorMessage.value = null;
    successMessage.value = null;
    try {
        await api.post('/api/v1/plamod/stock-watches/run-check');
        successMessage.value = 'Check queued — refresh in a minute after the job finishes.';
    } catch (err) {
        errorMessage.value = extractApiError(err);
    } finally {
        runningCheck.value = false;
    }
}

onMounted(() => {
    void fetchRows();
});
</script>

<template>
    <div class="space-y-4">
        <div>
            <h1 class="text-xl font-semibold text-slate-900">Plamod stock watch</h1>
            <p class="mt-1 text-sm text-slate-600">
                Paste Plamod retailer PDP URLs for out-of-stock kits you want to monitor. The
                scheduler checks every 2 hours (chunked PDP scrapes). In-stock alerts and system
                failure emails are configured on
                <RouterLink class="text-slate-900 underline" to="/maintenance">Maintenance</RouterLink>.
            </p>
        </div>

        <div
            v-if="errorMessage"
            class="rounded-md border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-800"
        >
            {{ errorMessage }}
        </div>
        <div
            v-if="successMessage"
            class="rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-800"
        >
            {{ successMessage }}
        </div>

        <div class="rounded-lg border border-slate-200 bg-white p-4">
            <label class="block text-sm font-medium text-slate-900">Add PDP URLs</label>
            <p class="mt-1 text-xs text-slate-600">One URL per line, e.g. https://plamod.com/retailer/products/5057593</p>
            <textarea
                v-model="pdpUrlsText"
                class="mt-2 min-h-[120px] w-full rounded-md border border-slate-200 px-3 py-2 font-mono text-sm"
                placeholder="https://plamod.com/retailer/products/…"
            />
            <div class="mt-3 flex flex-wrap gap-2">
                <button
                    type="button"
                    class="rounded-md bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    :disabled="savingUrls || pdpUrlsText.trim() === ''"
                    @click="addWatches"
                >
                    {{ savingUrls ? 'Adding…' : 'Add to watch list' }}
                </button>
                <button
                    type="button"
                    class="rounded-md border border-slate-200 bg-white px-4 py-2 text-sm font-medium text-slate-900 hover:bg-slate-50 disabled:opacity-50"
                    :disabled="runningCheck"
                    @click="runCheckNow"
                >
                    {{ runningCheck ? 'Queueing…' : 'Run check now' }}
                </button>
            </div>
        </div>

        <div class="rounded-lg border border-slate-200 bg-white">
            <div
                class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-4 py-3"
            >
                <label class="flex min-w-[12rem] flex-1 items-center gap-2 text-sm text-slate-700">
                    <span class="sr-only">Filter watch list</span>
                    <input
                        v-model="listFilter"
                        type="search"
                        data-testid="plamod-stock-watch-filter"
                        class="w-full max-w-md rounded-md border border-slate-200 px-3 py-2 text-sm text-slate-900 placeholder:text-slate-400"
                        placeholder="Filter by name, SKU, status, or watch on/off…"
                    />
                </label>
                <p class="text-sm text-slate-600">
                    <template v-if="loading">Loading…</template>
                    <template v-else>
                        Showing
                        <span class="font-medium text-slate-900">{{ filteredRows.length }}</span>
                        of
                        <span class="font-medium text-slate-900">{{ rows.length }}</span>
                    </template>
                </p>
            </div>
            <div class="overflow-auto">
            <table class="min-w-full text-left text-sm">
                <thead class="border-b border-slate-200 bg-slate-50 text-xs uppercase text-slate-600">
                    <tr>
                        <th class="px-3 py-2">Product</th>
                        <th class="px-3 py-2">SKU</th>
                        <th class="px-3 py-2">Status</th>
                        <th class="px-3 py-2">Last checked</th>
                        <th class="px-3 py-2">Notified</th>
                        <th class="px-3 py-2">Watch</th>
                        <th class="px-3 py-2"></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-if="loading">
                        <td colspan="7" class="px-3 py-6 text-center text-slate-500">Loading…</td>
                    </tr>
                    <tr v-else-if="rows.length === 0">
                        <td colspan="7" class="px-3 py-6 text-center text-slate-500">No watches yet.</td>
                    </tr>
                    <tr v-else-if="filteredRows.length === 0">
                        <td colspan="7" class="px-3 py-6 text-center text-slate-500">
                            No watches match “{{ listFilter.trim() }}”.
                        </td>
                    </tr>
                    <tr
                        v-for="row in filteredRows"
                        v-else
                        :key="row.id"
                        class="border-b border-slate-100 hover:bg-slate-50"
                    >
                        <td class="px-3 py-2 align-top">
                            <a
                                :href="row.pdp_url"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="text-slate-900 underline"
                            >
                                {{ row.product_name || row.plamod_sku }}
                            </a>
                        </td>
                        <td class="px-3 py-2 align-top font-mono text-xs">{{ row.plamod_sku }}</td>
                        <td class="px-3 py-2 align-top capitalize">
                            {{
                                row.enabled
                                    ? stockLabel(row.last_stock_state)
                                    : 'Not monitored'
                            }}
                        </td>
                        <td class="px-3 py-2 align-top text-xs text-slate-600">
                            {{
                                row.enabled && row.last_checked_at
                                    ? new Date(row.last_checked_at).toLocaleString()
                                    : '—'
                            }}
                        </td>
                        <td class="px-3 py-2 align-top text-xs text-slate-600">
                            {{ row.notified_at ? new Date(row.notified_at).toLocaleString() : '—' }}
                        </td>
                        <td class="px-3 py-2 align-top">
                            <label class="inline-flex items-center gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    class="rounded border-slate-300"
                                    :checked="row.enabled"
                                    :disabled="togglingId === row.id"
                                    @change="
                                        setEnabled(row, ($event.target as HTMLInputElement).checked)
                                    "
                                />
                                {{ row.enabled ? 'On' : 'Off' }}
                            </label>
                        </td>
                        <td class="px-3 py-2 align-top">
                            <button
                                type="button"
                                class="text-sm text-rose-700 hover:underline"
                                @click="confirmDelete = row"
                            >
                                Delete
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
            </div>
        </div>

        <ConfirmDialog
            :open="confirmDelete !== null"
            title="Remove watch?"
            :message="
                confirmDelete
                    ? `Stop monitoring ${confirmDelete.plamod_sku} on Plamod?`
                    : ''
            "
            confirm-label="Delete"
            @cancel="confirmDelete = null"
            @confirm="confirmDelete && deleteRow(confirmDelete)"
        />
    </div>
</template>
