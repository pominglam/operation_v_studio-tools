<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { api } from '../lib/api';
import { formatTorontoDateTime } from '../lib/datetime';
import { formatMoney2OrEmpty } from '../lib/money';
import BulkExportDialog, {
    type ProductsBulkExportType,
} from '../components/products/BulkExportDialog.vue';
import InventoryCheckApplyDialog, {
    type ReconcileCandidate,
} from '../components/inventory/InventoryCheckApplyDialog.vue';
import InventoryCheckResolveProductDialog, {
    type InventoryCheckResolveItem,
} from '../components/inventory/InventoryCheckResolveProductDialog.vue';

type InventoryCheckItem = {
    id: number;
    product_id: string | null;
    barcode_scanned: string | null;
    handle: string | null;
    vendor: string | null;
    sku: string;
    type: string | null;
    product_name: string | null;
    english_name: string | null;
    available_amount: number | null;
    selling_price: string | null;
    quantity_in_store: number | null;
    difference: number | null;
    notes: string | null;
    match_status: 'matched' | 'unmatched' | 'ambiguous';
    match_error: string | null;
    applied: boolean;
    applied_at: string | null;
};

type InventoryCheck = {
    id: string;
    name: string | null;
    notes: string | null;
    source: string | null;
    uploaded_file_path: string | null;
    workflow_state?: string | null;
    created_by_role?: string | null;
    applied_at?: string | null;
    counts: {
        items: number;
        units: number;
        matched: number;
        unmatched: number;
        ambiguous: number;
        applied: number;
    };
    items: InventoryCheckItem[];
    created_at: string | null;
};

const route = useRoute();
const router = useRouter();
const id = computed(() => String(route.params.id ?? ''));

const loading = ref(false);
const error = ref<string | null>(null);
const check = ref<InventoryCheck | null>(null);
const applying = ref(false);
const applyDialogOpen = ref(false);
const pullShopify = ref(true);
const pushShopify = ref(true);
const applyBanner = ref<string | null>(null);
const progressMessage = ref<string | null>(null);
const progressVisible = ref(false);
let progressTimer: number | null = null;
let progressPoll: number | null = null;
const applyQuantity = ref(true);
const applyName = ref(false);
const applyQuantityMode = ref<'overwrite' | 'increment' | 'reconcile'>('overwrite');
const reconcileLoading = ref(false);
const reconcileError = ref<string | null>(null);
const reconcileScopes = ref<string[]>([]);
const reconcileCandidates = ref<ReconcileCandidate[]>([]);
const zeroProductIds = ref<string[]>([]);
const savingLine = ref<Record<number, true>>({});
const quantityDrafts = ref<Record<number, string>>({});
const nameDrafts = ref<Record<number, string>>({});
const exportOpen = ref(false);
const exportBusy = ref(false);
const exportError = ref<string | null>(null);
const resolveItem = ref<InventoryCheckResolveItem | null>(null);
const resolveIntent = ref<'resolve' | 'reassign'>('resolve');
const sessionNoteDraft = ref<string | null>(null);
const savingSessionNote = ref(false);
const vendorOptions = ref<string[]>([]);
const mainTypeOptions = ref<string[]>([]);
const typeOptions = ref<string[]>([]);

const filter = ref<'all' | 'applied' | 'unapplied' | 'unmatched' | 'ambiguous'>('all');
const search = ref('');

type InventoryCheckSortKey =
    | 'handle'
    | 'vendor'
    | 'sku'
    | 'type'
    | 'product_name'
    | 'selling_price'
    | 'quantity_in_store'
    | 'available_amount'
    | 'difference'
    | 'notes'
    | 'match_error';

const sortColumns: { key: InventoryCheckSortKey; label: string; align: 'left' | 'right' }[] = [
    { key: 'handle', label: 'Handle', align: 'left' },
    { key: 'vendor', label: 'Vendor', align: 'left' },
    { key: 'sku', label: 'SKU', align: 'left' },
    { key: 'type', label: 'Type', align: 'left' },
    { key: 'product_name', label: 'Product Name', align: 'left' },
    { key: 'selling_price', label: 'Selling price', align: 'right' },
    { key: 'quantity_in_store', label: 'Qty in store', align: 'right' },
    { key: 'available_amount', label: 'Available amount', align: 'right' },
    { key: 'difference', label: 'Difference', align: 'right' },
    { key: 'notes', label: 'Row notes (CSV)', align: 'left' },
    { key: 'match_error', label: 'Error', align: 'left' },
];

