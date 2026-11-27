<script setup lang="ts">
import { computed, onMounted, onBeforeUnmount, ref } from 'vue';
import { useRoute } from 'vue-router';
import { api } from '../lib/api';
import { formatTorontoDateTime } from '../lib/datetime';
import { buildProductsBulkSkuUrl } from '../lib/productsUrlFilters';

type PlacementLine = {
    id: string;
    sku: string;
    product_id: string | null;
    product_name: string | null;
    quantity: number;
    available_qty: number | null;
    hold_qty: number | null;
    sellable_qty: number | null;
};

type PlacementApplication = {
    id: string;
    mode: string;
    inventory_check_id: string | null;
    inventory_check_notes: string | null;
    synced_to_shopify: boolean;
    created_at: string | null;
};

type Placement = {
    id: string;
    place: string;
    placed_at: string | null;
    notes: string | null;
    status: string;
    closed_at: string | null;
    counts: { lines: number; units: number };
    lines: PlacementLine[];
    applications: PlacementApplication[];
};

type InventoryCheckOption = {
    id: string;
    notes: string | null;
    created_at: string | null;
    counts: { items: number; matched: number };
};

type ApplyResult = {
    mode: string;
    lines_touched: number;
    units_changed: number;
    skipped: Array<{ sku: string; reason: string }>;
    sync: unknown;
};

const route = useRoute();
const id = computed(() => String(route.params.id ?? ''));

const loading = ref(false);
const error = ref<string | null>(null);
const placement = ref<Placement | null>(null);
const checks = ref<InventoryCheckOption[]>([]);

const applyMode = ref<'drop_off' | 'return'>('drop_off');
const selectedCheckId = ref('');
const syncShopify = ref(false);
const applying = ref(false);
const applyError = ref<string | null>(null);
const applyResult = ref<ApplyResult | null>(null);
const syncing = ref(false);
const syncError = ref<string | null>(null);
const syncBanner = ref<string | null>(null);
const progressMessage = ref<string | null>(null);
const progressVisible = ref(false);
let progressTimer: number | null = null;
let progressPoll: number | null = null;

const isOpen = computed(() => placement.value?.status === 'open');
const openLines = computed(() =>
    (placement.value?.lines ?? []).filter((line) => line.quantity > 0),
);
const productsGridHref = computed(() => {
    const skus = openLines.value.map((line) => line.sku);

    return skus.length > 0 ? buildProductsBulkSkuUrl(skus) : null;
});

const editPlace = ref('');
const editWhen = ref('');
const editNotes = ref('');
const savingMeta = ref(false);
const saveError = ref<string | null>(null);
const saveBanner = ref<string | null>(null);

function placedAtInputValue(raw: string | null): string {
    if (raw === null || raw.trim() === '') {
        return '';
    }

    return raw.trim().slice(0, 10);
}

function syncEditFields(row: Placement): void {
    editPlace.value = row.place;
    editWhen.value = placedAtInputValue(row.placed_at);
    editNotes.value = row.notes ?? '';
}

const metaDirty = computed(() => {
    const row = placement.value;
    if (row === null) {
        return false;
    }

    return (
        editPlace.value.trim() !== row.place.trim() ||
        editWhen.value !== placedAtInputValue(row.placed_at) ||
        editNotes.value.trim() !== (row.notes ?? '').trim()
    );
});

async function loadPlacement(): Promise<void> {
    loading.value = true;
    error.value = null;
    try {
        const res = await api.get<{ data: Placement }>(`/api/v1/inventory-placements/${id.value}`);
        placement.value = res.data.data;
        syncEditFields(res.data.data);
    } catch {
        error.value = 'Failed to load hold event.';
    } finally {
        loading.value = false;
    }
}

async function loadChecks(): Promise<void> {
    try {
        const res = await api.get<{ data: InventoryCheckOption[] }>('/api/v1/inventory-check', {
            params: { per_page: 50 },
        });
        checks.value = res.data.data;
    } catch {
        checks.value = [];
    }
}

function newProgressToken(): string {
    if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
        return crypto.randomUUID();
    }

    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (ch) => {
        const n = Math.floor(Math.random() * 16);
        const v = ch === 'x' ? n : (n & 0x3) | 0x8;

        return v.toString(16);
    });
}

function stopProgress(): void {
    if (progressTimer !== null) {
        window.clearTimeout(progressTimer);
        progressTimer = null;
    }
    if (progressPoll !== null) {
        window.clearInterval(progressPoll);
        progressPoll = null;
    }
    progressVisible.value = false;
    progressMessage.value = null;
}

