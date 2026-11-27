<script setup lang="ts">
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { api, extractApiError } from '../lib/api';
import { clearPageState, loadPageState, savePageState } from '../lib/pageState';
import {
    cloneProductsListView,
    defaultProductsListView,
    parseProductsListViewSnapshot,
    productsListViewsEqual,
    productsQueryWithoutListFilters,
    type ProductsListViewSnapshot,
} from '../lib/productsListView';
import {
    findMatchingProductsSavedView,
    sortProductsSavedViews,
    type ProductsSavedView,
} from '../lib/productsSavedViews';
import {
    deleteProductSavedViewRemote,
    importLocalProductSavedViews,
    listProductSavedViews,
    updateProductSavedViewRemote,
    upsertProductSavedViewRemote,
} from '../lib/productsSavedViewsApi';
import {
    isProductsFiltersFromUrl,
    parseProductsUrlFilterState,
    parseRouteQuerySearchTerms,
    type ProductsUrlFilterState,
} from '../lib/productsUrlFilters';
import {
    defaultProductsTableVisibleColumns,
    parseProductsTableVisibleColumns,
    productsTableColumnsEqual,
    type ProductsTableColumnKey,
} from '../lib/productsTableColumns';
import { splitBulkSearchTerms } from '../lib/productsBulkSearch';
import AddProductForm, {
    type CreateProductPayload,
} from '../components/products/AddProductForm.vue';
import ImportProductsCard from '../components/products/ImportProductsCard.vue';
import ImportInventoryCard from '../components/products/ImportInventoryCard.vue';
import ImportInventoryQuantityOverrideCard from '../components/products/ImportInventoryQuantityOverrideCard.vue';
import ImportHandlesCard from '../components/products/ImportHandlesCard.vue';
import ReplenishmentExportCard from '../components/products/ReplenishmentExportCard.vue';
import ShopifyContentExportCard from '../components/products/ShopifyContentExportCard.vue';
import ProductsTable, {
    type ProductRow,
    type ProductSortKey,
    type BulkUpdateProductChanges,
    type UpdateProductPayload,
} from '../components/products/ProductsTable.vue';
import type { ProductsBulkExportType } from '../components/products/BulkExportDialog.vue';
import type { ProductsRecrawlSource } from '../components/products/BulkRecrawlDialog.vue';
import type { ShopifyProductPushOptions } from '../components/products/BulkPushShopifyDialog.vue';
import type {
    BulkStorePreorderResult,
    BulkStorePreorderSettings,
} from '../components/products/BulkStorePreorderDialog.vue';
import PlamodDrawer from '../components/products/PlamodDrawer.vue';
import ProductDemandDetailDialog from '../components/products/ProductDemandDetailDialog.vue';
import ProductPoLinesDrawer from '../components/products/ProductPoLinesDrawer.vue';
import ProductsSavedViewsBar from '../components/products/ProductsSavedViewsBar.vue';
import MultiSelectFilter, { type MultiSelectOption } from '../components/ui/MultiSelectFilter.vue';
import {
    purchaseOrderFilterMultiSelectOption,
    type PurchaseOrderFilterSource,
} from '../lib/purchaseOrderFilterOption';
import {
    catalogValues,
    hasEmptyField,
    keepValidSelections,
    toMultiSelectOptions,
    withEmptyOption,
    type LabeledFilterOption,
    type ProductFilterOptionsPayload,
} from '../lib/productFilterOptions';
import ConfirmDialog from '../components/ui/ConfirmDialog.vue';
import PaginationControls from '../components/ui/PaginationControls.vue';

type Paginated<T> = {
    data: T[];
    meta: {
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
    };
};

type PurchaseOrderOption = PurchaseOrderFilterSource;

const loading = ref(false);
const error = ref<string | null>(null);
const products = ref<ProductRow[]>([]);
const meta = ref<Paginated<ProductRow>['meta'] | null>(null);

const route = useRoute();
const router = useRouter();

const creating = ref(false);
const createError = ref<string | null>(null);
const createMessage = ref<string | null>(null);

type ProductsToolTab = 'list' | 'add' | 'import' | 'export';
const activeTab = ref<ProductsToolTab>('list');
const exportFormat = ref<'shopify' | 'shopify_no_inventory'>('shopify');
const missingSellingPriceLoading = ref(false);
const missingSellingPriceError = ref<string | null>(null);
const missingSellingPriceItems = ref<
    Array<{ id: string; sku: string; barcode: string | null; description: string }>
>([]);

function tabFromHash(hash: string): ProductsToolTab | null {
    const key = hash.startsWith('#') ? hash.slice(1) : hash;
    const normalized = key.trim().toLowerCase();
    if (normalized === 'products' || normalized === 'list') return 'list';
    if (normalized === 'add') return 'add';
    if (normalized === 'import') return 'import';
    if (normalized === 'export') return 'export';
    return null;
}

function setActiveTab(next: ProductsToolTab): void {
    activeTab.value = next;
    const nextHash = next === 'list' ? '#products' : `#${next}`;
    if (route.hash !== nextHash) {
        void router.replace({ hash: nextHash });
    }
}

function appendQueryParams(params: URLSearchParams, listParams: Record<string, unknown>): void {
    for (const [key, value] of Object.entries(listParams)) {
        if (value === undefined || value === null) continue;
        if (Array.isArray(value)) {
            for (const item of value) {
                params.append(`${key}[]`, String(item));
            }
            continue;
        }
        params.set(key, String(value));
    }
}

function downloadFilteredExport(): void {
    const params = new URLSearchParams();
    appendQueryParams(params, productsListParams(1, 1));
    window.location.assign(`/api/v1/products/export/filtered?${params.toString()}`);
}

function downloadExport(): void {
    const params = new URLSearchParams();
    params.set('format', exportFormat.value);
    params.set('sort_by', sortBy.value);
    params.set('sort_dir', sortDir.value);

    window.location.assign(`/api/v1/products/export?${params.toString()}`);
}

function downloadMissingBarcodeCsv(): void {
    const params = new URLSearchParams();
    params.set('format', exportFormat.value);
    params.set('sort_by', sortBy.value);
    params.set('sort_dir', sortDir.value);
    window.location.assign(`/api/v1/products/export/missing-barcode?${params.toString()}`);
}

function downloadBarcodedProductsCsv(): void {
    window.location.assign('/api/v1/products/export/barcoded');
}