const numericSortKeys = new Set<InventoryCheckSortKey>([
    'selling_price',
    'quantity_in_store',
    'available_amount',
    'difference',
]);

const sortBy = ref<InventoryCheckSortKey | null>(null);
const sortDir = ref<'asc' | 'desc'>('asc');

function toggleSort(key: InventoryCheckSortKey): void {
    if (sortBy.value === key) {
        sortDir.value = sortDir.value === 'asc' ? 'desc' : 'asc';
        return;
    }

    sortBy.value = key;
    sortDir.value = numericSortKeys.has(key) ? 'desc' : 'asc';
}

function sortIndicator(key: InventoryCheckSortKey): string {
    if (sortBy.value !== key) return '';

    return sortDir.value === 'asc' ? '▲' : '▼';
}

function ariaSort(key: InventoryCheckSortKey): 'ascending' | 'descending' | 'none' {
    if (sortBy.value !== key) return 'none';

    return sortDir.value === 'asc' ? 'ascending' : 'descending';
}

const filteredItems = computed(() => {
    if (!check.value) return [];
    const q = search.value.trim().toLowerCase();
    return check.value.items.filter((it) => {
        if (filter.value === 'applied' && !it.applied) return false;
        if (filter.value === 'unapplied' && it.applied) return false;
        if (filter.value === 'unmatched' && it.match_status !== 'unmatched') return false;
        if (filter.value === 'ambiguous' && it.match_status !== 'ambiguous') return false;

        if (q === '') return true;
        const hay =
            `${it.handle ?? ''} ${it.vendor ?? ''} ${it.sku} ${it.product_name ?? ''} ${it.english_name ?? ''} ${it.notes ?? ''}`.toLowerCase();
        return hay.includes(q);
    });
});

function sortValue(item: InventoryCheckItem, key: InventoryCheckSortKey): string | number | null {
    if (key === 'product_name') {
        const name = nameValueFor(item).trim();

        return name === '' ? null : name;
    }

    if (key === 'quantity_in_store') {
        const raw = qtyValueFor(item).trim();
        if (raw === '') return null;
        const parsed = Number.parseInt(raw, 10);

        return Number.isFinite(parsed) ? parsed : null;
    }

    if (key === 'selling_price') {
        const raw = (item.selling_price ?? '').trim();
        if (raw === '') return null;
        const parsed = Number.parseFloat(raw);

        return Number.isFinite(parsed) ? parsed : null;
    }

    if (key === 'available_amount' || key === 'difference') {
        return item[key];
    }

    const text = (item[key] ?? '').trim();

    return text === '' ? null : text;
}

const sortedItems = computed(() => {
    const items = filteredItems.value;
    const key = sortBy.value;
    if (key === null) return items;

    const direction = sortDir.value === 'asc' ? 1 : -1;

    return items
        .map((item, index) => ({ item, index }))
        .sort((left, right) => {
            const leftValue = sortValue(left.item, key);
            const rightValue = sortValue(right.item, key);
            if (leftValue === null || rightValue === null) {
                if (leftValue === null && rightValue === null) return left.index - right.index;

                return leftValue === null ? 1 : -1;
            }

            const compared =
                typeof leftValue === 'number' && typeof rightValue === 'number'
                    ? leftValue - rightValue
                    : String(leftValue).localeCompare(String(rightValue), undefined, {
                          numeric: true,
                          sensitivity: 'base',
                      });

            return compared === 0 ? left.index - right.index : compared * direction;
        })
        .map((row) => row.item);
});

const exportProductIds = computed<string[]>(() => {
    if (!check.value) return [];
    const ids = check.value.items
        .map((it) => (typeof it.product_id === 'string' ? it.product_id.trim() : ''))
        .filter((v) => v !== '');

    return Array.from(new Set(ids));
});