function startProgress(token: string): void {
    stopProgress();
    progressMessage.value = 'Working…';
    progressTimer = window.setTimeout(() => {
        progressVisible.value = true;
        void pollProgress(token);
        progressPoll = window.setInterval(() => {
            void pollProgress(token);
        }, 1000);
    }, 5000);
}

async function pollProgress(token: string): Promise<void> {
    try {
        const res = await api.get<{ data: { message: string; done: number; total: number } }>(
            `/api/v1/inventory-placements/${id.value}/sync-progress/${token}`,
        );
        const data = res.data.data;
        const total = Math.max(1, data.total);
        progressMessage.value = `${data.message} (${data.done} of ${total})`;
    } catch {
        // Keep last message while the apply/sync request is still in flight.
    }
}

async function applyScan(): Promise<void> {
    applyError.value = null;
    applyResult.value = null;
    syncBanner.value = null;
    if (!isOpen.value) {
        applyError.value = 'This hold event is closed.';
        return;
    }
    if (selectedCheckId.value.trim() === '') {
        applyError.value = 'Choose an inventory-check scan first.';
        return;
    }

    applying.value = true;
    const token = newProgressToken();
    if (syncShopify.value) {
        startProgress(token);
    }
    try {
        const res = await api.post<{ data: Placement; apply: ApplyResult }>(
            `/api/v1/inventory-placements/${id.value}/apply-scan`,
            {
                inventory_check_id: selectedCheckId.value,
                mode: applyMode.value,
                sync_shopify: syncShopify.value,
                progress_token: token,
            },
            { validateStatus: () => true },
        );
        if (res.status !== 200) {
            const msg =
                (res.data as { message?: string })?.message ?? `Apply failed (HTTP ${res.status}).`;
            throw new Error(msg);
        }
        placement.value = res.data.data;
        syncEditFields(res.data.data);
        applyResult.value = res.data.apply;
        selectedCheckId.value = '';
    } catch (e: unknown) {
        applyError.value = e instanceof Error ? e.message : 'Failed to apply scan.';
    } finally {
        stopProgress();
        applying.value = false;
    }
}

async function syncNow(): Promise<void> {
    syncError.value = null;
    syncBanner.value = null;
    if (!isOpen.value) {
        syncError.value = 'Closed hold events cannot sync.';
        return;
    }

    syncing.value = true;
    const token = newProgressToken();
    startProgress(token);
    try {
        const res = await api.post<{ data: Placement; sync: { skus: string[] } }>(
            `/api/v1/inventory-placements/${id.value}/sync-shopify`,
            { progress_token: token },
            { validateStatus: () => true },
        );
        if (res.status !== 200) {
            const msg =
                (res.data as { message?: string })?.message ?? `Sync failed (HTTP ${res.status}).`;
            throw new Error(msg);
        }
        placement.value = res.data.data;
        syncEditFields(res.data.data);
        const n = res.data.sync?.skus?.length ?? 0;
        syncBanner.value = `Synced ${n} SKU(s): pulled Shopify qty, then pushed sellable.`;
    } catch (e: unknown) {
        syncError.value = e instanceof Error ? e.message : 'Failed to sync Shopify.';
    } finally {
        stopProgress();
        syncing.value = false;
    }
}

function checkLabel(c: InventoryCheckOption): string {
    const when = c.created_at ? formatTorontoDateTime(c.created_at) : c.id.slice(0, 8);
    const note = (c.notes ?? '').trim();
    const counts = `${c.counts.matched}/${c.counts.items} matched`;

    return note !== '' ? `${when} — ${note} (${counts})` : `${when} (${counts})`;
}

async function saveMeta(): Promise<void> {
    saveError.value = null;
    saveBanner.value = null;
    if (!isOpen.value) {
        saveError.value = 'Closed hold events cannot be edited.';
        return;
    }
    const trimmedPlace = editPlace.value.trim();
    if (trimmedPlace === '') {
        saveError.value = 'Place is required.';
        return;
    }
    if (editWhen.value.trim() === '') {
        saveError.value = 'When is required.';
        return;
    }

    savingMeta.value = true;
    try {
        const res = await api.patch<{ data: Placement }>(
            `/api/v1/inventory-placements/${id.value}`,
            {
                place: trimmedPlace,
                placed_at: editWhen.value.trim(),
                notes: editNotes.value.trim() === '' ? null : editNotes.value.trim(),
            },
            { validateStatus: () => true },
        );
        if (res.status !== 200) {
            const msg =
                (res.data as { message?: string })?.message ?? `Save failed (HTTP ${res.status}).`;
            throw new Error(msg);
        }
        placement.value = res.data.data;
        syncEditFields(res.data.data);
        saveBanner.value = 'Saved.';
    } catch (e: unknown) {
        saveError.value = e instanceof Error ? e.message : 'Failed to save hold event.';
    } finally {
        savingMeta.value = false;
    }
}