function parseFilenameFromContentDisposition(header: string | undefined): string | null {
    if (!header) return null;
    // content-disposition: attachment; filename="foo.csv"
    const m = /filename\*?=(?:UTF-8''|\"?)([^\";]+)\"?/i.exec(header);
    if (!m) return null;
    try {
        return decodeURIComponent(m[1]);
    } catch {
        return m[1];
    }
}

async function bulkExportSelected(
    ids: string[],
    exportType: ProductsBulkExportType,
): Promise<void> {
    if (exportType === 'shopify_content_rename_export') {
        const out = await bulkRenamePlamodAssets(ids);
        if (!out.batchId) {
            throw new Error('Failed to queue rename (missing batch id).');
        }

        // Store the selected ids temporarily so Sync Progress can auto-export once the rename batch finishes.
        // (Avoids putting hundreds of UUIDs in the URL.)
        try {
            sessionStorage.setItem(
                `auto_export_shopify_content:${out.batchId}`,
                JSON.stringify({ ids }),
            );
        } catch {
            // If storage fails (private mode), fall back to requiring a manual export.
        }

        await router.push({
            name: 'sync-progress',
            query: { batch_id: out.batchId, auto_export: 'shopify_content' },
        });
        return;
    }

    if (exportType === 'shopify_content') {
        const res = await api.post<{
            download_url: string;
        }>(
            '/api/v1/products/exports/shopify-content/prepare',
            { ids },
            { validateStatus: () => true },
        );

        if (res.status !== 200) {
            const anyData = res.data as any;
            const msgRaw: unknown = anyData?.message ?? anyData?.error ?? anyData?.errors;
            let details = '';
            if (typeof msgRaw === 'string') details = msgRaw.trim();
            else if (msgRaw !== null && msgRaw !== undefined) {
                try {
                    details = JSON.stringify(msgRaw);
                } catch {
                    details = String(msgRaw);
                }
            }
            throw new Error(`Export failed (HTTP ${res.status}).${details ? ` ${details}` : ''}`);
        }

        const downloadUrl = res.data.download_url;
        if (!downloadUrl) {
            throw new Error('export_failed');
        }

        window.location.assign(downloadUrl);
        return;
    }

    if (exportType === 'shopify_content_no_inventory') {
        const res = await api.post<{
            download_url: string;
        }>(
            '/api/v1/products/exports/shopify-content-no-inventory/prepare',
            { ids },
            { validateStatus: () => true },
        );

        if (res.status !== 200) {
            const anyData = res.data as any;
            const msgRaw: unknown = anyData?.message ?? anyData?.error ?? anyData?.errors;
            let details = '';
            if (typeof msgRaw === 'string') details = msgRaw.trim();
            else if (msgRaw !== null && msgRaw !== undefined) {
                try {
                    details = JSON.stringify(msgRaw);
                } catch {
                    details = String(msgRaw);
                }
            }
            throw new Error(`Export failed (HTTP ${res.status}).${details ? ` ${details}` : ''}`);
        }

        const downloadUrl = res.data.download_url;
        if (!downloadUrl) {
            throw new Error('export_failed');
        }

        window.location.assign(downloadUrl);
        return;
    }

    const res = await api.post(
        '/api/v1/products/export/selected',
        {
            export_type: exportType,
            ids,
            include_missing_selling_price:
                exportType === 'shopify' || exportType === 'shopify_no_inventory'
                    ? true
                    : undefined,
            sort_by: sortBy.value,
            sort_dir: sortDir.value,
        },
        {
            responseType: 'blob',
            validateStatus: () => true,
        },
    );

    if (res.status !== 200) {
        let details = '';
        try {
            const blob = res.data as Blob;
            const text = typeof blob?.text === 'function' ? await blob.text() : '';
            details = text.trim();
        } catch {
            // ignore
        }
        throw new Error(`Export failed (HTTP ${res.status}).${details ? ` ${details}` : ''}`);
    }

    const header = (res.headers as Record<string, string | undefined>)['content-disposition'];
    const filename =
        parseFilenameFromContentDisposition(header) ?? `products-selected-${exportType}.csv`;

    const blob = res.data as Blob;
    const url = window.URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    a.remove();
    window.URL.revokeObjectURL(url);
}

async function bulkRecrawlSelected(ids: string[], sources: ProductsRecrawlSource[]): Promise<void> {
    const res = await api.post<{ ok: boolean; batch_id: string; queued: number }>(
        '/api/v1/products/recrawl/selected',
        { ids, sources },
        { validateStatus: () => true },
    );
    if (res.status !== 202 || !res.data?.batch_id) {
        const status = res.status;
        const anyData = res.data as any;
        const rawMessage: unknown = anyData?.message ?? anyData?.error ?? anyData?.errors;

        let details = '';
        if (typeof rawMessage === 'string') {
            details = rawMessage.trim();
        } else if (rawMessage !== null && rawMessage !== undefined) {
            try {
                details = JSON.stringify(rawMessage);
            } catch {
                details = String(rawMessage);
            }
        }

        throw new Error(`Failed to queue recrawl (HTTP ${status}).${details ? ` ${details}` : ''}`);
    }
    await router.push({ name: 'sync-progress', query: { batch_id: res.data.batch_id } });
}

async function bulkPushShopifySelected(
    ids: string[],
    pushOptions: ShopifyProductPushOptions,
): Promise<void> {
    const res = await api.post<{ ok: boolean; batch_id: string; queued: number }>(
        '/api/v1/products/shopify-push/selected',
        { ids, push_options: pushOptions },
        { validateStatus: () => true },
    );
    if (res.status !== 202 || !res.data?.batch_id) {
        const status = res.status;
        const anyData = res.data as any;
        const rawMessage: unknown = anyData?.message ?? anyData?.error ?? anyData?.errors;

        let details = '';
        if (typeof rawMessage === 'string') {
            details = rawMessage.trim();
        } else if (rawMessage !== null && rawMessage !== undefined) {
            try {
                details = JSON.stringify(rawMessage);
            } catch {
                details = String(rawMessage);
            }
        }

        throw new Error(
            `Failed to queue Shopify push (HTTP ${status}).${details ? ` ${details}` : ''}`,
        );
    }
    await router.push({ name: 'sync-progress', query: { batch_id: res.data.batch_id } });
}

async function createDraftPurchaseOrderFromSelectedProducts(ids: string[]): Promise<{
    purchase_order_uuid: string;
    vendor: string;
    added: number;
    skipped_existing: number;
    skipped_vendor_mismatch: number;
}> {
    const res = await api.post<{
        purchase_order_uuid: string;
        vendor: string;
        added: number;
        skipped_existing: number;
        skipped_vendor_mismatch: number;
    }>(
        '/api/v1/purchase-orders/drafts/create-from-products',
        { ids },
        { validateStatus: () => true },
    );

    if (res.status !== 200) {
        const msg = (res.data as any)?.message as string | undefined;
        throw new Error(msg ?? `Failed to create draft PO (HTTP ${res.status}).`);
    }

    return res.data;
}

async function loadMissingSellingPrice(): Promise<void> {
    missingSellingPriceLoading.value = true;
    missingSellingPriceError.value = null;
    try {
        const res = await api.get<{
            data: Array<{ id: string; sku: string; barcode: string | null; description: string }>;
        }>('/api/v1/products/export/missing-selling-price', {
            params: {
                format: exportFormat.value,
                sort_by: sortBy.value,
                sort_dir: sortDir.value,
            },
        });
        missingSellingPriceItems.value = res.data.data;
    } catch {
        missingSellingPriceError.value = 'Failed to load products missing selling price.';
    } finally {
        missingSellingPriceLoading.value = false;
    }
}

const search = ref('');
const perPage = ref(200);
const page = ref(1);
const sortBy = ref<ProductSortKey>('received_date');
const sortDir = ref<'asc' | 'desc'>('desc');
const selectedMainTypes = ref<string[]>([]);
const selectedTypes = ref<string[]>([]);
const selectedDepartments = ref<string[]>([]);
const selectedManufacturers = ref<string[]>([]);
const selectedFranchises = ref<string[]>([]);
const selectedProductLines = ref<string[]>([]);
const selectedWorkshopShelves = ref<string[]>([]);
const selectedSublines = ref<string[]>([]);
const selectedGrades = ref<string[]>([]);
const selectedScales = ref<string[]>([]);
const selectedSeries = ref<string[]>([]);
const selectedVendors = ref<string[]>([]);
const selectedMissing = ref<string[]>([]);
const purchaseOrderUuids = ref<string[]>([]);
type PoProductNovelty = 'all' | 'new' | 'existing';
const poProductNovelty = ref<PoProductNovelty>('all');
type ReadyFilter = 'all' | 'ready' | 'not_ready';
const readyFilter = ref<ReadyFilter>('all');
type PublishedFilter = 'all' | 'published' | 'not_published';
const publishedFilter = ref<PublishedFilter>('all');
type ArchivedFilter = 'active' | 'all' | 'archived';
const archivedFilter = ref<ArchivedFilter>('active');
type StorePreorderFilter = 'exclude' | 'received_once' | 'open' | 'all';
const storePreorderFilter = ref<StorePreorderFilter>('exclude');
const availableMinFilter = ref('');
const availableMaxFilter = ref('');
const notArrivedFilter = ref('');
const notArrivedMinFilter = ref('');
const missingLandedCostFilter = ref(false);
const hasLandedCostFilter = ref(false);
const notArrivedIncludeDraftOrders = ref(true);
const reorderFilter = ref('');
const reorderGtOne = ref(false);
const sellingPriceMinFilter = ref('');
const sellingPriceMaxFilter = ref('');
const defaultStorePreorderDepositPercent = ref('20');

type SearchMode = 'single' | 'bulk';
const searchMode = ref<SearchMode>('single');
const bulkSearchText = ref('');
const bulkSearchTerms = computed<string[]>(() => splitBulkSearchTerms(bulkSearchText.value, 60));
const isBulkActive = computed<boolean>(
    () => searchMode.value === 'bulk' && bulkSearchTerms.value.length > 0,
);

const purchaseOrders = ref<PurchaseOrderOption[]>([]);

const purchaseOrderOptions = computed<MultiSelectOption[]>(() => {
    return purchaseOrders.value.map((po) => purchaseOrderFilterMultiSelectOption(po));
});

const productFlagOptions = ref<MultiSelectOption[]>([
    { value: 'urgent', label: 'Urgent' },
    { value: 'critical', label: 'Critical' },
    { value: 'discontinued', label: 'Discontinued' },
    { value: 'hazardous_shipment', label: 'Hazardous shipment' },
]);

const selectedProductFlags = ref<string[]>([]);

const urgentFilter = computed(() => selectedProductFlags.value.includes('urgent'));

function onUrgentFilterChange(next: boolean): void {
    const withoutUrgent = selectedProductFlags.value.filter((flag) => flag !== 'urgent');
    selectedProductFlags.value = next ? [...withoutUrgent, 'urgent'] : withoutUrgent;
}

const shipmentMethodOptions = ref<MultiSelectOption[]>([
    { value: 'air', label: 'Air' },
    { value: 'sea', label: 'Sea' },
]);

const selectedShipmentMethods = ref<string[]>([]);

const missingOptions = ref<MultiSelectOption[]>([
    { value: 'ok', label: 'OK (complete)' },
    { value: 'not_ready', label: 'Not ready' },
    { value: 'available_zero', label: 'Available = 0' },
    { value: 'maintain_empty', label: 'Maintain qty is empty' },
    { value: 'pdp_images', label: 'PDP images' },
    { value: 'pdp_description', label: 'PDP description' },
    { value: 'selling_price', label: 'Selling price' },
    { value: 'barcode', label: 'Barcode' },
    { value: 'handle', label: 'Handle' },
]);

const readyOptions = ref<LabeledFilterOption[]>([
    { value: 'all', label: 'All' },
    { value: 'ready', label: 'Ready only' },
    { value: 'not_ready', label: 'Not ready only' },
]);
const archivedOptions = ref<LabeledFilterOption[]>([
    { value: 'active', label: 'Active only' },
    { value: 'all', label: 'All (active + archived)' },
    { value: 'archived', label: 'Archived only' },
]);
const storePreorderOptions = ref<LabeledFilterOption[]>([
    { value: 'exclude', label: 'Hide store preorders (until received)' },
    { value: 'received_once', label: 'Received on PO at least once' },
    { value: 'open', label: 'Open store preorders only' },
    { value: 'all', label: 'All products' },
]);
const publishedOptions = ref<LabeledFilterOption[]>([
    { value: 'all', label: 'All' },
    { value: 'published', label: 'Published only' },
    { value: 'not_published', label: 'Not published only' },
]);
const poNoveltyOptions = ref<LabeledFilterOption[]>([
    { value: 'all', label: 'New + existing' },
    { value: 'new', label: 'New in selected PO' },
    { value: 'existing', label: 'Existing in selected PO' },
]);

const syncMissingOpen = ref(false);
const syncMissingBusy = ref(false);
const syncMissingCount = ref<number | null>(null);
const syncMissingError = ref<string | null>(null);
const syncMissingMessage = ref<string | null>(null);

const mainTypeOptions = ref<MultiSelectOption[]>([]);
const typeOptions = ref<MultiSelectOption[]>([]);
const departmentOptions = ref<MultiSelectOption[]>([]);
const manufacturerOptions = ref<MultiSelectOption[]>([]);
const franchiseOptions = ref<MultiSelectOption[]>([]);
const productLineOptions = ref<MultiSelectOption[]>([]);
const sublineOptions = ref<MultiSelectOption[]>([]);
const vendorOptions = ref<MultiSelectOption[]>([]);
const gradeOptions = ref<MultiSelectOption[]>([]);
const scaleOptions = ref<MultiSelectOption[]>([]);
const seriesOptions = ref<MultiSelectOption[]>([]);

const plamodDrawerOpen = ref(false);
const plamodDrawerProductId = ref<string | null>(null);
const plamodDrawerProductSku = ref<string | null>(null);
const plamodDrawerProductName = ref<string | null>(null);
const plamodDrawerProductPrice = ref<string | null>(null);

const poLinesOpen = ref(false);
const demandDialogOpen = ref(false);
const demandProductId = ref<string | null>(null);
const poLinesProductId = ref<string | null>(null);
const poLinesProductSku = ref<string | null>(null);
const poLinesProductName = ref<string | null>(null);

function openPlamodDrawer(productId: string): void {
    plamodDrawerProductId.value = productId;
    const p = products.value.find((x) => x.id === productId) ?? null;
    plamodDrawerProductSku.value = p?.sku ?? null;
    plamodDrawerProductName.value = p?.description ?? null;
    plamodDrawerProductPrice.value = p?.selling_price ?? null;
    plamodDrawerOpen.value = true;
}

function closePlamodDrawer(): void {
    plamodDrawerOpen.value = false;
    plamodDrawerProductId.value = null;
    plamodDrawerProductSku.value = null;
    plamodDrawerProductName.value = null;
    plamodDrawerProductPrice.value = null;
}

function openPoLinesDrawer(productId: string): void {
    poLinesProductId.value = productId;
    const p = products.value.find((x) => x.id === productId) ?? null;
    poLinesProductSku.value = p?.sku ?? null;
    poLinesProductName.value = p?.description ?? null;
    poLinesOpen.value = true;
}

function closePoLinesDrawer(): void {
    poLinesOpen.value = false;
}

function openDemandDialog(productId: string): void {
    demandProductId.value = productId;
    demandDialogOpen.value = true;
}

function closeDemandDialog(): void {
    demandDialogOpen.value = false;
    demandProductId.value = null;
}

const total = computed<number>(() => meta.value?.total ?? 0);
const currentPage = computed<number>(() => meta.value?.current_page ?? page.value);
const lastPage = computed<number>(() => meta.value?.last_page ?? 1);

function parseNonNegativeIntegerFilter(raw: string): number | undefined {
    const trimmed = raw.trim();
    if (trimmed === '') return undefined;
    if (!/^\d+$/.test(trimmed)) return undefined;
    const n = Number.parseInt(trimmed, 10);
    return Number.isFinite(n) ? n : undefined;
}

function parseNonNegativeDecimalFilter(raw: string): number | undefined {
    const trimmed = raw.trim();
    if (trimmed === '') return undefined;
    if (!/^\d+(\.\d{1,2})?$/.test(trimmed)) return undefined;
    const n = Number.parseFloat(trimmed);
    return Number.isFinite(n) && n >= 0 ? n : undefined;
}

const selectionScopeKey = computed<string>(() => {
    const mainTypes = [...selectedMainTypes.value]
        .map((t) => t.trim())
        .filter(Boolean)
        .sort();
    const types = [...selectedTypes.value]
        .map((t) => t.trim())
        .filter(Boolean)
        .sort();
    const vendors = [...selectedVendors.value]
        .map((v) => v.trim())
        .filter(Boolean)
        .sort();
    const missing = [...selectedMissing.value]
        .map((m) => m.trim())
        .filter(Boolean)
        .sort();
    const productFlags = [...selectedProductFlags.value]
        .map((f) => f.trim())
        .filter(Boolean)
        .sort();
    const shipmentMethods = [...selectedShipmentMethods.value]
        .map((m) => m.trim())
        .filter(Boolean)
        .sort();
    const pos = purchaseOrderUuids.value
        .map((v) => v.trim())
        .filter(Boolean)
        .sort();
    return JSON.stringify({
        search: search.value.trim() || null,
        search_mode: searchMode.value,
        bulk_terms: isBulkActive.value ? bulkSearchTerms.value : [],
        sort_by: sortBy.value,
        sort_dir: sortDir.value,
        main_types: mainTypes,
        types,
        departments: [...selectedDepartments.value]
            .map((v) => v.trim())
            .filter(Boolean)
            .sort(),
        manufacturers: [...selectedManufacturers.value]
            .map((v) => v.trim())
            .filter(Boolean)
            .sort(),
        franchises: [...selectedFranchises.value]
            .map((v) => v.trim())
            .filter(Boolean)
            .sort(),
        product_lines: [...selectedProductLines.value]
            .map((v) => v.trim())
            .filter(Boolean)
            .sort(),
        sublines: [...selectedSublines.value]
            .map((v) => v.trim())
            .filter(Boolean)
            .sort(),
        grades: [...selectedGrades.value]
            .map((v) => v.trim())
            .filter(Boolean)
            .sort(),
        scales: [...selectedScales.value]
            .map((v) => v.trim())
            .filter(Boolean)
            .sort(),
        series_values: [...selectedSeries.value]
            .map((v) => v.trim())
            .filter(Boolean)
            .sort(),
        vendors,
        missing,
        product_flags: productFlags,
        shipment_methods: shipmentMethods,
        purchase_order_uuids: pos,
        po_product_novelty: poProductNovelty.value,
        ready: readyFilter.value,
        published: publishedFilter.value,
        available_min: parseNonNegativeIntegerFilter(availableMinFilter.value) ?? null,
        available_max: parseNonNegativeIntegerFilter(availableMaxFilter.value) ?? null,
        not_arrived: parseNonNegativeIntegerFilter(notArrivedFilter.value) ?? null,
        not_arrived_min: parseNonNegativeIntegerFilter(notArrivedMinFilter.value) ?? null,
        not_arrived_include_draft_orders: notArrivedIncludeDraftOrders.value,
        missing_landed_cost: missingLandedCostFilter.value,
        has_landed_cost: hasLandedCostFilter.value,
        reorder: parseNonNegativeIntegerFilter(reorderFilter.value) ?? null,
        reorder_gt_one: reorderGtOne.value,
        selling_price_min: parseNonNegativeDecimalFilter(sellingPriceMinFilter.value) ?? null,
        selling_price_max: parseNonNegativeDecimalFilter(sellingPriceMaxFilter.value) ?? null,
        archived: archivedFilter.value,
        store_preorder: storePreorderFilter.value,
    });
});

function productsListParams(per_page: number, pageNum: number): Record<string, unknown> {
    const base: Record<string, unknown> = {
        per_page,
        page: pageNum,
        purchase_order_uuids:
            purchaseOrderUuids.value.length > 0 ? purchaseOrderUuids.value : undefined,
        po_product_novelty: poProductNovelty.value !== 'all' ? poProductNovelty.value : undefined,
        sort_by: sortBy.value,
        sort_dir: sortDir.value,
        main_types: selectedMainTypes.value.length > 0 ? selectedMainTypes.value : undefined,
        types: selectedTypes.value.length > 0 ? selectedTypes.value : undefined,
        departments: selectedDepartments.value.length > 0 ? selectedDepartments.value : undefined,
        manufacturers:
            selectedManufacturers.value.length > 0 ? selectedManufacturers.value : undefined,
        franchises: selectedFranchises.value.length > 0 ? selectedFranchises.value : undefined,
        product_lines:
            selectedProductLines.value.length > 0 ? selectedProductLines.value : undefined,
        workshop_shelves:
            selectedWorkshopShelves.value.length > 0 ? selectedWorkshopShelves.value : undefined,
        sublines: selectedSublines.value.length > 0 ? selectedSublines.value : undefined,
        grades: selectedGrades.value.length > 0 ? selectedGrades.value : undefined,
        scales: selectedScales.value.length > 0 ? selectedScales.value : undefined,
        series_values: selectedSeries.value.length > 0 ? selectedSeries.value : undefined,
        vendors: selectedVendors.value.length > 0 ? selectedVendors.value : undefined,
        missing: selectedMissing.value.length > 0 ? selectedMissing.value : undefined,
        product_flags:
            selectedProductFlags.value.length > 0 ? selectedProductFlags.value : undefined,
        shipment_methods:
            selectedShipmentMethods.value.length > 0 ? selectedShipmentMethods.value : undefined,
        ready: readyFilter.value !== 'all' ? readyFilter.value : undefined,
        published: publishedFilter.value !== 'all' ? publishedFilter.value : undefined,
        available_min: parseNonNegativeIntegerFilter(availableMinFilter.value),
        available_max: parseNonNegativeIntegerFilter(availableMaxFilter.value),
        not_arrived: parseNonNegativeIntegerFilter(notArrivedFilter.value),
        not_arrived_min: parseNonNegativeIntegerFilter(notArrivedMinFilter.value),
        not_arrived_include_draft_orders: notArrivedIncludeDraftOrders.value ? 1 : 0,
        missing_landed_cost: missingLandedCostFilter.value ? 1 : undefined,
        has_landed_cost: hasLandedCostFilter.value ? 1 : undefined,
        reorder: parseNonNegativeIntegerFilter(reorderFilter.value),
        reorder_gt_one: reorderGtOne.value ? 1 : undefined,
        selling_price_min: parseNonNegativeDecimalFilter(sellingPriceMinFilter.value),
        selling_price_max: parseNonNegativeDecimalFilter(sellingPriceMaxFilter.value),
        archived: archivedFilter.value !== 'active' ? archivedFilter.value : undefined,
        store_preorder: storePreorderFilter.value,
    };

    if (isBulkActive.value) {
        return { ...base, search_terms: bulkSearchTerms.value };
    }

    return { ...base, search: search.value.trim() || undefined };
}

const allMatchingIdsCache = ref<Record<string, string[]>>({});

async function selectAllMatchingIds(): Promise<string[]> {
    const key = selectionScopeKey.value;
    const cached = allMatchingIdsCache.value[key];
    if (cached && cached.length > 0) return cached;

    const first = await api.get<Paginated<ProductRow>>('/api/v1/products', {
        params: productsListParams(500, 1),
    });
    const ids: string[] = first.data.data.map((p) => p.id);

    const last = first.data.meta.last_page ?? 1;
    for (let p = 2; p <= last; p += 1) {
        const res = await api.get<Paginated<ProductRow>>('/api/v1/products', {
            params: productsListParams(500, p),
        });
        ids.push(...res.data.data.map((x) => x.id));
    }

    const unique = Array.from(new Set(ids));
    allMatchingIdsCache.value = { ...allMatchingIdsCache.value, [key]: unique };
    return unique;
}

let inFlightLoadKey: string | null = null;
let lastLoadedKey: string | null = null;
let lastLoadedAt = 0;

function buildLoadKey(): string {
    const mainTypes = [...selectedMainTypes.value]
        .map((t) => t.trim())
        .filter(Boolean)
        .sort();
    const types = [...selectedTypes.value]
        .map((t) => t.trim())
        .filter(Boolean)
        .sort();
    const vendors = [...selectedVendors.value]
        .map((v) => v.trim())
        .filter(Boolean)
        .sort();
    const missing = [...selectedMissing.value]
        .map((m) => m.trim())
        .filter(Boolean)
        .sort();
    const productFlags = [...selectedProductFlags.value]
        .map((f) => f.trim())
        .filter(Boolean)
        .sort();
    const shipmentMethods = [...selectedShipmentMethods.value]
        .map((m) => m.trim())
        .filter(Boolean)
        .sort();
    const pos = purchaseOrderUuids.value
        .map((v) => v.trim())
        .filter(Boolean)
        .sort();
    return JSON.stringify({
        per_page: perPage.value,
        page: page.value,
        search: search.value.trim() || null,
        search_mode: searchMode.value,
        bulk_terms: isBulkActive.value ? bulkSearchTerms.value : [],
        sort_by: sortBy.value,
        sort_dir: sortDir.value,
        main_types: mainTypes,
        types,
        departments: [...selectedDepartments.value]
            .map((v) => v.trim())
            .filter(Boolean)
            .sort(),
        manufacturers: [...selectedManufacturers.value]
            .map((v) => v.trim())
            .filter(Boolean)
            .sort(),
        franchises: [...selectedFranchises.value]
            .map((v) => v.trim())
            .filter(Boolean)
            .sort(),
        product_lines: [...selectedProductLines.value]
            .map((v) => v.trim())
            .filter(Boolean)
            .sort(),
        sublines: [...selectedSublines.value]
            .map((v) => v.trim())
            .filter(Boolean)
            .sort(),
        grades: [...selectedGrades.value]
            .map((v) => v.trim())
            .filter(Boolean)
            .sort(),
        scales: [...selectedScales.value]
            .map((v) => v.trim())
            .filter(Boolean)
            .sort(),
        series_values: [...selectedSeries.value]
            .map((v) => v.trim())
            .filter(Boolean)
            .sort(),
        vendors,
        missing,
        product_flags: productFlags,
        shipment_methods: shipmentMethods,
        purchase_order_uuids: pos,
        po_product_novelty: poProductNovelty.value,
        ready: readyFilter.value,
        published: publishedFilter.value,
        available_min: parseNonNegativeIntegerFilter(availableMinFilter.value) ?? null,
        available_max: parseNonNegativeIntegerFilter(availableMaxFilter.value) ?? null,
        not_arrived: parseNonNegativeIntegerFilter(notArrivedFilter.value) ?? null,
        not_arrived_min: parseNonNegativeIntegerFilter(notArrivedMinFilter.value) ?? null,
        not_arrived_include_draft_orders: notArrivedIncludeDraftOrders.value,
        missing_landed_cost: missingLandedCostFilter.value,
        has_landed_cost: hasLandedCostFilter.value,
        reorder: parseNonNegativeIntegerFilter(reorderFilter.value) ?? null,
        reorder_gt_one: reorderGtOne.value,
        selling_price_min: parseNonNegativeDecimalFilter(sellingPriceMinFilter.value) ?? null,
        selling_price_max: parseNonNegativeDecimalFilter(sellingPriceMaxFilter.value) ?? null,
        archived: archivedFilter.value,
        store_preorder: storePreorderFilter.value,
    });
}

function parseNullableNumber(value: string | null | undefined): number | null {
    if (value === null || value === undefined) return null;
    const n = Number.parseFloat(String(value));
    return Number.isFinite(n) ? n : null;
}

function compareNullableStrings(
    a: string | null | undefined,
    b: string | null | undefined,
): number {
    const aa = (a ?? '').trim();
    const bb = (b ?? '').trim();
    if (aa === '' && bb === '') return 0;
    if (aa === '') return 1;
    if (bb === '') return -1;
    return aa.localeCompare(bb);
}

function toNullableString(value: unknown): string | null {
    if (value === null || value === undefined) return null;
    if (typeof value === 'string') return value;
    if (typeof value === 'number' || typeof value === 'boolean') return String(value);
    return null;
}

function compareNullableNumbers(
    a: number | null | undefined,
    b: number | null | undefined,
): number {
    const aa = a ?? null;
    const bb = b ?? null;
    if (aa === null && bb === null) return 0;
    if (aa === null) return 1;
    if (bb === null) return -1;
    return aa - bb;
}

function reorderFromRow(row: ProductRow): number {
    const maintain = Number(row.maintain ?? 0);
    const available = Number(row.available ?? 0);
    const notArrived = Number(row.not_arrived ?? 0);
    const next = maintain - available - notArrived;
    return next > 0 ? next : 0;
}

function sortProducts(list: ProductRow[], key: ProductSortKey, dir: 'asc' | 'desc'): ProductRow[] {
    const factor = dir === 'asc' ? 1 : -1;
    const copy = [...list];
    copy.sort((a, b) => {
        const missingMaintain = Number(a.maintain !== null) - Number(b.maintain !== null);
        if (missingMaintain !== 0) {
            return missingMaintain;
        }
        let cmp = 0;
        if (key === 'available') {
            cmp = compareNullableNumbers(a.available, b.available);
        } else if (key === 'maintain') {
            cmp = compareNullableNumbers(a.maintain, b.maintain);
        } else if (key === 'not_arrived') {
            cmp = compareNullableNumbers(
                Number.isFinite(Number(a.not_arrived ?? 0)) ? Number(a.not_arrived ?? 0) : 0,
                Number.isFinite(Number(b.not_arrived ?? 0)) ? Number(b.not_arrived ?? 0) : 0,
            );
        } else if (key === 'reorder') {
            cmp = compareNullableNumbers(reorderFromRow(a), reorderFromRow(b));
        } else if (key === 'total_ordered') {
            cmp = compareNullableNumbers(
                Number.isFinite(Number(a.total_ordered ?? 0)) ? Number(a.total_ordered ?? 0) : 0,
                Number.isFinite(Number(b.total_ordered ?? 0)) ? Number(b.total_ordered ?? 0) : 0,
            );
        } else if (key === 'total_sold') {
            cmp = compareNullableNumbers(
                Number(a.total_ordered ?? 0) - Number(a.available ?? 0),
                Number(b.total_ordered ?? 0) - Number(b.available ?? 0),
            );
        } else if (key === 'demand') {
            cmp = compareNullableNumbers(
                Number.isFinite(Number(a.sold_4w ?? 0)) ? Number(a.sold_4w ?? 0) : 0,
                Number.isFinite(Number(b.sold_4w ?? 0)) ? Number(b.sold_4w ?? 0) : 0,
            );
        } else if (key === 'latest_landed_unit_cost') {
            cmp = compareNullableNumbers(
                parseNullableNumber(a.latest_landed_unit_cost),
                parseNullableNumber(b.latest_landed_unit_cost),
            );
        } else if (key === 'selling_price') {
            cmp = compareNullableNumbers(
                parseNullableNumber(a.selling_price),
                parseNullableNumber(b.selling_price),
            );
        } else if (key === 'received_date') {
            const da = a.received_date?.trim() || null;
            const db = b.received_date?.trim() || null;
            if (da === null && db === null) {
                cmp = 0;
            } else if (da === null) {
                cmp = 1;
            } else if (db === null) {
                cmp = -1;
            } else {
                cmp = da.localeCompare(db);
            }
            if (cmp !== 0) {
                return dir === 'asc' ? cmp : -cmp;
            }
            return a.sku.localeCompare(b.sku);
        } else if (key === 'po_total_cost') {
            cmp = compareNullableNumbers(
                parseNullableNumber(a.po_total_cost),
                parseNullableNumber(b.po_total_cost),
            );
        } else {
            const va = (a as Record<string, unknown>)[key];
            const vb = (b as Record<string, unknown>)[key];
            cmp = compareNullableStrings(toNullableString(va), toNullableString(vb));
        }
        if (cmp !== 0) return cmp * factor;
        return a.sku.localeCompare(b.sku);
    });
    return copy;
}

const PRODUCT_SORT_KEYS: readonly ProductSortKey[] = [
    'sku',
    'barcode',
    'description',
    'main_type',
    'type',
    'department',
    'manufacturer',
    'franchise',
    'product_line',
    'subline',
    'grade',
    'series',
    'scale',
    'vendor',
    'latest_landed_unit_cost',
    'received_date',
    'selling_price',
    'total_ordered',
    'total_sold',
    'available',
    'demand',
    'maintain',
    'not_arrived',
    'reorder',
    'po_total_cost',
] as const;

function isProductSortKey(value: unknown): value is ProductSortKey {
    return typeof value === 'string' && (PRODUCT_SORT_KEYS as readonly string[]).includes(value);
}

type LoadOptions = {
    /** Refresh list data without hiding the table (background / post-save refresh). */
    silent?: boolean;
};

async function load(options: LoadOptions = {}): Promise<void> {
    const silent = options.silent === true;
    const key = buildLoadKey();
    // Prevent duplicate concurrent loads (common during initial hydration + batch polling).
    if (inFlightLoadKey === key) return;
    // Prevent rapid sequential duplicate loads for the same query (common during initial page load).
    const now = Date.now();
    if (lastLoadedKey === key && now - lastLoadedAt < 1500) return;
    inFlightLoadKey = key;

    if (!silent) {
        loading.value = true;
    }
    error.value = null;

    try {
        if (isBulkActive.value) {
            const res = await api.get<Paginated<ProductRow>>('/api/v1/products', {
                params: productsListParams(500, 1),
            });
            const list = sortProducts(res.data.data, sortBy.value, sortDir.value);
            products.value = list;
            meta.value = {
                current_page: 1,
                last_page: 1,
                per_page: list.length,
                total: res.data.meta.total ?? list.length,
            };
        } else {
            const res = await api.get<Paginated<ProductRow>>('/api/v1/products', {
                params: productsListParams(perPage.value, page.value),
            });
            products.value = res.data.data;
            meta.value = res.data.meta;
        }
    } catch (e: unknown) {
        const anyErr = e as any;
        const status: number | undefined = anyErr?.response?.status;
        const apiMessageRaw: unknown = anyErr?.response?.data?.message;
        const apiErrors: unknown = anyErr?.response?.data?.errors;

        let details: string | undefined;
        if (typeof apiMessageRaw === 'string' && apiMessageRaw.trim() !== '') {
            details = apiMessageRaw.trim();
        } else if (apiMessageRaw !== null && apiMessageRaw !== undefined) {
            try {
                details = JSON.stringify(apiMessageRaw);
            } catch {
                details = String(apiMessageRaw);
            }
        }
        if (!details && apiErrors && typeof apiErrors === 'object') {
            try {
                const flat = Object.entries(apiErrors as Record<string, unknown>)
                    .flatMap(([, v]) => (Array.isArray(v) ? v : [v]))
                    .map((v) => String(v))
                    .filter((v) => v.trim() !== '');
                if (flat.length > 0) details = flat.join(' ');
            } catch {
                // ignore
            }
        }

        if (!details) {
            const rawMsg: unknown = anyErr?.message ?? (typeof e === 'string' ? e : null);
            const msg =
                typeof rawMsg === 'string'
                    ? rawMsg
                    : rawMsg !== null && rawMsg !== undefined
                      ? String(rawMsg)
                      : '';
            if (msg.trim() !== '') details = msg.trim();
        }

        error.value = status
            ? `Failed to load products (HTTP ${status}).${details ? ` ${details}` : ''}`
            : `Failed to load products.${details ? ` ${details}` : ''}`;
    } finally {
        if (!silent) {
            loading.value = false;
        }
        if (inFlightLoadKey === key) inFlightLoadKey = null;
        lastLoadedKey = key;
        lastLoadedAt = Date.now();
    }
}

function mergeProductRowFromApi(existing: ProductRow, api: ProductRow): ProductRow {
    return {
        ...existing,
        sku: api.sku,
        barcode: api.barcode,
        description: api.description,
        handle: api.handle,
        main_type: api.main_type,
        type: api.type,
        department: api.department ?? null,
        manufacturer: api.manufacturer ?? null,
        franchise: api.franchise ?? null,
        product_line: api.product_line ?? null,
        subline: api.subline ?? null,
        grade: api.grade ?? null,
        scale: api.scale ?? null,
        series: api.series ?? null,
        vendor: api.vendor,
        available: api.available,
        maintain: api.maintain,
        thumbnail_url: api.thumbnail_url ?? existing.thumbnail_url ?? null,
    };
}

function applyLabeledOptions(
    target: { value: LabeledFilterOption[] },
    incoming: LabeledFilterOption[] | undefined,
): void {
    if (incoming !== undefined && incoming.length > 0) {
        target.value = incoming;
    }
}

function applyDistinctFilterOptions(
    data: ProductFilterOptionsPayload,
    emptyFields: string[],
): void {
    mainTypeOptions.value = withEmptyOption(toMultiSelectOptions(data.main_types ?? []), true);
    typeOptions.value = toMultiSelectOptions(data.types ?? []);
    departmentOptions.value = withEmptyOption(
        toMultiSelectOptions(data.departments ?? []),
        hasEmptyField(emptyFields, 'department'),
    );
    manufacturerOptions.value = withEmptyOption(
        toMultiSelectOptions(data.manufacturers ?? []),
        hasEmptyField(emptyFields, 'manufacturer'),
    );
    franchiseOptions.value = withEmptyOption(
        toMultiSelectOptions(data.franchises ?? []),
        hasEmptyField(emptyFields, 'franchise'),
    );
    productLineOptions.value = withEmptyOption(
        toMultiSelectOptions(data.product_lines ?? []),
        hasEmptyField(emptyFields, 'product_line'),
    );
    sublineOptions.value = withEmptyOption(
        toMultiSelectOptions(data.sublines ?? []),
        hasEmptyField(emptyFields, 'subline'),
    );
    vendorOptions.value = withEmptyOption(
        toMultiSelectOptions(data.vendors ?? []),
        hasEmptyField(emptyFields, 'vendor'),
    );
    gradeOptions.value = withEmptyOption(
        toMultiSelectOptions(data.grades ?? []),
        hasEmptyField(emptyFields, 'grade'),
    );
    scaleOptions.value = withEmptyOption(
        toMultiSelectOptions(data.scales ?? []),
        hasEmptyField(emptyFields, 'scale'),
    );
    seriesOptions.value = withEmptyOption(
        toMultiSelectOptions(data.series ?? []),
        hasEmptyField(emptyFields, 'series'),
    );
}

function pruneInvalidFilterSelections(): void {
    selectedMainTypes.value = keepValidSelections(selectedMainTypes.value, mainTypeOptions.value);
    selectedTypes.value = keepValidSelections(selectedTypes.value, typeOptions.value);
    selectedDepartments.value = keepValidSelections(
        selectedDepartments.value,
        departmentOptions.value,
    );
    selectedManufacturers.value = keepValidSelections(
        selectedManufacturers.value,
        manufacturerOptions.value,
    );
    selectedFranchises.value = keepValidSelections(
        selectedFranchises.value,
        franchiseOptions.value,
    );
    selectedProductLines.value = keepValidSelections(
        selectedProductLines.value,
        productLineOptions.value,
    );
    selectedSublines.value = keepValidSelections(selectedSublines.value, sublineOptions.value);
    selectedGrades.value = keepValidSelections(selectedGrades.value, gradeOptions.value);
    selectedScales.value = keepValidSelections(selectedScales.value, scaleOptions.value);
    selectedSeries.value = keepValidSelections(selectedSeries.value, seriesOptions.value);
    selectedVendors.value = keepValidSelections(selectedVendors.value, vendorOptions.value);
    selectedMissing.value = keepValidSelections(selectedMissing.value, missingOptions.value);
    selectedProductFlags.value = keepValidSelections(
        selectedProductFlags.value,
        productFlagOptions.value,
    );
    selectedShipmentMethods.value = keepValidSelections(
        selectedShipmentMethods.value,
        shipmentMethodOptions.value,
    );
    const poIds = new Set(purchaseOrders.value.map((po) => po.id));
    purchaseOrderUuids.value = purchaseOrderUuids.value.filter((id) => poIds.has(id));
}

async function loadFilterOptions(): Promise<void> {
    try {
        const res = await api.get<{ data: ProductFilterOptionsPayload }>(
            '/api/v1/products/filter-options',
        );
        const data = res.data.data;
        applyDistinctFilterOptions(data, data.empty_fields ?? []);

        applyLabeledOptions(missingOptions, data.missing_info);
        applyLabeledOptions(productFlagOptions, data.product_flags);
        applyLabeledOptions(shipmentMethodOptions, data.shipment_methods);
        applyLabeledOptions(readyOptions, data.ready);
        applyLabeledOptions(archivedOptions, data.archived);
        applyLabeledOptions(storePreorderOptions, data.store_preorder);
        applyLabeledOptions(publishedOptions, data.published);
        applyLabeledOptions(poNoveltyOptions, data.po_novelty);

        if (data.purchase_orders !== undefined) {
            purchaseOrders.value = data.purchase_orders;
        } else {
            await loadPurchaseOrders();
        }

        pruneInvalidFilterSelections();
    } catch {
        mainTypeOptions.value = withEmptyOption([], true);
        await loadPurchaseOrders();
    }
}

async function loadPurchaseOrders(): Promise<void> {
    try {
        const res = await api.get<Paginated<PurchaseOrderOption>>('/api/v1/purchase-orders', {
            params: { per_page: 1000, sort_by: 'filter' },
        });
        purchaseOrders.value = res.data.data ?? [];
    } catch {
        purchaseOrders.value = [];
    }
}

async function create(payload: CreateProductPayload): Promise<void> {
    creating.value = true;
    createError.value = null;
    createMessage.value = null;

    try {
        await api.post('/api/v1/products', payload);
        createMessage.value = 'Product created.';
        page.value = 1;
        await load();
        await loadFilterOptions();
    } catch (e: unknown) {
        createError.value = 'Failed to create product (check SKU uniqueness and required fields).';
    } finally {
        creating.value = false;
    }
}

async function bulkDelete(ids: string[]): Promise<number> {
    const res = await api.post<{ deleted: number }>('/api/v1/products/bulk-delete', { ids });
    await loadFilterOptions();
    return res.data.deleted;
}

async function bulkArchive(ids: string[]): Promise<number> {
    const res = await api.post<{ updated: number }>('/api/v1/products/bulk-archive', {
        ids,
        archived: true,
    });
    await loadFilterOptions();
    return res.data.updated;
}

type BulkPlamodStockWatchResult = {
    created: number;
    skipped_duplicates: string[];
    skipped_watch_off: string[];
    skipped_not_plamod: number;
    skipped_missing_sku: number;
};

async function bulkPlamodStockWatch(ids: string[]): Promise<BulkPlamodStockWatchResult> {
    const res = await api.post<BulkPlamodStockWatchResult>(
        '/api/v1/products/bulk/plamod-stock-watch',
        { ids },
    );

    return res.data;
}

async function bulkUpdate(ids: string[], changes: BulkUpdateProductChanges): Promise<number> {
    const res = await api.post<{ updated: number }>('/api/v1/products/bulk-update', {
        ids,
        changes,
    });
    await loadFilterOptions();
    return res.data.updated;
}

async function bulkOpenStorePreorders(
    ids: string[],
    settings: BulkStorePreorderSettings,
): Promise<BulkStorePreorderResult> {
    const res = await api.post<BulkStorePreorderResult>(
        '/api/v1/store-preorders/from-products',
        { product_uuids: ids, ...settings },
        { validateStatus: () => true },
    );
    if (res.status !== 201) {
        const detail = extractApiError({ response: { data: res.data } });
        throw new Error(detail || 'Failed to open selected products as preorders.');
    }

    return {
        opened: Number(res.data.opened ?? 0),
        reopened: Number(res.data.reopened ?? 0),
        skipped_open: Number(res.data.skipped_open ?? 0),
        skipped_missing_price: Number(res.data.skipped_missing_price ?? 0),
        skipped_missing_price_skus: Array.isArray(res.data.skipped_missing_price_skus)
            ? res.data.skipped_missing_price_skus
            : [],
        skipped_archived: Number(res.data.skipped_archived ?? 0),
        skipped_archived_skus: Array.isArray(res.data.skipped_archived_skus)
            ? res.data.skipped_archived_skus
            : [],
        shopify_queued: Number(res.data.shopify_queued ?? 0),
    };
}

async function loadDefaultStorePreorderDeposit(): Promise<void> {
    try {
        const res = await api.get<{ data: { default_deposit_percent?: string } }>(
            '/api/v1/maintenance/opv-catalog-pricing',
        );
        const deposit = Number(res.data.data?.default_deposit_percent ?? 20);
        if (Number.isFinite(deposit) && deposit >= 1 && deposit <= 100) {
            defaultStorePreorderDepositPercent.value = String(deposit);
        }
    } catch {
        defaultStorePreorderDepositPercent.value = '20';
    }
}

async function bulkRenamePlamodAssets(ids: string[]): Promise<{ queued: number; batchId: string }> {
    const res = await api.post<{ ok: boolean; queued: number; batch_id: string }>(
        '/api/v1/products/bulk/plamod-assets/rename',
        { ids },
        { validateStatus: () => true },
    );

    if (res.status !== 202) {
        const anyData = res.data as any;
        const msgRaw: unknown = anyData?.message ?? anyData?.error ?? anyData?.errors;
        let details = '';
        if (typeof msgRaw === 'string') details = msgRaw.trim();
        else if (msgRaw !== null && msgRaw !== undefined) {
            try {
                details = JSON.stringify(msgRaw);
            } catch {
                details = String(msgRaw);
            }
        }
        throw new Error(
            `Failed to queue rename (HTTP ${res.status}).${details ? ` ${details}` : ''}`,
        );
    }

    return {
        queued: res.data.queued ?? 0,
        batchId: (res.data.batch_id ?? '').trim(),
    };
}

async function updateProduct(id: string, payload: UpdateProductPayload): Promise<void> {
    const res = await api.patch<{ data: ProductRow }>(`/api/v1/products/${id}`, payload);
    const apiRow = res.data.data;
    products.value = products.value.map((p) =>
        p.id === id ? mergeProductRowFromApi(p, apiRow) : p,
    );
    void loadFilterOptions();
}

function onProductSellingPriceSaved(productId: string, sellingPrice: string | null): void {
    products.value = products.value.map((p) =>
        p.id === productId ? { ...p, selling_price: sellingPrice } : p,
    );
}

async function updateProductAvailable(id: string, available: number | null): Promise<void> {
    const prev = products.value.find((p) => p.id === id)?.available ?? null;

    // Optimistic update (keeps UI snappy).
    products.value = products.value.map((p) => (p.id === id ? { ...p, available } : p));

    try {
        const res = await api.patch(
            `/api/v1/products/${id}/available`,
            { available },
            { validateStatus: () => true },
        );

        if (res.status !== 200) {
            const anyData = res.data as any;
            const msgRaw: unknown = anyData?.message ?? anyData?.error ?? anyData?.errors;
            let details = '';
            if (typeof msgRaw === 'string') details = msgRaw.trim();
            else if (msgRaw !== null && msgRaw !== undefined) {
                try {
                    details = JSON.stringify(msgRaw);
                } catch {
                    details = String(msgRaw);
                }
            }
            throw new Error(
                `Failed to update available quantity (HTTP ${res.status}).${details ? ` ${details}` : ''}`,
            );
        }

        const next = (res.data as any)?.data?.available;
        if (typeof next === 'number' || next === null) {
            products.value = products.value.map((p) =>
                p.id === id ? { ...p, available: next } : p,
            );
        }
    } catch (e: unknown) {
        // Revert on failure.
        products.value = products.value.map((p) => (p.id === id ? { ...p, available: prev } : p));
        throw e;
    }
}

async function updateProductHold(id: string, hold: number | null): Promise<void> {
    const prev = products.value.find((p) => p.id === id);
    const additional = hold ?? 0;
    const siteQty = (prev?.site_holds ?? []).reduce((sum, row) => sum + row.qty, 0);

    products.value = products.value.map((p) =>
        p.id === id ? { ...p, additional_hold: additional, hold: additional + siteQty } : p,
    );

    try {
        const res = await api.patch(
            `/api/v1/products/${id}/hold`,
            { hold: additional },
            { validateStatus: () => true },
        );

        if (res.status !== 200) {
            const anyData = res.data as any;
            const msgRaw: unknown = anyData?.message ?? anyData?.error ?? anyData?.errors;
            let details = '';
            if (typeof msgRaw === 'string') details = msgRaw.trim();
            else if (msgRaw !== null && msgRaw !== undefined) {
                try {
                    details = JSON.stringify(msgRaw);
                } catch {
                    details = String(msgRaw);
                }
            }
            throw new Error(
                `Failed to update hold quantity (HTTP ${res.status}).${details ? ` ${details}` : ''}`,
            );
        }

        const data = (res.data as any)?.data;
        if (data && typeof data === 'object') {
            products.value = products.value.map((p) =>
                p.id === id
                    ? {
                          ...p,
                          hold: typeof data.hold === 'number' ? data.hold : p.hold,
                          additional_hold:
                              typeof data.additional_hold === 'number'
                                  ? data.additional_hold
                                  : p.additional_hold,
                          site_holds: Array.isArray(data.site_holds)
                              ? data.site_holds
                              : p.site_holds,
                      }
                    : p,
            );
        }
    } catch (e: unknown) {
        products.value = products.value.map((p) =>
            p.id === id && prev
                ? {
                      ...p,
                      hold: prev.hold,
                      additional_hold: prev.additional_hold,
                      site_holds: prev.site_holds,
                  }
                : p,
        );
        throw e;
    }
}

async function updateProductMaintain(id: string, maintain: number | null): Promise<void> {
    const prev = products.value.find((p) => p.id === id)?.maintain ?? null;

    // Optimistic update (keeps UI snappy).
    products.value = products.value.map((p) => (p.id === id ? { ...p, maintain } : p));

    try {
        const res = await api.patch(
            `/api/v1/products/${id}/maintain`,
            { maintain },
            { validateStatus: () => true },
        );

        if (res.status !== 200) {
            const anyData = res.data as any;
            const msgRaw: unknown = anyData?.message ?? anyData?.error ?? anyData?.errors;
            let details = '';
            if (typeof msgRaw === 'string') details = msgRaw.trim();
            else if (msgRaw !== null && msgRaw !== undefined) {
                try {
                    details = JSON.stringify(msgRaw);
                } catch {
                    details = String(msgRaw);
                }
            }
            throw new Error(
                `Failed to update maintain quantity (HTTP ${res.status}).${details ? ` ${details}` : ''}`,
            );
        }

        const next = (res.data as any)?.data?.maintain;
        if (typeof next === 'number' || next === null) {
            products.value = products.value.map((p) =>
                p.id === id ? { ...p, maintain: next } : p,
            );
        }
    } catch (e: unknown) {
        // Revert on failure.
        products.value = products.value.map((p) => (p.id === id ? { ...p, maintain: prev } : p));
        throw e;
    }
}

async function toggleProductReady(id: string, isReady: boolean): Promise<void> {
    const prev = products.value.find((p) => p.id === id)?.is_ready ?? false;

    // Optimistic update (keeps UI snappy).
    products.value = products.value.map((p) => (p.id === id ? { ...p, is_ready: isReady } : p));
    try {
        const res = await api.patch(
            `/api/v1/products/${id}/ready`,
            { is_ready: isReady },
            { validateStatus: () => true },
        );
        if (res.status !== 200) {
            const anyData = res.data as any;
            const msgRaw: unknown = anyData?.message ?? anyData?.error ?? anyData?.errors;
            let details = '';
            if (typeof msgRaw === 'string') details = msgRaw.trim();
            else if (msgRaw !== null && msgRaw !== undefined) {
                try {
                    details = JSON.stringify(msgRaw);
                } catch {
                    details = String(msgRaw);
                }
            }
            throw new Error(
                `Failed to update ready flag (HTTP ${res.status}).${details ? ` ${details}` : ''}`,
            );
        }

        const next = (res.data as any)?.data?.is_ready;
        if (typeof next === 'boolean') {
            products.value = products.value.map((p) =>
                p.id === id ? { ...p, is_ready: next } : p,
            );
        }
    } catch (e: unknown) {
        // Revert on failure.
        products.value = products.value.map((p) => (p.id === id ? { ...p, is_ready: prev } : p));
        throw e;
    }
}

async function toggleProductLatestArrival(id: string, latestArrival: boolean): Promise<void> {
    const prev = products.value.find((p) => p.id === id)?.latest_arrival ?? false;

    products.value = products.value.map((p) =>
        p.id === id ? { ...p, latest_arrival: latestArrival } : p,
    );
    try {
        const res = await api.patch(
            `/api/v1/products/${id}/latest-arrival`,
            { latest_arrival: latestArrival },
            { validateStatus: () => true },
        );
        if (res.status !== 200) {
            const anyData = res.data as any;
            const msgRaw: unknown = anyData?.message ?? anyData?.error ?? anyData?.errors;
            let details = '';
            if (typeof msgRaw === 'string') details = msgRaw.trim();
            else if (msgRaw !== null && msgRaw !== undefined) {
                try {
                    details = JSON.stringify(msgRaw);
                } catch {
                    details = String(msgRaw);
                }
            }
            throw new Error(
                `Failed to update latest arrival flag (HTTP ${res.status}).${details ? ` ${details}` : ''}`,
            );
        }

        const next = (res.data as any)?.data?.latest_arrival;
        if (typeof next === 'boolean') {
            products.value = products.value.map((p) =>
                p.id === id ? { ...p, latest_arrival: next } : p,
            );
        }
    } catch (e: unknown) {
        products.value = products.value.map((p) =>
            p.id === id ? { ...p, latest_arrival: prev } : p,
        );
        throw e;
    }
}

async function toggleProductUrgent(id: string, isUrgent: boolean): Promise<void> {
    const prev = products.value.find((p) => p.id === id)?.is_urgent ?? false;

    products.value = products.value.map((p) => (p.id === id ? { ...p, is_urgent: isUrgent } : p));
    try {
        const res = await api.patch(
            `/api/v1/products/${id}/urgent`,
            { is_urgent: isUrgent },
            { validateStatus: () => true },
        );
        if (res.status !== 200) {
            const anyData = res.data as any;
            const msgRaw: unknown = anyData?.message ?? anyData?.error ?? anyData?.errors;
            let details = '';
            if (typeof msgRaw === 'string') details = msgRaw.trim();
            else if (msgRaw !== null && msgRaw !== undefined) {
                try {
                    details = JSON.stringify(msgRaw);
                } catch {
                    details = String(msgRaw);
                }
            }
            throw new Error(
                `Failed to update urgent product flag (HTTP ${res.status}).${details ? ` ${details}` : ''}`,
            );
        }

        const next = (res.data as any)?.data?.is_urgent;
        if (typeof next === 'boolean') {
            products.value = products.value.map((p) =>
                p.id === id ? { ...p, is_urgent: next } : p,
            );
        }
    } catch (e: unknown) {
        products.value = products.value.map((p) => (p.id === id ? { ...p, is_urgent: prev } : p));
        throw e;
    }
}

async function toggleProductCritical(id: string, isCritical: boolean): Promise<void> {
    const prev = products.value.find((p) => p.id === id)?.is_critical ?? false;

    products.value = products.value.map((p) =>
        p.id === id ? { ...p, is_critical: isCritical } : p,
    );
    try {
        const res = await api.patch(
            `/api/v1/products/${id}/critical`,
            { is_critical: isCritical },
            { validateStatus: () => true },
        );
        if (res.status !== 200) {
            const anyData = res.data as any;
            const msgRaw: unknown = anyData?.message ?? anyData?.error ?? anyData?.errors;
            let details = '';
            if (typeof msgRaw === 'string') details = msgRaw.trim();
            else if (msgRaw !== null && msgRaw !== undefined) {
                try {
                    details = JSON.stringify(msgRaw);
                } catch {
                    details = String(msgRaw);
                }
            }
            throw new Error(
                `Failed to update critical product flag (HTTP ${res.status}).${details ? ` ${details}` : ''}`,
            );
        }

        const next = (res.data as any)?.data?.is_critical;
        if (typeof next === 'boolean') {
            products.value = products.value.map((p) =>
                p.id === id ? { ...p, is_critical: next } : p,
            );
        }
    } catch (e: unknown) {
        products.value = products.value.map((p) => (p.id === id ? { ...p, is_critical: prev } : p));
        throw e;
    }
}

async function toggleProductHazardousShipment(
    id: string,
    isHazardousShipment: boolean,
): Promise<void> {
    const prev = products.value.find((p) => p.id === id)?.is_hazardous_shipment ?? false;

    products.value = products.value.map((p) =>
        p.id === id ? { ...p, is_hazardous_shipment: isHazardousShipment } : p,
    );
    try {
        const res = await api.patch(
            `/api/v1/products/${id}/hazardous-shipment`,
            { is_hazardous_shipment: isHazardousShipment },
            { validateStatus: () => true },
        );
        if (res.status !== 200) {
            const anyData = res.data as any;
            const msgRaw: unknown = anyData?.message ?? anyData?.error ?? anyData?.errors;
            let details = '';
            if (typeof msgRaw === 'string') details = msgRaw.trim();
            else if (msgRaw !== null && msgRaw !== undefined) {
                try {
                    details = JSON.stringify(msgRaw);
                } catch {
                    details = String(msgRaw);
                }
            }
            throw new Error(
                `Failed to update hazardous shipment flag (HTTP ${res.status}).${details ? ` ${details}` : ''}`,
            );
        }

        const next = (res.data as any)?.data?.is_hazardous_shipment;
        if (typeof next === 'boolean') {
            products.value = products.value.map((p) =>
                p.id === id ? { ...p, is_hazardous_shipment: next } : p,
            );
        }
    } catch (e: unknown) {
        products.value = products.value.map((p) =>
            p.id === id ? { ...p, is_hazardous_shipment: prev } : p,
        );
        throw e;
    }
}

async function updateProductShipmentMethod(
    id: string,
    shipmentMethod: 'air' | 'sea' | null,
): Promise<void> {
    const prev = products.value.find((p) => p.id === id)?.shipment_method ?? null;

    products.value = products.value.map((p) =>
        p.id === id ? { ...p, shipment_method: shipmentMethod } : p,
    );
    try {
        const res = await api.patch(
            `/api/v1/products/${id}/shipment-method`,
            { shipment_method: shipmentMethod },
            { validateStatus: () => true },
        );
        if (res.status !== 200) {
            const anyData = res.data as any;
            const msgRaw: unknown = anyData?.message ?? anyData?.error ?? anyData?.errors;
            let details = '';
            if (typeof msgRaw === 'string') details = msgRaw.trim();
            else if (msgRaw !== null && msgRaw !== undefined) {
                try {
                    details = JSON.stringify(msgRaw);
                } catch {
                    details = String(msgRaw);
                }
            }
            throw new Error(
                `Failed to update shipment method (HTTP ${res.status}).${details ? ` ${details}` : ''}`,
            );
        }

        const next = (res.data as any)?.data?.shipment_method;
        if (next === 'air' || next === 'sea' || next === null) {
            products.value = products.value.map((p) =>
                p.id === id ? { ...p, shipment_method: next } : p,
            );
        }
    } catch (e: unknown) {
        products.value = products.value.map((p) =>
            p.id === id ? { ...p, shipment_method: prev } : p,
        );
        throw e;
    }
}

async function toggleProductDiscontinued(id: string, isDiscontinued: boolean): Promise<void> {
    const prev = products.value.find((p) => p.id === id)?.is_discontinued ?? false;

    products.value = products.value.map((p) =>
        p.id === id ? { ...p, is_discontinued: isDiscontinued } : p,
    );
    try {
        const res = await api.patch(
            `/api/v1/products/${id}/discontinue`,
            { is_discontinued: isDiscontinued },
            { validateStatus: () => true },
        );
        if (res.status !== 200) {
            const anyData = res.data as any;
            const msgRaw: unknown = anyData?.message ?? anyData?.error ?? anyData?.errors;
            let details = '';
            if (typeof msgRaw === 'string') details = msgRaw.trim();
            else if (msgRaw !== null && msgRaw !== undefined) {
                try {
                    details = JSON.stringify(msgRaw);
                } catch {
                    details = String(msgRaw);
                }
            }
            throw new Error(
                `Failed to update discontinue product flag (HTTP ${res.status}).${details ? ` ${details}` : ''}`,
            );
        }

        const next = (res.data as any)?.data?.is_discontinued;
        if (typeof next === 'boolean') {
            products.value = products.value.map((p) =>
                p.id === id ? { ...p, is_discontinued: next } : p,
            );
        }
    } catch (e: unknown) {
        products.value = products.value.map((p) =>
            p.id === id ? { ...p, is_discontinued: prev } : p,
        );
        throw e;
    }
}

type JobBatchStatus = {
    id: string;
    name: string;
    total_jobs: number;
    pending_jobs: number;
    processed_jobs: number;
    failed_jobs: number;
    progress_percent: number;
    finished_at: string | null;
    cancelled_at: string | null;
};

const syncBatchId = ref<string | null>(null);
const syncBatchStatus = ref<JobBatchStatus | null>(null);
let syncBatchPollTimer: number | null = null;

const STATE_KEY = 'page_state:products';
const hydrating = ref(true);
const savedViews = ref<ProductsSavedView[]>([]);
const savedViewsBusy = ref(false);
const savedViewsError = ref<string | null>(null);
const activeSavedViewId = ref<string | null>(null);
const visibleColumns = ref<ProductsTableColumnKey[]>(defaultProductsTableVisibleColumns());

function captureListViewSnapshot(): ProductsListViewSnapshot {
    return cloneProductsListView({
        search: search.value,
        searchMode: searchMode.value,
        bulkSearchText: bulkSearchText.value,
        perPage: perPage.value,
        sortBy: isProductSortKey(sortBy.value) ? sortBy.value : 'received_date',
        sortDir: sortDir.value,
        selectedMainTypes: selectedMainTypes.value,
        selectedTypes: selectedTypes.value,
        selectedDepartments: selectedDepartments.value,
        selectedManufacturers: selectedManufacturers.value,
        selectedFranchises: selectedFranchises.value,
        selectedProductLines: selectedProductLines.value,
        selectedWorkshopShelves: selectedWorkshopShelves.value,
        selectedSublines: selectedSublines.value,
        selectedGrades: selectedGrades.value,
        selectedScales: selectedScales.value,
        selectedSeries: selectedSeries.value,
        selectedVendors: selectedVendors.value,
        selectedMissing: selectedMissing.value,
        selectedProductFlags: selectedProductFlags.value,
        selectedShipmentMethods: selectedShipmentMethods.value,
        readyFilter: readyFilter.value,
        publishedFilter: publishedFilter.value,
        archivedFilter: archivedFilter.value,
        storePreorderFilter: storePreorderFilter.value,
        availableMinFilter: availableMinFilter.value,
        availableMaxFilter: availableMaxFilter.value,
        notArrivedFilter: notArrivedFilter.value,
        notArrivedMinFilter: notArrivedMinFilter.value,
        notArrivedIncludeDraftOrders: notArrivedIncludeDraftOrders.value,
        missingLandedCostFilter: missingLandedCostFilter.value,
        hasLandedCostFilter: hasLandedCostFilter.value,
        reorderFilter: reorderFilter.value,
        reorderGtOne: reorderGtOne.value,
        sellingPriceMinFilter: sellingPriceMinFilter.value,
        sellingPriceMaxFilter: sellingPriceMaxFilter.value,
        purchaseOrderUuids: purchaseOrderUuids.value,
        poProductNovelty: poProductNovelty.value,
    });
}

function applyListViewSnapshot(snapshot: ProductsListViewSnapshot): void {
    search.value = snapshot.search;
    searchMode.value = snapshot.searchMode;
    bulkSearchText.value = snapshot.bulkSearchText;
    perPage.value = snapshot.perPage;
    page.value = 1;
    sortBy.value = isProductSortKey(snapshot.sortBy) ? snapshot.sortBy : 'received_date';
    sortDir.value = snapshot.sortDir;
    selectedMainTypes.value = [...snapshot.selectedMainTypes];
    selectedTypes.value = [...snapshot.selectedTypes];
    selectedDepartments.value = [...snapshot.selectedDepartments];
    selectedManufacturers.value = [...snapshot.selectedManufacturers];
    selectedFranchises.value = [...snapshot.selectedFranchises];
    selectedProductLines.value = [...snapshot.selectedProductLines];
    selectedWorkshopShelves.value = [...snapshot.selectedWorkshopShelves];
    selectedSublines.value = [...snapshot.selectedSublines];
    selectedGrades.value = [...snapshot.selectedGrades];
    selectedScales.value = [...snapshot.selectedScales];
    selectedSeries.value = [...snapshot.selectedSeries];
    selectedVendors.value = [...snapshot.selectedVendors];
    selectedMissing.value = [...snapshot.selectedMissing];
    selectedProductFlags.value = [...snapshot.selectedProductFlags];
    selectedShipmentMethods.value = [...snapshot.selectedShipmentMethods];
    readyFilter.value = snapshot.readyFilter;
    publishedFilter.value = snapshot.publishedFilter;
    archivedFilter.value = snapshot.archivedFilter;
    storePreorderFilter.value = snapshot.storePreorderFilter;
    availableMinFilter.value = snapshot.availableMinFilter;
    availableMaxFilter.value = snapshot.availableMaxFilter;
    notArrivedFilter.value = snapshot.notArrivedFilter;
    notArrivedMinFilter.value = snapshot.notArrivedMinFilter;
    notArrivedIncludeDraftOrders.value = snapshot.notArrivedIncludeDraftOrders;
    missingLandedCostFilter.value = snapshot.missingLandedCostFilter;
    hasLandedCostFilter.value = snapshot.hasLandedCostFilter;
    reorderFilter.value = snapshot.reorderFilter;
    reorderGtOne.value = snapshot.reorderGtOne;
    sellingPriceMinFilter.value = snapshot.sellingPriceMinFilter;
    sellingPriceMaxFilter.value = snapshot.sellingPriceMaxFilter;
    purchaseOrderUuids.value = [...snapshot.purchaseOrderUuids];
    poProductNovelty.value = snapshot.poProductNovelty;
}

const savedViewIsDirty = computed<boolean>(() => {
    const active = savedViews.value.find((view) => view.id === activeSavedViewId.value);
    if (!active) return false;
    return (
        !productsListViewsEqual(active.snapshot, captureListViewSnapshot()) ||
        !productsTableColumnsEqual(active.visibleColumns, visibleColumns.value)
    );
});

function applySavedView(id: string): void {
    const view = savedViews.value.find((item) => item.id === id);
    if (!view) return;
    applyListViewSnapshot(view.snapshot);
    visibleColumns.value = [...view.visibleColumns];
    activeSavedViewId.value = view.id;
    void clearListFilterQuery();
}

function replaceSavedView(view: ProductsSavedView): void {
    savedViews.value = sortProductsSavedViews([
        ...savedViews.value.filter(
            (item) => item.id !== view.id && item.name.toLowerCase() !== view.name.toLowerCase(),
        ),
        view,
    ]);
    activeSavedViewId.value = view.id;
}

function syncActiveSavedViewMatch(): void {
    const matchedView = findMatchingProductsSavedView(
        savedViews.value,
        captureListViewSnapshot(),
        productsListViewsEqual,
        visibleColumns.value,
    );
    if (matchedView) {
        activeSavedViewId.value = matchedView.id;
        return;
    }
    if (
        activeSavedViewId.value &&
        !savedViews.value.some((view) => view.id === activeSavedViewId.value)
    ) {
        activeSavedViewId.value = null;
    }
}

async function hydrateSharedSavedViews(): Promise<void> {
    savedViewsBusy.value = true;
    savedViewsError.value = null;
    try {
        const shared = await listProductSavedViews();
        savedViews.value = await importLocalProductSavedViews(shared);
        syncActiveSavedViewMatch();
    } catch (err) {
        savedViewsError.value = extractApiError(err);
    } finally {
        savedViewsBusy.value = false;
    }
}

async function saveCurrentView(name: string): Promise<void> {
    savedViewsBusy.value = true;
    savedViewsError.value = null;
    try {
        replaceSavedView(
            await upsertProductSavedViewRemote(
                name,
                captureListViewSnapshot(),
                visibleColumns.value,
            ),
        );
    } catch (err) {
        savedViewsError.value = extractApiError(err);
    } finally {
        savedViewsBusy.value = false;
    }
}

async function updateActiveSavedView(): Promise<void> {
    const active = savedViews.value.find((view) => view.id === activeSavedViewId.value);
    if (!active) return;
    savedViewsBusy.value = true;
    savedViewsError.value = null;
    try {
        replaceSavedView(
            await updateProductSavedViewRemote(
                active.id,
                active.name,
                captureListViewSnapshot(),
                visibleColumns.value,
            ),
        );
    } catch (err) {
        savedViewsError.value = extractApiError(err);
    } finally {
        savedViewsBusy.value = false;
    }
}

async function deleteActiveSavedView(id: string): Promise<void> {
    savedViewsBusy.value = true;
    savedViewsError.value = null;
    try {
        await deleteProductSavedViewRemote(id);
        savedViews.value = savedViews.value.filter((view) => view.id !== id);
        if (activeSavedViewId.value === id) {
            activeSavedViewId.value = null;
        }
    } catch (err) {
        savedViewsError.value = extractApiError(err);
    } finally {
        savedViewsBusy.value = false;
    }
}

async function clearListFilterQuery(): Promise<void> {
    const nextQuery = productsQueryWithoutListFilters(route.query);
    if (JSON.stringify(nextQuery) === JSON.stringify(route.query)) return;
    await router.replace({ path: route.path, query: nextQuery, hash: route.hash });
}

function stopSyncBatchPoll(): void {
    if (syncBatchPollTimer !== null) {
        window.clearInterval(syncBatchPollTimer);
        syncBatchPollTimer = null;
    }
}

async function pollSyncBatchOnce(): Promise<void> {
    if (!syncBatchId.value) return;
    try {
        const res = await api.get<{ ok: boolean; data: JobBatchStatus }>(
            `/api/v1/job-batches/${syncBatchId.value}`,
        );
        syncBatchStatus.value = res.data.data;
        if (res.data.data.finished_at || res.data.data.cancelled_at) {
            stopSyncBatchPoll();
            // Refresh products so missing-info badges/filters reflect the latest ingested content.
            void load({ silent: true });
        }
    } catch {
        // ignore transient polling failures
    }
}

async function startSyncBatchPoll(): Promise<void> {
    stopSyncBatchPoll();
    await pollSyncBatchOnce();
    const s = syncBatchStatus.value;
    if (s?.finished_at || s?.cancelled_at) {
        return;
    }
    syncBatchPollTimer = window.setInterval(() => void pollSyncBatchOnce(), 2000);
}

async function requestSyncMissing(): Promise<void> {
    syncMissingError.value = null;
    syncMissingMessage.value = null;
    syncMissingCount.value = null;
    syncMissingBusy.value = true;

    try {
        const res = await api.post<{
            ok: boolean;
            queued: number;
            dry_run: boolean;
            batch_id?: string | null;
        }>('/api/v1/products/sync-missing-info', {
            search: search.value.trim() || undefined,
            types: selectedTypes.value.length > 0 ? selectedTypes.value : undefined,
            vendors: selectedVendors.value.length > 0 ? selectedVendors.value : undefined,
            missing:
                selectedMissing.value.length > 0 && !selectedMissing.value.includes('ok')
                    ? selectedMissing.value
                    : undefined,
            dry_run: true,
        });

        syncMissingCount.value = res.data.queued;
        syncMissingOpen.value = true;
    } catch {
        syncMissingError.value = 'Failed to calculate missing info count.';
    } finally {
        syncMissingBusy.value = false;
    }
}

async function confirmSyncMissing(): Promise<void> {
    syncMissingBusy.value = true;
    syncMissingError.value = null;
    syncMissingMessage.value = null;

    try {
        const res = await api.post<{
            ok: boolean;
            queued: number;
            dry_run: boolean;
            batch_id?: string | null;
        }>('/api/v1/products/sync-missing-info', {
            search: search.value.trim() || undefined,
            types: selectedTypes.value.length > 0 ? selectedTypes.value : undefined,
            vendors: selectedVendors.value.length > 0 ? selectedVendors.value : undefined,
            missing:
                selectedMissing.value.length > 0 && !selectedMissing.value.includes('ok')
                    ? selectedMissing.value
                    : undefined,
            dry_run: false,
        });
        const batchId = res.data.batch_id ?? null;
        syncBatchId.value = batchId;
        syncBatchStatus.value = null;
        if (batchId) {
            try {
                window.localStorage.setItem('last_sync_batch_id', batchId);
            } catch {
                // ignore
            }
            void startSyncBatchPoll();
        }
        syncMissingMessage.value = `Queued ${res.data.queued} product(s) for sync.`;
        syncMissingOpen.value = false;
    } catch {
        syncMissingError.value = 'Failed to queue sync jobs.';
    } finally {
        syncMissingBusy.value = false;
    }
}

function onSortChange(next: ProductSortKey): void {
    if (sortBy.value === next) {
        sortDir.value = sortDir.value === 'asc' ? 'desc' : 'asc';
        return;
    }

    sortBy.value = next;
    sortDir.value = next === 'received_date' ? 'desc' : 'asc';
}

function onPageChange(next: number): void {
    page.value = Math.max(1, next);
}

const SINGLE_SEARCH_DEBOUNCE_MS = 750;

let filterTimer: number | null = null;
let searchTimer: number | null = null;

function queueProductsLoad(delayMs: number, timer: 'filter' | 'search'): void {
    if (hydrating.value) return;
    page.value = 1;
    if (filterTimer) window.clearTimeout(filterTimer);
    if (searchTimer) window.clearTimeout(searchTimer);
    filterTimer = null;
    searchTimer = null;
    const handle = window.setTimeout(() => void load(), delayMs);
    if (timer === 'search') {
        searchTimer = handle;
    } else {
        filterTimer = handle;
    }
}

function flushProductsSearchNow(): void {
    if (hydrating.value) return;
    if (filterTimer) window.clearTimeout(filterTimer);
    if (searchTimer) window.clearTimeout(searchTimer);
    filterTimer = null;
    searchTimer = null;
    page.value = 1;
    void load();
}

function onSingleSearchBlur(): void {
    if (searchTimer) {
        flushProductsSearchNow();
    }
}

watch(search, () => {
    if (hydrating.value || searchMode.value !== 'single') return;
    queueProductsLoad(SINGLE_SEARCH_DEBOUNCE_MS, 'search');
});

watch(
    [
        bulkSearchText,
        searchMode,
        perPage,
        selectedMainTypes,
        selectedTypes,
        selectedDepartments,
        selectedManufacturers,
        selectedFranchises,
        selectedProductLines,
        selectedWorkshopShelves,
        selectedSublines,
        selectedGrades,
        selectedScales,
        selectedSeries,
        selectedVendors,
        selectedMissing,
        selectedProductFlags,
        selectedShipmentMethods,
        readyFilter,
        publishedFilter,
        archivedFilter,
        storePreorderFilter,
        availableMinFilter,
        availableMaxFilter,
        notArrivedFilter,
        notArrivedMinFilter,
        notArrivedIncludeDraftOrders,
        missingLandedCostFilter,
        hasLandedCostFilter,
        reorderFilter,
        reorderGtOne,
        sellingPriceMinFilter,
        sellingPriceMaxFilter,
        sortBy,
        sortDir,
        purchaseOrderUuids,
        poProductNovelty,
    ],
    () => {
        if (hydrating.value) return;
        const delay = searchMode.value === 'bulk' ? 500 : 250;
        queueProductsLoad(delay, 'filter');
    },
);

watch(
    selectedMissing,
    () => {
        if (hydrating.value) return;
        // Make "OK (complete)" mutually exclusive with other flags.
        if (selectedMissing.value.includes('ok') && selectedMissing.value.length > 1) {
            selectedMissing.value = ['ok'];
            return;
        }
    },
    { deep: true },
);

watch(page, () => {
    if (hydrating.value) return;
    void load();
});

function applyDefaultListFilters(): void {
    applyListViewSnapshot(defaultProductsListView());
}

function applyProductsUrlFilterState(state: ProductsUrlFilterState): void {
    applyDefaultListFilters();
    activeTab.value = 'list';
    selectedMainTypes.value = [...state.mainTypes];
    selectedTypes.value = [...state.types];
    selectedDepartments.value = [...(state.departments ?? [])];
    selectedProductLines.value = [...(state.productLines ?? [])];
    selectedWorkshopShelves.value = [...(state.workshopShelves ?? [])];
    selectedGrades.value = [...(state.grades ?? [])];
    selectedSublines.value = [...(state.sublines ?? [])];
    selectedSeries.value = [...(state.seriesValues ?? [])];
    archivedFilter.value = state.archived;
    availableMinFilter.value = state.availableMin;
    availableMaxFilter.value = state.availableMax;
    notArrivedFilter.value = state.notArrived;
    notArrivedMinFilter.value = state.notArrivedMin;
    notArrivedIncludeDraftOrders.value = state.notArrivedIncludeDraftOrders;
    storePreorderFilter.value = state.storePreorder;
    missingLandedCostFilter.value = state.missingLandedCost;
    hasLandedCostFilter.value = state.hasLandedCost;
}

onMounted(() => {
    const urlFilters = parseProductsUrlFilterState(route.query);

    if (urlFilters) {
        applyProductsUrlFilterState(urlFilters);
    } else {
        const saved = loadPageState<Record<string, unknown>>(STATE_KEY);
        if (saved) {
            const snapshot = parseProductsListViewSnapshot(saved);
            if (snapshot) applyListViewSnapshot(snapshot);
            if (
                saved.activeTab === 'list' ||
                saved.activeTab === 'add' ||
                saved.activeTab === 'import' ||
                saved.activeTab === 'export'
            ) {
                activeTab.value = saved.activeTab;
            }
            if (typeof saved.page === 'number') page.value = saved.page;
            if (typeof saved.activeSavedViewId === 'string') {
                activeSavedViewId.value = saved.activeSavedViewId;
            }
            if (saved.visibleColumns !== undefined) {
                visibleColumns.value = parseProductsTableVisibleColumns(saved.visibleColumns);
            }
        }

        const qPo = route.query.purchase_order_uuid;
        if (typeof qPo === 'string' && qPo.trim() !== '') {
            purchaseOrderUuids.value = [qPo.trim()];
        }
        const qNovelty = route.query.po_product_novelty;
        if (qNovelty === 'all' || qNovelty === 'new' || qNovelty === 'existing') {
            poProductNovelty.value = qNovelty;
        }
        const qSearch = route.query.search;
        if (typeof qSearch === 'string' && qSearch.trim() !== '') {
            search.value = qSearch.trim();
        }
    }

    const searchTerms = parseRouteQuerySearchTerms(route.query);
    if (searchTerms.length > 0) {
        searchMode.value = 'bulk';
        bulkSearchText.value = searchTerms.join('\n');
        storePreorderFilter.value = 'all';
        reorderGtOne.value = false;
        reorderFilter.value = '';
    }

    void (async () => {
        await hydrateSharedSavedViews();
        hydrating.value = false;
        void loadFilterOptions();
        void loadDefaultStorePreorderDeposit();
        void load();
    })();

    try {
        const last = window.localStorage.getItem('last_sync_batch_id');
        if (last && !syncBatchId.value) {
            syncBatchId.value = last;
            void startSyncBatchPoll();
        }
    } catch {
        // ignore
    }
});

watch(activeTab, () => {
    if (activeTab.value !== 'list') {
        stopSyncBatchPoll();
    }
});

watch(
    () => route.hash,
    (hash) => {
        if (hydrating.value) return;
        const tab = tabFromHash(hash);
        if (!tab) return;
        activeTab.value = tab;
        void nextTick(() => {
            if (tab === 'import') {
                document.getElementById('import')?.scrollIntoView({ block: 'start' });
            }
        });
    },
    { immediate: true },
);

watch(
    [
        activeTab,
        search,
        searchMode,
        bulkSearchText,
        perPage,
        page,
        selectedMainTypes,
        selectedTypes,
        selectedDepartments,
        selectedManufacturers,
        selectedFranchises,
        selectedProductLines,
        selectedWorkshopShelves,
        selectedSublines,
        selectedGrades,
        selectedScales,
        selectedSeries,
        selectedVendors,
        selectedMissing,
        selectedProductFlags,
        selectedShipmentMethods,
        readyFilter,
        publishedFilter,
        archivedFilter,
        storePreorderFilter,
        availableMinFilter,
        availableMaxFilter,
        notArrivedFilter,
        notArrivedMinFilter,
        notArrivedIncludeDraftOrders,
        missingLandedCostFilter,
        hasLandedCostFilter,
        reorderFilter,
        reorderGtOne,
        sellingPriceMinFilter,
        sellingPriceMaxFilter,
        sortBy,
        sortDir,
        purchaseOrderUuids,
        poProductNovelty,
        visibleColumns,
    ],
    () => {
        if (hydrating.value) return;
        if (isProductsFiltersFromUrl(route.query)) return;
        const match = findMatchingProductsSavedView(
            savedViews.value,
            captureListViewSnapshot(),
            productsListViewsEqual,
            visibleColumns.value,
        );
        if (match) activeSavedViewId.value = match.id;
        savePageState(STATE_KEY, {
            ...captureListViewSnapshot(),
            activeTab: activeTab.value,
            page: page.value,
            activeSavedViewId: activeSavedViewId.value,
            visibleColumns: visibleColumns.value,
        });
    },
    { deep: true },
);

function resetListState(): void {
    clearPageState(STATE_KEY);
    applyDefaultListFilters();
    visibleColumns.value = defaultProductsTableVisibleColumns();
    activeSavedViewId.value = null;
    void clearListFilterQuery();
    void load();
}
</script>

<template>
    <section class="space-y-4">
        <div class="flex items-start justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold">Products</h1>
                <p class="mt-1 text-sm text-slate-600">
                    Products currently stored in the database.
                </p>
            </div>
            <div class="flex flex-wrap items-center justify-end gap-2">
                <ProductsSavedViewsBar
                    :views="savedViews"
                    :active-view-id="activeSavedViewId"
                    :is-dirty="savedViewIsDirty"
                    :busy="savedViewsBusy"
                    @apply="applySavedView"
                    @save="saveCurrentView"
                    @update="updateActiveSavedView"
                    @delete="deleteActiveSavedView"
                />
                <button
                    class="inline-flex items-center justify-center rounded-md border border-slate-200 bg-white px-3 py-2 text-sm font-medium text-slate-900 transition hover:bg-slate-50 disabled:opacity-50"
                    type="button"
                    :disabled="loading"
                    @click="resetListState"
                    data-testid="products-reset-filters-button"
                >
                    Reset filters
                </button>
                <button
                    class="inline-flex items-center justify-center rounded-md border border-slate-200 bg-white px-3 py-2 text-sm font-medium text-slate-900 transition hover:bg-slate-50 disabled:opacity-50"
                    type="button"
                    :disabled="loading"
                    @click="load"
                >
                    Refresh
                </button>
            </div>
        </div>

        <div
            v-if="savedViewsError"
            class="rounded-md border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-800"
            data-testid="products-saved-views-error"
        >
            {{ savedViewsError }}
        </div>

        <div
            v-if="error"
            class="rounded-md border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-800"
            data-testid="products-error"
        >
            {{ error }}
        </div>

        <div class="rounded-lg border border-slate-200 bg-white">
            <div class="border-b border-slate-200 bg-slate-50 px-3 pt-2">
                <div
                    class="flex flex-wrap items-end gap-2"
                    role="tablist"
                    aria-label="Product tools"
                >
                    <button
                        class="-mb-px rounded-t-md border px-3 py-2 text-sm font-medium transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-slate-400"
                        role="tab"
                        type="button"
                        :aria-selected="activeTab === 'list'"
                        :class="
                            activeTab === 'list'
                                ? 'border-slate-200 border-b-white bg-white text-slate-900'
                                : 'border-transparent text-slate-600 hover:text-slate-900'
                        "
                        @click="setActiveTab('list')"
                    >
                        Products
                    </button>
                    <button
                        class="-mb-px rounded-t-md border px-3 py-2 text-sm font-medium transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-slate-400"
                        role="tab"
                        type="button"
                        :aria-selected="activeTab === 'add'"
                        :class="
                            activeTab === 'add'
                                ? 'border-slate-200 border-b-white bg-white text-slate-900'
                                : 'border-transparent text-slate-600 hover:text-slate-900'
                        "
                        @click="setActiveTab('add')"
                    >
                        Add
                    </button>
                    <button
                        class="-mb-px rounded-t-md border px-3 py-2 text-sm font-medium transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-slate-400"
                        role="tab"
                        type="button"
                        :aria-selected="activeTab === 'import'"
                        :class="
                            activeTab === 'import'
                                ? 'border-slate-200 border-b-white bg-white text-slate-900'
                                : 'border-transparent text-slate-600 hover:text-slate-900'
                        "
                        @click="setActiveTab('import')"
                    >
                        Import
                    </button>
                    <button
                        class="-mb-px rounded-t-md border px-3 py-2 text-sm font-medium transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-slate-400"
                        role="tab"
                        type="button"
                        :aria-selected="activeTab === 'export'"
                        :class="
                            activeTab === 'export'
                                ? 'border-slate-200 border-b-white bg-white text-slate-900'
                                : 'border-transparent text-slate-600 hover:text-slate-900'
                        "
                        @click="setActiveTab('export')"
                    >
                        Export
                    </button>
                </div>
            </div>

            <div class="p-4">
                <div v-show="activeTab === 'list'" class="space-y-4">
                    <div class="rounded-lg border border-slate-200 bg-white p-4">
                        <div class="grid grid-cols-1 gap-3 md:grid-cols-4 md:items-end">
                            <div class="md:col-span-2">
                                <div class="flex items-end justify-between gap-2">
                                    <label
                                        class="block text-xs font-semibold uppercase tracking-wide text-slate-600"
                                    >
                                        Search
                                    </label>
                                    <div class="flex items-center gap-1 text-xs">
                                        <button
                                            type="button"
                                            class="rounded-md border px-2 py-1 font-semibold"
                                            data-testid="products-search-single"
                                            :class="
                                                searchMode === 'single'
                                                    ? 'border-slate-300 bg-slate-900 text-white'
                                                    : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50'
                                            "
                                            @click="searchMode = 'single'"
                                        >
                                            Single
                                        </button>
                                        <button
                                            type="button"
                                            class="rounded-md border px-2 py-1 font-semibold"
                                            data-testid="products-search-bulk"
                                            :class="
                                                searchMode === 'bulk'
                                                    ? 'border-slate-300 bg-slate-900 text-white'
                                                    : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50'
                                            "
                                            @click="searchMode = 'bulk'"
                                        >
                                            Bulk
                                        </button>
                                    </div>
                                </div>

                                <input
                                    v-if="searchMode === 'single'"
                                    v-model="search"
                                    class="mt-1 w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm text-slate-900"
                                    type="text"
                                    placeholder="Search SKU / barcode / name… (Enter)"
                                    @keydown.enter.prevent="flushProductsSearchNow"
                                    @blur="onSingleSearchBlur"
                                />

                                <div v-else class="mt-1">
                                    <textarea
                                        v-model="bulkSearchText"
                                        rows="6"
                                        class="w-full rounded-md border border-slate-200 bg-white px-3 py-2 font-mono text-xs text-slate-900"
                                        placeholder="Paste SKUs / barcodes / names… one per line"
                                        data-testid="products-bulk-textarea"
                                    />
                                    <div
                                        class="mt-2 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-600"
                                    >
                                        <div>
                                            {{ bulkSearchTerms.length }} line(s) · union of matches
                                        </div>
                                        <div class="flex items-center gap-2">
                                            <button
                                                type="button"
                                                class="rounded-md border border-slate-200 bg-white px-2 py-1 font-semibold text-slate-700 hover:bg-slate-50"
                                                :disabled="loading"
                                                @click="bulkSearchText = ''"
                                            >
                                                Clear
                                            </button>
                                            <button
                                                type="button"
                                                class="rounded-md bg-slate-900 px-2 py-1 font-semibold text-white hover:bg-slate-800 disabled:opacity-50"
                                                :disabled="loading || bulkSearchTerms.length === 0"
                                                @click="load"
                                                data-testid="products-bulk-search"
                                            >
                                                Search list
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <MultiSelectFilter
                                v-model="selectedDepartments"
                                label="Department"
                                :options="departmentOptions"
                                placeholder="All departments"
                                test-id="products-filter-department"
                            />

                            <MultiSelectFilter
                                v-model="selectedManufacturers"
                                label="Manufacturer"
                                :options="manufacturerOptions"
                                placeholder="All manufacturers"
                                test-id="products-filter-manufacturer"
                            />

                            <MultiSelectFilter
                                v-model="selectedFranchises"
                                label="Franchise"
                                :options="franchiseOptions"
                                placeholder="All franchises"
                                test-id="products-filter-franchise"
                            />

                            <MultiSelectFilter
                                v-model="selectedProductLines"
                                label="Product line"
                                :options="productLineOptions"
                                placeholder="All product lines"
                                test-id="products-filter-product-line"
                            />

                            <MultiSelectFilter
                                v-model="selectedSublines"
                                label="Subline"
                                :options="sublineOptions"
                                placeholder="All sublines"
                                test-id="products-filter-subline"
                            />

                            <MultiSelectFilter
                                v-model="selectedGrades"
                                label="Grade"
                                :options="gradeOptions"
                                placeholder="All grades"
                                test-id="products-filter-grade"
                            />

                            <MultiSelectFilter
                                v-model="selectedScales"
                                label="Scale"
                                :options="scaleOptions"
                                placeholder="All scales"
                                test-id="products-filter-scale"
                            />

                            <MultiSelectFilter
                                v-model="selectedSeries"
                                label="Series"
                                :options="seriesOptions"
                                placeholder="All series"
                                test-id="products-filter-series"
                            />

                            <MultiSelectFilter
                                v-model="selectedVendors"
                                label="Vendor"
                                :options="vendorOptions"
                                placeholder="All vendors"
                            />

                            <MultiSelectFilter
                                v-model="purchaseOrderUuids"
                                label="PO"
                                :options="purchaseOrderOptions"
                                placeholder="All POs"
                                test-id="products-filter-po"
                            />

                            <div>
                                <label
                                    for="po-product-novelty"
                                    class="block text-xs font-semibold uppercase tracking-wide text-slate-600"
                                    >PO novelty</label
                                >
                                <select
                                    id="po-product-novelty"
                                    v-model="poProductNovelty"
                                    class="mt-1 w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm"
                                    data-testid="products-filter-po-novelty"
                                >
                                    <option
                                        v-for="opt in poNoveltyOptions"
                                        :key="opt.value"
                                        :value="opt.value"
                                    >
                                        {{ opt.label }}
                                    </option>
                                </select>
                            </div>

                            <MultiSelectFilter
                                v-model="selectedMissing"
                                label="Missing info"
                                :options="missingOptions"
                                placeholder="Any"
                            />

                            <MultiSelectFilter
                                v-model="selectedProductFlags"
                                label="Product flags"
                                :options="productFlagOptions"
                                placeholder="Any"
                                test-id="products-filter-product-flags"
                            />

                            <MultiSelectFilter
                                v-model="selectedShipmentMethods"
                                label="Shipment"
                                :options="shipmentMethodOptions"
                                placeholder="Any"
                                test-id="products-filter-shipment-methods"
                            />

                            <div>
                                <label
                                    for="products-ready-filter"
                                    class="block text-xs font-semibold uppercase tracking-wide text-slate-600"
                                    >Ready</label
                                >
                                <select
                                    id="products-ready-filter"
                                    v-model="readyFilter"
                                    class="mt-1 w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm"
                                    data-testid="products-filter-ready"
                                >
                                    <option
                                        v-for="opt in readyOptions"
                                        :key="opt.value"
                                        :value="opt.value"
                                    >
                                        {{ opt.label }}
                                    </option>
                                </select>
                            </div>

                            <div>
                                <label
                                    for="products-archived-filter"
                                    class="block text-xs font-semibold uppercase tracking-wide text-slate-600"
                                    >Archived</label
                                >
                                <select
                                    id="products-archived-filter"
                                    v-model="archivedFilter"
                                    class="mt-1 w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm"
                                    data-testid="products-filter-archived"
                                >
                                    <option
                                        v-for="opt in archivedOptions"
                                        :key="opt.value"
                                        :value="opt.value"
                                    >
                                        {{ opt.label }}
                                    </option>
                                </select>
                            </div>

                            <div>
                                <label
                                    for="products-store-preorder-filter"
                                    class="block text-xs font-semibold uppercase tracking-wide text-slate-600"
                                    >Store preorders</label
                                >
                                <select
                                    id="products-store-preorder-filter"
                                    v-model="storePreorderFilter"
                                    class="mt-1 w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm"
                                    data-testid="products-filter-store-preorder"
                                >
                                    <option
                                        v-for="opt in storePreorderOptions"
                                        :key="opt.value"
                                        :value="opt.value"
                                    >
                                        {{ opt.label }}
                                    </option>
                                </select>
                            </div>

                            <div>
                                <label
                                    for="products-published-filter"
                                    class="block text-xs font-semibold uppercase tracking-wide text-slate-600"
                                    >Published</label
                                >
                                <select
                                    id="products-published-filter"
                                    v-model="publishedFilter"
                                    class="mt-1 w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm"
                                    data-testid="products-filter-published"
                                >
                                    <option
                                        v-for="opt in publishedOptions"
                                        :key="opt.value"
                                        :value="opt.value"
                                    >
                                        {{ opt.label }}
                                    </option>
                                </select>
                            </div>

                            <div>
                                <label
                                    class="block text-xs font-semibold uppercase tracking-wide text-slate-600"
                                    >Available</label
                                >
                                <div class="mt-1 grid grid-cols-2 gap-2">
                                    <input
                                        id="products-filter-available-min"
                                        v-model="availableMinFilter"
                                        type="text"
                                        inputmode="numeric"
                                        pattern="[0-9]*"
                                        class="w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm"
                                        placeholder="Min"
                                        data-testid="products-filter-available-min"
                                    />
                                    <input
                                        id="products-filter-available-max"
                                        v-model="availableMaxFilter"
                                        type="text"
                                        inputmode="numeric"
                                        pattern="[0-9]*"
                                        class="w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm"
                                        placeholder="Max"
                                        data-testid="products-filter-available-max"
                                    />
                                </div>
                            </div>

                            <div>
                                <label
                                    for="products-filter-not-arrived"
                                    class="block text-xs font-semibold uppercase tracking-wide text-slate-600"
                                    >Not arrived</label
                                >
                                <input
                                    id="products-filter-not-arrived"
                                    v-model="notArrivedFilter"
                                    type="text"
                                    inputmode="numeric"
                                    pattern="[0-9]*"
                                    class="mt-1 w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm"
                                    placeholder="Any"
                                    data-testid="products-filter-not-arrived"
                                />
                                <label
                                    class="mt-2 inline-flex items-center gap-2 text-xs text-slate-700"
                                >
                                    <input
                                        v-model="notArrivedIncludeDraftOrders"
                                        type="checkbox"
                                        class="h-4 w-4 rounded border-slate-300"
                                        data-testid="products-filter-not-arrived-include-draft"
                                    />
                                    Include draft POs
                                </label>
                            </div>

                            <div>
                                <label
                                    for="products-filter-reorder"
                                    class="block text-xs font-semibold uppercase tracking-wide text-slate-600"
                                    >Reorder</label
                                >
                                <input
                                    id="products-filter-reorder"
                                    v-model="reorderFilter"
                                    type="text"
                                    inputmode="numeric"
                                    pattern="[0-9]*"
                                    class="mt-1 w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm"
                                    placeholder="Any"
                                    data-testid="products-filter-reorder"
                                />
                                <label
                                    class="mt-2 inline-flex items-center gap-2 text-xs text-slate-700"
                                >
                                    <input
                                        v-model="reorderGtOne"
                                        type="checkbox"
                                        class="h-4 w-4 rounded border-slate-300 text-slate-900"
                                        data-testid="products-filter-reorder-gt-one"
                                    />
                                    <span>Only reorder &ge; 1</span>
                                </label>
                            </div>

                            <div>
                                <label
                                    class="block text-xs font-semibold uppercase tracking-wide text-slate-600"
                                    >Selling price</label
                                >
                                <div class="mt-1 grid grid-cols-2 gap-2">
                                    <input
                                        id="products-filter-selling-price-min"
                                        v-model="sellingPriceMinFilter"
                                        type="text"
                                        inputmode="decimal"
                                        class="w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm"
                                        placeholder="Min"
                                        data-testid="products-filter-selling-price-min"
                                    />
                                    <input
                                        id="products-filter-selling-price-max"
                                        v-model="sellingPriceMaxFilter"
                                        type="text"
                                        inputmode="decimal"
                                        class="w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm"
                                        placeholder="Max"
                                        data-testid="products-filter-selling-price-max"
                                    />
                                </div>
                            </div>

                            <div>
                                <label
                                    class="block text-xs font-semibold uppercase tracking-wide text-slate-600"
                                    >Per page</label
                                >
                                <select
                                    v-model.number="perPage"
                                    class="mt-1 w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm"
                                >
                                    <option :value="25">25</option>
                                    <option :value="50">50</option>
                                    <option :value="100">100</option>
                                    <option :value="200">200</option>
                                    <option :value="500">500</option>
                                    <option :value="1000">1000</option>
                                </select>
                            </div>
                        </div>

                        <div
                            class="mt-3 flex flex-col gap-2 text-sm text-slate-600 md:flex-row md:items-center md:justify-between"
                        >
                            <div>
                                Showing
                                <span class="font-medium text-slate-900">{{
                                    products.length
                                }}</span>
                                of
                                <span class="font-medium text-slate-900">{{ total }}</span>
                            </div>

                            <div class="flex flex-col gap-2 md:flex-row md:items-center">
                                <button
                                    class="inline-flex items-center justify-center rounded-md border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-900 transition hover:bg-slate-50 disabled:opacity-50"
                                    type="button"
                                    :disabled="loading || total === 0"
                                    data-testid="products-export-filtered-button"
                                    @click="downloadFilteredExport"
                                >
                                    Export filtered results ({{ total }})
                                </button>
                                <div v-if="syncMissingError" class="text-rose-700">
                                    {{ syncMissingError }}
                                </div>
                                <div v-if="syncMissingMessage" class="text-emerald-700">
                                    {{ syncMissingMessage }}
                                </div>
                                <a
                                    class="text-xs font-semibold text-slate-900 underline"
                                    href="/sync-progress"
                                >
                                    Sync progress
                                </a>
                                <div
                                    v-if="syncBatchId && syncBatchStatus"
                                    class="flex items-center gap-2 text-slate-700"
                                >
                                    <div class="w-40 overflow-hidden rounded-full bg-slate-200">
                                        <div
                                            class="h-2 bg-slate-900"
                                            :style="{
                                                width: `${syncBatchStatus.progress_percent}%`,
                                            }"
                                        />
                                    </div>
                                    <div class="tabular-nums text-xs">
                                        {{ syncBatchStatus.progress_percent }}% ({{
                                            syncBatchStatus.processed_jobs
                                        }}/{{ syncBatchStatus.total_jobs }})
                                        <span
                                            v-if="syncBatchStatus.failed_jobs > 0"
                                            class="text-rose-700"
                                        >
                                            · failed {{ syncBatchStatus.failed_jobs }}
                                        </span>
                                    </div>
                                    <a
                                        class="text-xs font-semibold text-slate-900 underline"
                                        :href="`/sync-progress?batch_id=${encodeURIComponent(syncBatchId)}`"
                                    >
                                        Open
                                    </a>
                                </div>
                                <button
                                    class="rounded-md border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-900 transition hover:bg-slate-50 disabled:opacity-50"
                                    type="button"
                                    :disabled="loading || syncMissingBusy"
                                    @click="requestSyncMissing"
                                >
                                    {{ syncMissingBusy ? 'Checking…' : 'Sync missing PDP info' }}
                                </button>
                            </div>
                        </div>
                    </div>

                    <ProductsTable
                        v-model:visible-columns="visibleColumns"
                        :loading="loading"
                        :products="products"
                        :total-matching="total"
                        :selection-scope-key="selectionScopeKey"
                        :sort-by="sortBy"
                        :sort-dir="sortDir"
                        :on-sort-change="onSortChange"
                        :urgent-filter="urgentFilter"
                        :on-urgent-filter-change="onUrgentFilterChange"
                        :on-refresh="load"
                        :on-bulk-delete="bulkDelete"
                        :on-bulk-archive="bulkArchive"
                        :on-bulk-plamod-stock-watch="bulkPlamodStockWatch"
                        :on-bulk-update="bulkUpdate"
                        :on-bulk-rename-plamod-assets="bulkRenamePlamodAssets"
                        :on-bulk-export-selected="bulkExportSelected"
                        :on-bulk-recrawl-selected="bulkRecrawlSelected"
                        :on-bulk-push-shopify-selected="bulkPushShopifySelected"
                        :on-bulk-open-store-preorders="bulkOpenStorePreorders"
                        :default-store-preorder-deposit-percent="defaultStorePreorderDepositPercent"
                        :on-create-draft-purchase-order="
                            createDraftPurchaseOrderFromSelectedProducts
                        "
                        :on-update="updateProduct"
                        :on-update-available="updateProductAvailable"
                        :on-update-hold="updateProductHold"
                        :on-update-maintain="updateProductMaintain"
                        :on-toggle-ready="toggleProductReady"
                        :on-toggle-latest-arrival="toggleProductLatestArrival"
                        :on-toggle-critical="toggleProductCritical"
                        :on-toggle-urgent="toggleProductUrgent"
                        :on-toggle-discontinue="toggleProductDiscontinued"
                        :on-toggle-hazardous-shipment="toggleProductHazardousShipment"
                        :on-update-shipment-method="updateProductShipmentMethod"
                        :on-select-all-matching="selectAllMatchingIds"
                        :on-open-plamod="openPlamodDrawer"
                        :on-open-po-lines="openPoLinesDrawer"
                        :on-open-demand="openDemandDialog"
                        @selling-price-saved="onProductSellingPriceSaved"
                        :vendor-options="catalogValues(vendorOptions)"
                        :main-type-options="mainTypeOptions.map((v) => v.value)"
                        :type-options="typeOptions.map((v) => v.value)"
                        :department-options="catalogValues(departmentOptions)"
                        :manufacturer-options="catalogValues(manufacturerOptions)"
                        :franchise-options="catalogValues(franchiseOptions)"
                        :product-line-options="catalogValues(productLineOptions)"
                        :grade-options="catalogValues(gradeOptions)"
                        :scale-options="catalogValues(scaleOptions)"
                        :series-options="catalogValues(seriesOptions)"
                    />

                    <PaginationControls
                        v-if="!isBulkActive"
                        :current-page="currentPage"
                        :last-page="lastPage"
                        :total="total"
                        :on-change="onPageChange"
                    />
                </div>

                <AddProductForm
                    v-show="activeTab === 'add'"
                    :busy="creating"
                    :error="createError"
                    :message="createMessage"
                    :on-create="create"
                    :vendor-options="catalogValues(vendorOptions)"
                    :main-type-options="mainTypeOptions.map((v) => v.value)"
                    :type-options="typeOptions.map((v) => v.value)"
                    :department-options="catalogValues(departmentOptions)"
                    :manufacturer-options="catalogValues(manufacturerOptions)"
                    :franchise-options="catalogValues(franchiseOptions)"
                    :product-line-options="catalogValues(productLineOptions)"
                    :embedded="true"
                />
                <ImportProductsCard v-show="activeTab === 'import'" :embedded="true" />
                <div v-show="activeTab === 'import'" class="mt-4">
                    <ImportInventoryCard :embedded="true" />
                </div>
                <div v-show="activeTab === 'import'" class="mt-4">
                    <ImportInventoryQuantityOverrideCard :embedded="true" />
                </div>
                <div v-show="activeTab === 'import'" class="mt-4">
                    <ImportHandlesCard :embedded="true" />
                </div>

                <div v-show="activeTab === 'export'" class="space-y-4">
                    <ReplenishmentExportCard />

                    <div class="grid gap-3 md:grid-cols-3">
                        <div class="rounded-lg border border-slate-200 bg-white p-4">
                            <div class="text-sm font-semibold text-slate-900">Shopify import</div>
                            <div class="mt-1 text-sm text-slate-600">
                                Generate a Shopify CSV for products that are ready to publish. Uses
                                the product’s “Published on Shopify” field.
                            </div>

                            <div class="mt-3 max-w-sm">
                                <label
                                    class="block text-xs font-semibold tracking-wide text-slate-600"
                                    >Format</label
                                >
                                <select
                                    v-model="exportFormat"
                                    class="mt-1 w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm"
                                >
                                    <option value="shopify">Shopify (CSV + description)</option>
                                    <option value="shopify_no_inventory">
                                        Shopify (CSV + description, no inventory)
                                    </option>
                                </select>
                            </div>

                            <div class="mt-3 text-xs text-slate-600">
                                Note: Export includes only products with a selling price set.
                            </div>

                            <button
                                class="mt-3 inline-flex w-full items-center justify-center rounded-md bg-slate-900 px-4 py-2 text-sm font-medium text-white transition hover:bg-slate-800"
                                type="button"
                                @click="downloadExport"
                            >
                                Export for Shopify (CSV + description)
                            </button>
                        </div>

                        <div class="rounded-lg border border-slate-200 bg-white p-4">
                            <div class="text-sm font-semibold text-slate-900">Operations</div>
                            <div class="mt-1 text-sm text-slate-600">
                                Review current sellable inventory. Exports only products with
                                barcodes; sorted by Type then SKU.
                            </div>

                            <button
                                class="mt-3 inline-flex w-full items-center justify-center rounded-md border border-slate-200 bg-white px-4 py-2 text-sm font-medium text-slate-900 transition hover:bg-slate-50"
                                type="button"
                                @click="downloadBarcodedProductsCsv"
                            >
                                Export current inventory (CSV)
                            </button>
                        </div>

                        <div class="rounded-lg border border-slate-200 bg-white p-4">
                            <div class="text-sm font-semibold text-slate-900">Data cleanup</div>
                            <div class="mt-1 text-sm text-slate-600">
                                Find products that need fixes before publishing or scanning at
                                fulfillment.
                            </div>

                            <button
                                class="mt-3 inline-flex w-full items-center justify-center rounded-md border border-slate-200 bg-white px-4 py-2 text-sm font-medium text-slate-900 transition hover:bg-slate-50"
                                type="button"
                                @click="downloadMissingBarcodeCsv"
                            >
                                Export missing barcodes (CSV)
                            </button>
                        </div>
                    </div>

                    <ShopifyContentExportCard />

                    <div class="rounded-lg border border-slate-200 bg-white p-4">
                        <div
                            class="flex flex-col gap-3 md:flex-row md:items-start md:justify-between"
                        >
                            <div>
                                <div class="text-sm font-semibold text-slate-900">
                                    Products missing selling price
                                </div>
                                <div class="mt-1 text-sm text-slate-600">
                                    These are excluded from the Shopify export.
                                </div>
                            </div>
                            <button
                                type="button"
                                class="inline-flex items-center justify-center rounded-md border border-slate-200 bg-white px-4 py-2 text-sm font-medium text-slate-900 transition hover:bg-slate-50 disabled:opacity-50"
                                :disabled="missingSellingPriceLoading"
                                @click="loadMissingSellingPrice"
                            >
                                {{ missingSellingPriceLoading ? 'Loading…' : 'Refresh list' }}
                            </button>
                        </div>

                        <div
                            v-if="missingSellingPriceError"
                            class="mt-3 rounded-md border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-800"
                        >
                            {{ missingSellingPriceError }}
                        </div>

                        <div v-else class="mt-3 text-sm text-slate-700">
                            <div class="text-slate-600">
                                {{ missingSellingPriceItems.length }} product(s)
                            </div>

                            <div
                                v-if="missingSellingPriceItems.length > 0"
                                class="mt-3 overflow-x-auto rounded-md border border-slate-200"
                            >
                                <table class="min-w-full divide-y divide-slate-200 text-sm">
                                    <thead class="bg-slate-50">
                                        <tr
                                            class="text-left text-xs font-semibold uppercase tracking-wide text-slate-600"
                                        >
                                            <th class="px-3 py-2">Product</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100">
                                        <tr
                                            v-for="p in missingSellingPriceItems"
                                            :key="p.id"
                                            class="hover:bg-slate-50"
                                        >
                                            <td class="px-3 py-2">
                                                <div
                                                    class="max-w-[40rem] truncate font-medium text-slate-900"
                                                    :title="p.description"
                                                >
                                                    {{ p.description }}
                                                </div>
                                                <div
                                                    class="mt-0.5 flex flex-wrap gap-x-3 text-xs text-slate-600"
                                                >
                                                    <span class="font-mono">{{ p.sku }}</span>
                                                    <span class="font-mono">{{
                                                        p.barcode ?? '—'
                                                    }}</span>
                                                </div>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <PlamodDrawer
            :open="plamodDrawerOpen"
            :product-id="plamodDrawerProductId"
            :product-sku="plamodDrawerProductSku"
            :product-name="plamodDrawerProductName"
            :product-price="plamodDrawerProductPrice"
            :on-close="closePlamodDrawer"
        />

        <ProductPoLinesDrawer
            :open="poLinesOpen"
            :product-id="poLinesProductId"
            :product-sku="poLinesProductSku"
            :product-name="poLinesProductName"
            @close="closePoLinesDrawer"
        />

        <ProductDemandDetailDialog
            :open="demandDialogOpen"
            :product-id="demandProductId"
            @close="closeDemandDialog"
        />

        <ConfirmDialog
            :open="syncMissingOpen"
            title="Sync missing PDP info"
            :message="`Queue sync jobs for ${syncMissingCount ?? 0} product(s) missing PDP info?`"
            confirm-text="Queue sync"
            :busy="syncMissingBusy"
            @cancel="syncMissingOpen = false"
            @confirm="confirmSyncMissing"
        />
    </section>
</template>