async function load(): Promise<void> {
    loading.value = true;
    error.value = null;
    try {
        const res = await api.get<{ data: InventoryCheck }>(`/api/v1/inventory-check/${id.value}`);
        check.value = res.data.data;
        sessionNoteDraft.value = null;
    } catch {
        error.value = 'Failed to load inventory check session.';
    } finally {
        loading.value = false;
    }
}

function downloadCsv(): void {
    window.location.assign(`/api/v1/inventory-check/${id.value}/download`);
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
    progressMessage.value = 'Syncing with Shopify…';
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
            `/api/v1/inventory-check/${id.value}/sync-progress/${token}`,
        );
        const data = res.data.data;
        const total = Math.max(1, data.total);
        progressMessage.value = `${data.message} (${data.done} of ${total})`;
    } catch {
        // Keep last message while apply is in flight.
    }
}

async function loadReconcilePreview(): Promise<void> {
    reconcileLoading.value = true;
    reconcileError.value = null;
    reconcileScopes.value = [];
    reconcileCandidates.value = [];
    zeroProductIds.value = [];
    try {
        const res = await api.get<{
            data: {
                scopes?: string[];
                types?: string[];
                candidates: ReconcileCandidate[];
            };
        }>(`/api/v1/inventory-check/${id.value}/reconcile-preview`);
        reconcileScopes.value = res.data.data.scopes ?? res.data.data.types ?? [];
        reconcileCandidates.value = res.data.data.candidates ?? [];
        zeroProductIds.value = reconcileCandidates.value.map((row) => row.id);
    } catch {
        reconcileError.value = 'Failed to load products to zero for reconcile.';
    } finally {
        reconcileLoading.value = false;
    }
}

async function openApplyDialog(): Promise<void> {
    if (!check.value || applying.value || loading.value) return;
    if (!applyQuantity.value && !applyName.value) return;
    applyDialogOpen.value = true;
    if (applyQuantityMode.value === 'reconcile' && applyQuantity.value) {
        await loadReconcilePreview();
    } else {
        reconcileError.value = null;
        reconcileScopes.value = [];
        reconcileCandidates.value = [];
        zeroProductIds.value = [];
    }
}

function closeApplyDialog(): void {
    if (applying.value) return;
    applyDialogOpen.value = false;
}

function formatApplyBanner(data: {
    applied: number;
    skipped: number;
    zeroed?: number;
    shopify?: {
        push?: { pushed?: number; failed?: number; missing_mirror?: number } | null;
    };
}): string {
    const parts = [`Applied ${data.applied} line(s).`];
    if (data.skipped > 0) {
        parts.push(`${data.skipped} skipped.`);
    }
    if ((data.zeroed ?? 0) > 0) {
        parts.push(`Zeroed ${data.zeroed} unscanned product(s).`);
    }
    const push = data.shopify?.push;
    if (push && typeof push.pushed === 'number') {
        parts.push(`Pushed ${push.pushed} SKU(s) to Shopify.`);
        if ((push.failed ?? 0) > 0 || (push.missing_mirror ?? 0) > 0) {
            parts.push(
                `${(push.failed ?? 0) + (push.missing_mirror ?? 0)} Shopify push issue(s). Check logs.`,
            );
        }
    }

    return parts.join(' ');
}

async function confirmApplySession(): Promise<void> {
    if (!check.value) return;
    if (applying.value) return;
    if (applyQuantityMode.value === 'reconcile' && reconcileLoading.value) return;

    applying.value = true;
    error.value = null;
    applyBanner.value = null;
    const token = newProgressToken();
    const shopifySync = pullShopify.value || pushShopify.value;
    if (shopifySync) {
        startProgress(token);
    }
    try {
        const payload: Record<string, unknown> = {
            apply_quantity: applyQuantity.value,
            apply_name: applyName.value,
            apply_quantity_mode: applyQuantityMode.value,
            pull_shopify: pullShopify.value,
            push_shopify: pushShopify.value,
            progress_token: shopifySync ? token : null,
        };
        if (applyQuantityMode.value === 'reconcile' && applyQuantity.value) {
            payload.zero_product_ids = zeroProductIds.value;
        }
        const res = await api.post<{
            data: {
                applied: number;
                skipped: number;
                zeroed?: number;
                shopify?: {
                    push?: { pushed?: number; failed?: number; missing_mirror?: number } | null;
                };
            };
        }>(`/api/v1/inventory-check/${id.value}/apply`, payload);
        applyBanner.value = formatApplyBanner(res.data.data);
        applyDialogOpen.value = false;
        await load();
    } catch {
        error.value = 'Failed to apply this session.';
    } finally {
        stopProgress();
        applying.value = false;
    }
}