onMounted(async () => {
    await Promise.all([loadPlacement(), loadChecks()]);
});

onBeforeUnmount(() => {
    stopProgress();
});
</script>

<template>
    <div class="space-y-6">
        <div>
            <h1 class="text-xl font-semibold text-slate-900">Hold event</h1>
            <a
                class="text-sm text-slate-600 underline underline-offset-2"
                href="/inventory-placements"
                >Back to hold events</a
            >
        </div>

        <p v-if="loading" class="text-sm text-slate-500">Loading…</p>
        <p v-if="error" class="text-sm text-red-600">{{ error }}</p>

        <template v-if="placement">
            <section class="rounded-lg border border-slate-200 bg-slate-50 p-4 text-sm">
                <div class="grid gap-3 md:grid-cols-2">
                    <div>
                        <label class="text-xs font-medium text-slate-700" for="hold-event-place"
                            >Place</label
                        >
                        <input
                            id="hold-event-place"
                            v-model="editPlace"
                            type="text"
                            class="mt-1 block w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm disabled:bg-slate-100"
                            :disabled="!isOpen || savingMeta"
                            data-testid="inventory-placement-edit-place"
                        />
                    </div>
                    <div>
                        <label class="text-xs font-medium text-slate-700" for="hold-event-when"
                            >When</label
                        >
                        <input
                            id="hold-event-when"
                            v-model="editWhen"
                            type="date"
                            class="mt-1 block w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm disabled:bg-slate-100"
                            :disabled="!isOpen || savingMeta"
                            data-testid="inventory-placement-edit-when"
                        />
                    </div>
                    <div>
                        <span class="text-xs font-medium text-slate-700">Status</span>
                        <div class="mt-1 font-medium">{{ placement.status }}</div>
                    </div>
                    <div>
                        <span class="text-xs font-medium text-slate-700">Open units</span>
                        <div class="mt-1">
                            {{ placement.counts.units }} across {{ placement.counts.lines }} lines
                        </div>
                    </div>
                    <div class="md:col-span-2">
                        <label class="text-xs font-medium text-slate-700" for="hold-event-notes"
                            >Note</label
                        >
                        <input
                            id="hold-event-notes"
                            v-model="editNotes"
                            type="text"
                            class="mt-1 block w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm disabled:bg-slate-100"
                            :disabled="!isOpen || savingMeta"
                            data-testid="inventory-placement-edit-notes"
                        />
                    </div>
                </div>
                <div v-if="isOpen" class="mt-3 flex flex-wrap items-center gap-3">
                    <button
                        type="button"
                        class="rounded-md bg-slate-900 px-3 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                        :disabled="!metaDirty || savingMeta"
                        data-testid="inventory-placement-save"
                        @click="saveMeta"
                    >
                        {{ savingMeta ? 'Saving…' : 'Save' }}
                    </button>
                    <p v-if="saveError" class="text-sm text-red-600">{{ saveError }}</p>
                    <p v-if="saveBanner" class="text-sm text-emerald-700">{{ saveBanner }}</p>
                </div>
            </section>

            <section
                v-if="isOpen"
                class="rounded-lg border border-slate-200 bg-white p-4 shadow-sm"
            >
                <h2 class="text-sm font-semibold text-slate-900">Apply scan</h2>
                <p class="mt-1 text-xs text-slate-500">
                    Uses a matched inventory-check session. Does not change Available — only Hold /
                    kits still out. Prefer Sync Shopify so the storefront sellable qty updates.
                </p>
                <div class="mt-3 grid gap-3 md:grid-cols-3">
                    <div>
                        <label class="text-xs font-medium text-slate-700">Mode</label>
                        <select
                            v-model="applyMode"
                            class="mt-1 block w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm"
                            data-testid="inventory-placement-apply-mode"
                        >
                            <option value="drop_off">Drop-off</option>
                            <option value="return">Return</option>
                        </select>
                    </div>
                    <div class="md:col-span-2">
                        <label class="text-xs font-medium text-slate-700"
                            >Inventory check scan</label
                        >
                        <select
                            v-model="selectedCheckId"
                            class="mt-1 block w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm"
                            data-testid="inventory-placement-apply-check"
                        >
                            <option value="">Select a scan…</option>
                            <option v-for="c in checks" :key="c.id" :value="c.id">
                                {{ checkLabel(c) }}
                            </option>
                        </select>
                    </div>
                </div>
                <label class="mt-3 flex items-center gap-2 text-sm text-slate-700">
                    <input
                        v-model="syncShopify"
                        type="checkbox"
                        data-testid="inventory-placement-sync-checkbox"
                    />
                    Sync Shopify after apply (pull qty, then push sellable)
                </label>
                <div class="mt-3 flex flex-wrap items-center gap-3">
                    <button
                        type="button"
                        class="rounded-md bg-slate-900 px-3 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                        :disabled="applying"
                        data-testid="inventory-placement-apply"
                        @click="applyScan"
                    >
                        {{ applying ? 'Applying…' : 'Apply scan' }}
                    </button>
                    <button
                        type="button"
                        class="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-800 hover:bg-slate-50 disabled:opacity-50"
                        :disabled="syncing || applying || openLines.length === 0"
                        data-testid="inventory-placement-sync"
                        @click="syncNow"
                    >
                        {{ syncing ? 'Syncing…' : 'Sync Shopify now' }}
                    </button>
                </div>
                <p
                    v-if="progressVisible && progressMessage"
                    class="mt-2 text-sm text-slate-600"
                    data-testid="inventory-placement-progress"
                >
                    {{ progressMessage }}
                </p>
                <p v-if="applyError" class="mt-2 text-sm text-red-600">{{ applyError }}</p>
                <p v-if="syncError" class="mt-2 text-sm text-red-600">{{ syncError }}</p>
                <p v-if="syncBanner" class="mt-2 text-sm text-emerald-700">{{ syncBanner }}</p>
                <div
                    v-if="applyResult"
                    class="mt-3 rounded-md border border-slate-200 bg-slate-50 p-3 text-xs text-slate-700"
                    data-testid="inventory-placement-apply-result"
                >
                    <div>
                        Applied {{ applyResult.mode }} · lines {{ applyResult.lines_touched }} ·
                        units {{ applyResult.units_changed }}
                        <span v-if="applyResult.sync"> · Shopify sync ran</span>
                    </div>
                    <ul v-if="applyResult.skipped.length > 0" class="mt-2 list-disc pl-5">
                        <li v-for="(row, idx) in applyResult.skipped" :key="idx">
                            {{ row.sku }}: {{ row.reason }}
                        </li>
                    </ul>
                </div>
            </section>

            <section>
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-sm font-semibold text-slate-900">Open lines</h2>
                    <a
                        v-if="productsGridHref"
                        class="text-sm text-slate-700 underline underline-offset-2"
                        :href="productsGridHref"
                        data-testid="inventory-placement-products-link"
                        >View these products</a
                    >
                </div>
                <div
                    class="mt-2 max-h-[50vh] overflow-auto rounded-lg border border-slate-200 bg-white"
                    data-testid="inventory-placement-lines-scroll"
                >
                    <table
                        class="min-w-full text-left text-xs"
                        data-testid="inventory-placement-lines-table"
                    >
                        <thead
                            class="sticky top-0 z-20 bg-white text-slate-600 shadow-sm"
                            data-testid="inventory-placement-lines-header"
                        >
                            <tr>
                                <th class="px-2 py-1">SKU</th>
                                <th class="px-2 py-1">Product</th>
                                <th class="px-2 py-1 text-right">Out</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-if="openLines.length === 0">
                                <td colspan="3" class="px-2 py-4 text-center text-slate-500">
                                    No open lines.
                                </td>
                            </tr>
                            <tr
                                v-for="line in openLines"
                                :key="line.id"
                                class="border-t border-slate-200"
                            >
                                <td class="px-2 py-1 font-mono">{{ line.sku }}</td>
                                <td class="px-2 py-1">{{ line.product_name ?? '' }}</td>
                                <td class="px-2 py-1 text-right tabular-nums">
                                    {{ line.quantity }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <section>
                <h2 class="text-sm font-semibold text-slate-900">Applied scans</h2>
                <ul class="mt-2 space-y-1 text-sm text-slate-700">
                    <li v-if="(placement.applications ?? []).length === 0" class="text-slate-500">
                        None yet.
                    </li>
                    <li
                        v-for="app in placement.applications"
                        :key="app.id"
                        class="rounded border border-slate-200 bg-white px-3 py-2"
                    >
                        <span class="font-medium">{{ app.mode }}</span>
                        ·
                        {{ app.created_at ? formatTorontoDateTime(app.created_at) : '—' }}
                        <span v-if="app.inventory_check_notes">
                            — {{ app.inventory_check_notes }}
                        </span>
                        <span v-if="app.synced_to_shopify" class="text-emerald-700">
                            · synced
                        </span>
                        <a
                            v-if="app.inventory_check_id"
                            class="ml-2 text-slate-600 underline underline-offset-2"
                            :href="`/inventory-check/${app.inventory_check_id}`"
                            >View scan</a
                        >
                    </li>
                </ul>
            </section>
        </template>
    </div>
</template>