watch(applyQuantityMode, (mode) => {
    if (!applyDialogOpen.value || applying.value) return;
    if (mode === 'reconcile' && applyQuantity.value) {
        void loadReconcilePreview();
        return;
    }
    reconcileError.value = null;
    reconcileScopes.value = [];
    reconcileCandidates.value = [];
    zeroProductIds.value = [];
});

onBeforeUnmount(() => {
    stopProgress();
});

function isSavingLine(itemId: number): boolean {
    return savingLine.value[itemId] === true;
}

const sessionEditable = computed<boolean>(() => {
    const state = (check.value?.workflow_state ?? 'draft').trim().toLowerCase();

    return state !== 'applied';
});

function isBarcodeNotFoundRow(item: InventoryCheckItem): boolean {
    const err = item.match_error ?? '';

    return item.match_status === 'unmatched' && err.includes('No active product found');
}

function openResolveDialog(item: InventoryCheckItem): void {
    resolveIntent.value = isBarcodeNotFoundRow(item) ? 'resolve' : 'reassign';
    resolveItem.value = {
        id: item.id,
        barcode_scanned: item.barcode_scanned,
        sku: item.sku,
        vendor: item.vendor,
        type: item.type,
        product_name: nameValueFor(item),
        quantity_in_store: item.quantity_in_store,
        match_error: item.match_error,
    };
}

async function onResolveCompleted(): Promise<void> {
    resolveItem.value = null;
    await load();
    await loadProductFilterOptions();
}

async function loadProductFilterOptions(): Promise<void> {
    try {
        const res = await api.get<{
            data: { vendors?: string[]; main_types?: string[]; types?: string[] };
        }>('/api/v1/products/filter-options');
        vendorOptions.value = res.data.data.vendors ?? [];
        mainTypeOptions.value = res.data.data.main_types ?? [];
        typeOptions.value = res.data.data.types ?? [];
    } catch {
        vendorOptions.value = [];
        mainTypeOptions.value = [];
        typeOptions.value = [];
    }
}

function qtyValueFor(item: InventoryCheckItem): string {
    if (quantityDrafts.value[item.id] !== undefined) return quantityDrafts.value[item.id]!;

    return item.quantity_in_store === null ? '' : String(item.quantity_in_store);
}

function nameValueFor(item: InventoryCheckItem): string {
    if (nameDrafts.value[item.id] !== undefined) return nameDrafts.value[item.id]!;

    return item.product_name || item.english_name || '';
}

async function saveLine(item: InventoryCheckItem): Promise<void> {
    if (isSavingLine(item.id)) return;

    const qRaw =
        quantityDrafts.value[item.id] ??
        (item.quantity_in_store === null ? '' : String(item.quantity_in_store));
    const nameRaw = nameDrafts.value[item.id] ?? (item.product_name || item.english_name || '');
    const qtyParsed = Number.parseInt(qRaw.trim() === '' ? '0' : qRaw, 10);
    const quantity = Number.isFinite(qtyParsed) && qtyParsed >= 0 ? qtyParsed : 0;
    const productName = nameRaw.trim();

    savingLine.value = { ...savingLine.value, [item.id]: true };
    error.value = null;
    try {
        await api.patch(`/api/v1/inventory-check/${id.value}/items/${item.id}`, {
            quantity,
            product_name: productName,
        });
        await load();
        const { [item.id]: _qd, ...restQ } = quantityDrafts.value;
        quantityDrafts.value = restQ;
        const { [item.id]: _nd, ...restN } = nameDrafts.value;
        nameDrafts.value = restN;
    } catch {
        error.value = 'Failed to save line changes.';
    } finally {
        const { [item.id]: _omit, ...rest } = savingLine.value;
        savingLine.value = rest;
    }
}

function parseFilenameFromContentDisposition(header: string | undefined): string | null {
    if (!header) return null;
    const m = /filename\*?=(?:UTF-8''|\"?)([^\";]+)\"?/i.exec(header);
    if (!m) return null;
    try {
        return decodeURIComponent(m[1]);
    } catch {
        return m[1];
    }
}

async function exportAllProducts(payload: { exportType: ProductsBulkExportType }): Promise<void> {
    const ids = exportProductIds.value;
    if (ids.length === 0) {
        exportError.value = 'No matched products found in this inventory check.';
        return;
    }

    exportBusy.value = true;
    exportError.value = null;
    try {
        if (payload.exportType === 'shopify_content_rename_export') {
            const res = await api.post<{ ok: boolean; queued: number; batch_id: string }>(
                '/api/v1/products/bulk/plamod-assets/rename',
                { ids },
                { validateStatus: () => true },
            );
            if (res.status !== 202 || !String(res.data?.batch_id ?? '').trim()) {
                throw new Error(`Export failed (HTTP ${res.status}).`);
            }
            const batchId = String(res.data.batch_id).trim();
            sessionStorage.setItem(
                `auto_export_shopify_content:${batchId}`,
                JSON.stringify({ ids }),
            );
            await router.push({
                name: 'sync-progress',
                query: { batch_id: batchId, auto_export: 'shopify_content' },
            });
            exportOpen.value = false;
            return;
        }

        if (
            payload.exportType === 'shopify_content' ||
            payload.exportType === 'shopify_content_no_inventory'
        ) {
            const endpoint =
                payload.exportType === 'shopify_content'
                    ? '/api/v1/products/exports/shopify-content/prepare'
                    : '/api/v1/products/exports/shopify-content-no-inventory/prepare';
            const res = await api.post<{ download_url: string }>(
                endpoint,
                { ids },
                { validateStatus: () => true },
            );
            if (res.status !== 200 || !String(res.data?.download_url ?? '').trim()) {
                throw new Error(`Export failed (HTTP ${res.status}).`);
            }
            window.location.assign(String(res.data.download_url));
            exportOpen.value = false;
            return;
        }

        const res = await api.post(
            '/api/v1/products/export/selected',
            {
                export_type: payload.exportType,
                ids,
                include_missing_selling_price:
                    payload.exportType === 'shopify' ||
                    payload.exportType === 'shopify_no_inventory'
                        ? true
                        : undefined,
            },
            { responseType: 'blob', validateStatus: () => true },
        );
        if (res.status !== 200) {
            throw new Error(`Export failed (HTTP ${res.status}).`);
        }

        const header = (res.headers as Record<string, string | undefined>)['content-disposition'];
        const filename =
            parseFilenameFromContentDisposition(header) ??
            `inventory-check-products-${payload.exportType}.csv`;
        const blob = res.data as Blob;
        const url = window.URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = filename;
        document.body.appendChild(a);
        a.click();
        a.remove();
        window.URL.revokeObjectURL(url);
        exportOpen.value = false;
    } catch (e: unknown) {
        exportError.value =
            e instanceof Error && e.message.trim() !== ''
                ? e.message
                : 'Failed to export inventory check products.';
    } finally {
        exportBusy.value = false;
    }
}

function sessionNoteValue(): string {
    if (sessionNoteDraft.value !== null) return sessionNoteDraft.value;

    return check.value?.notes ?? '';
}

function isSessionNoteDirty(): boolean {
    return sessionNoteValue().trim() !== (check.value?.notes ?? '').trim();
}

async function saveSessionNote(): Promise<void> {
    if (!check.value || savingSessionNote.value) return;
    if (!isSessionNoteDirty()) return;

    savingSessionNote.value = true;
    error.value = null;
    const trimmed = sessionNoteValue().trim();
    try {
        const res = await api.patch<{ data: InventoryCheck }>(
            `/api/v1/inventory-check/${id.value}`,
            { notes: trimmed === '' ? '' : trimmed },
        );
        check.value = { ...check.value, notes: res.data.data.notes };
        sessionNoteDraft.value = null;
    } catch {
        error.value = 'Failed to save session note.';
    } finally {
        savingSessionNote.value = false;
    }
}

watch(id, () => {
    void load();
});

onMounted(() => {
    void loadProductFilterOptions();
    void load();
});
</script>

<template>
    <main class="mx-auto w-full max-w-screen-2xl px-4 py-6">
        <div class="mb-4 flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="text-xl font-semibold text-slate-900">Inventory Check Detail</h1>
                <p class="mt-1 text-sm text-slate-600">
                    <a class="underline underline-offset-2" href="/inventory-check"
                        >Back to history</a
                    >
                </p>
                <div class="mt-3 flex max-w-6xl flex-col gap-2 sm:flex-row sm:items-end">
                    <div class="flex-1">
                        <label class="text-xs font-medium text-slate-700">Session note</label>
                        <input
                            :value="sessionNoteValue()"
                            type="text"
                            maxlength="2000"
                            placeholder="e.g. Back wall, markers aisle"
                            class="mt-1 block w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm"
                            @input="sessionNoteDraft = ($event.target as HTMLInputElement).value"
                        />
                    </div>
                    <button
                        v-if="isSessionNoteDirty()"
                        type="button"
                        class="rounded-md border border-slate-200 bg-white px-3 py-2 text-sm text-slate-700 hover:bg-slate-50 disabled:opacity-60"
                        :disabled="savingSessionNote"
                        @click="saveSessionNote"
                    >
                        {{ savingSessionNote ? 'Saving…' : 'Save note' }}
                    </button>
                </div>
            </div>
            <div class="flex items-center gap-2">
                <label class="inline-flex items-center gap-2 text-xs text-slate-700">
                    <input
                        v-model="applyQuantity"
                        type="checkbox"
                        class="h-4 w-4 rounded border-slate-300"
                    />
                    Apply quantity
                </label>
                <label class="inline-flex items-center gap-2 text-xs text-slate-700">
                    <input
                        v-model="applyName"
                        type="checkbox"
                        class="h-4 w-4 rounded border-slate-300"
                    />
                    Apply name
                </label>
                <label class="inline-flex items-center gap-2 text-xs text-slate-700">
                    Qty apply mode
                    <select
                        v-model="applyQuantityMode"
                        class="rounded border border-slate-200 bg-white px-2 py-1 text-xs"
                        :disabled="!applyQuantity"
                    >
                        <option value="overwrite">Overwrite</option>
                        <option value="increment">Increment</option>
                        <option value="reconcile">Reconcile</option>
                    </select>
                </label>
                <button
                    type="button"
                    class="inline-flex items-center justify-center rounded-md bg-slate-900 px-4 py-2 text-sm text-white hover:bg-slate-800 disabled:cursor-not-allowed disabled:opacity-60"
                    :disabled="loading || applying || (!applyQuantity && !applyName)"
                    data-testid="inventory-check-apply-open"
                    @click="openApplyDialog"
                >
                    {{ applying ? 'Applying…' : 'Apply quantities' }}
                </button>
                <button
                    type="button"
                    class="inline-flex items-center justify-center rounded-md border border-slate-200 bg-white px-4 py-2 text-sm text-slate-700 hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-60"
                    :disabled="loading"
                    @click="exportOpen = true"
                >
                    Export products
                </button>
                <button
                    type="button"
                    class="inline-flex items-center justify-center rounded-md border border-slate-200 bg-white px-4 py-2 text-sm text-slate-700 hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-60"
                    :disabled="loading"
                    @click="downloadCsv"
                >
                    Download uploaded CSV
                </button>
            </div>
        </div>

        <div
            v-if="progressVisible && progressMessage"
            class="rounded-lg border border-amber-200 bg-amber-50/70 p-3 text-sm text-amber-900"
            data-testid="inventory-check-apply-progress"
        >
            {{ progressMessage }}
        </div>

        <p v-if="applyBanner" class="text-sm text-emerald-800">{{ applyBanner }}</p>

        <p v-if="error" class="text-sm text-red-700">{{ error }}</p>

        <InventoryCheckApplyDialog
            :open="applyDialogOpen"
            :busy="applying"
            :pull-shopify="pullShopify"
            :push-shopify="pushShopify"
            :reconcile-mode="applyQuantityMode === 'reconcile' && applyQuantity"
            :reconcile-loading="reconcileLoading"
            :reconcile-error="reconcileError"
            :reconcile-scopes="reconcileScopes"
            :reconcile-candidates="reconcileCandidates"
            :zero-product-ids="zeroProductIds"
            :confirm-label="
                applyQuantityMode === 'reconcile' && applyQuantity
                    ? 'Apply & zero selected'
                    : 'Apply quantities'
            "
            @update:pull-shopify="pullShopify = $event"
            @update:push-shopify="pushShopify = $event"
            @update:zero-product-ids="zeroProductIds = $event"
            @confirm="confirmApplySession"
            @cancel="closeApplyDialog"
        />
        <p v-if="exportError" class="text-sm text-red-700">{{ exportError }}</p>
        <p v-else-if="loading" class="text-sm text-slate-600">Loading…</p>

        <div v-else-if="check" class="space-y-6">
            <section class="rounded-lg border border-slate-200 bg-white p-4">
                <div class="text-sm text-slate-800">
                    <div><span class="font-medium">ID:</span> {{ check.id }}</div>
                    <div>
                        <span class="font-medium">Created:</span>
                        {{ formatTorontoDateTime(check.created_at) }}
                    </div>
                    <div>
                        <span class="font-medium">State:</span>
                        {{ check.workflow_state ?? 'draft' }}
                    </div>
                    <div>
                        <span class="font-medium">Created by:</span>
                        {{ check.created_by_role ?? '—' }}
                    </div>
                    <div>
                        <span class="font-medium">Applied at:</span>
                        {{ formatTorontoDateTime(check.applied_at) || '—' }}
                    </div>
                </div>
                <div
                    class="mt-3 grid grid-cols-2 gap-x-6 gap-y-2 text-sm text-slate-800 sm:grid-cols-3 lg:grid-cols-6"
                >
                    <div><span class="font-medium">Rows:</span> {{ check.counts.items }}</div>
                    <div>
                        <span class="font-medium">Units:</span> {{ check.counts.units ?? 0 }}
                    </div>
                    <div><span class="font-medium">Matched:</span> {{ check.counts.matched }}</div>
                    <div><span class="font-medium">Applied:</span> {{ check.counts.applied }}</div>
                    <div>
                        <span class="font-medium">Unmatched:</span> {{ check.counts.unmatched }}
                    </div>
                    <div>
                        <span class="font-medium">Ambiguous:</span> {{ check.counts.ambiguous }}
                    </div>
                </div>
            </section>

            <section class="rounded-lg border border-slate-200 bg-white p-4">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                    <div class="flex-1">
                        <label class="text-xs font-medium text-slate-700">Search</label>
                        <input
                            v-model="search"
                            type="text"
                            class="mt-1 block w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm"
                            placeholder="Handle, SKU, vendor, notes…"
                        />
                    </div>
                    <div>
                        <label class="text-xs font-medium text-slate-700">Filter</label>
                        <select
                            v-model="filter"
                            class="mt-1 block w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm"
                        >
                            <option value="all">All</option>
                            <option value="applied">Applied</option>
                            <option value="unapplied">Not applied</option>
                            <option value="unmatched">Unmatched</option>
                            <option value="ambiguous">Ambiguous</option>
                        </select>
                    </div>
                </div>
                <p class="mt-2 text-xs text-slate-500">
                    Product name and quantity save automatically when you leave the field.
                </p>

                <div
                    class="mt-4 max-h-[70vh] overflow-auto"
                    data-testid="inventory-check-detail-table-scroll"
                >
                    <table
                        class="min-w-full text-left text-xs"
                        data-testid="inventory-check-detail-table"
                    >
                        <thead
                            class="sticky top-0 z-20 bg-white text-slate-600 shadow-sm"
                            data-testid="inventory-check-detail-table-header"
                        >
                            <tr>
                                <th
                                    v-for="column in sortColumns"
                                    :key="column.key"
                                    class="px-2 py-1"
                                    :class="column.align === 'right' ? 'text-right' : ''"
                                >
                                    <button
                                        type="button"
                                        class="inline-flex items-center gap-1 hover:underline"
                                        :class="
                                            column.align === 'right' ? 'w-full justify-end' : ''
                                        "
                                        :data-testid="`inventory-check-sort-${column.key}`"
                                        :aria-sort="ariaSort(column.key)"
                                        @click="toggleSort(column.key)"
                                    >
                                        {{ column.label }}
                                        <span v-if="sortBy === column.key" aria-hidden="true">{{
                                            sortIndicator(column.key)
                                        }}</span>
                                    </button>
                                </th>
                                <th class="px-2 py-1 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="text-slate-800">
                            <tr
                                v-for="it in sortedItems"
                                :key="it.id"
                                :class="[
                                    'border-t border-slate-200',
                                    isBarcodeNotFoundRow(it)
                                        ? 'border-l-4 border-l-red-600 bg-red-100 hover:bg-red-200/90'
                                        : 'hover:bg-slate-50',
                                ]"
                            >
                                <td class="px-2 py-1">{{ it.handle ?? '' }}</td>
                                <td class="px-2 py-1">{{ it.vendor ?? '' }}</td>
                                <td class="px-2 py-1">{{ it.sku }}</td>
                                <td class="px-2 py-1">{{ it.type ?? '' }}</td>
                                <td class="px-2 py-1">
                                    <input
                                        class="w-64 rounded border border-slate-200 px-2 py-1 text-xs"
                                        type="text"
                                        :disabled="isSavingLine(it.id)"
                                        :value="nameValueFor(it)"
                                        @input="
                                            nameDrafts = {
                                                ...nameDrafts,
                                                [it.id]: ($event.target as HTMLInputElement).value,
                                            }
                                        "
                                        @change="saveLine(it)"
                                    />
                                </td>
                                <td class="px-2 py-1 text-right">
                                    {{ formatMoney2OrEmpty(it.selling_price) }}
                                </td>
                                <td class="px-2 py-1 text-right">
                                    <input
                                        class="w-20 rounded border border-slate-200 px-2 py-1 text-right text-xs"
                                        type="number"
                                        min="0"
                                        :disabled="isSavingLine(it.id)"
                                        :value="qtyValueFor(it)"
                                        @input="
                                            quantityDrafts = {
                                                ...quantityDrafts,
                                                [it.id]: ($event.target as HTMLInputElement).value,
                                            }
                                        "
                                        @change="saveLine(it)"
                                    />
                                </td>
                                <td class="px-2 py-1 text-right">
                                    {{ it.available_amount ?? '' }}
                                </td>
                                <td class="px-2 py-1 text-right">{{ it.difference ?? '' }}</td>
                                <td class="px-2 py-1">{{ it.notes ?? '' }}</td>
                                <td class="px-2 py-1 text-slate-600">{{ it.match_error ?? '' }}</td>
                                <td class="px-2 py-1 text-right">
                                    <button
                                        v-if="sessionEditable"
                                        type="button"
                                        class="rounded-md border px-3 py-1.5 text-xs font-medium"
                                        :class="
                                            isBarcodeNotFoundRow(it)
                                                ? 'border-red-200 bg-white text-red-700 hover:bg-red-50'
                                                : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50'
                                        "
                                        @click="openResolveDialog(it)"
                                    >
                                        {{ isBarcodeNotFoundRow(it) ? 'Resolve' : 'Reassign' }}
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>

                    <p v-if="filteredItems.length === 0" class="mt-3 text-sm text-slate-600">
                        No rows match your filters.
                    </p>
                </div>
            </section>
        </div>

        <BulkExportDialog
            :open="exportOpen"
            :busy="exportBusy"
            :selected-count="exportProductIds.length"
            @cancel="exportOpen = false"
            @confirm="exportAllProducts"
        />
        <InventoryCheckResolveProductDialog
            :open="resolveItem !== null"
            :session-id="id"
            :item="resolveItem"
            :intent="resolveIntent"
            :vendor-options="vendorOptions"
            :main-type-options="mainTypeOptions"
            :type-options="typeOptions"
            @close="resolveItem = null"
            @resolved="onResolveCompleted"
        />
    </main>
</template>
