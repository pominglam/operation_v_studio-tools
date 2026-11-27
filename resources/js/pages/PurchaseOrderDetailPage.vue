<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import InventoryCheckApplyDialog from '../components/inventory/InventoryCheckApplyDialog.vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import { isAxiosError } from 'axios';
import { api, extractApiError } from '../lib/api';
import { formatTorontoDateTime } from '../lib/datetime';
import { formatMoney2, formatMoney2OrEmpty, parseMoney } from '../lib/money';
import { mergeVendorOption, vendorChoicesIncludingDraft } from '../lib/productVendorOptions';
import { shopifyOrderAllTimeFromDate } from '../lib/shopifyOrders';
import { parseShipmentTrackingNumbers } from '../lib/shipmentTracking';
import { useShipmentTrackingResolution } from '../composables/useShipmentTrackingResolution';
import BulkUpdatePoItemsDialog, {
    type PoItemsBulkChanges,
} from '../components/purchaseOrders/BulkUpdatePoItemsDialog.vue';
import PoWaterDecalPromoteDialog, {
    type WaterDecalPromoteRow,
} from '../components/purchaseOrders/PoWaterDecalPromoteDialog.vue';
import PoWorkflowSetPricesDialog, {
    type PoSetPriceOverride,
    type PoSetPricePreview,
} from '../components/purchaseOrders/PoWorkflowSetPricesDialog.vue';
import PoWorkflowExportShopifyDialog, {
    type PoExportShopifyPreview,
    type PoExportShopifyPushSummary,
} from '../components/purchaseOrders/PoWorkflowExportShopifyDialog.vue';
import PoWorkflowPullHandlesDialog, {
    type PoPullHandlesPreview,
    type PoPullHandlesSummary,
} from '../components/purchaseOrders/PoWorkflowPullHandlesDialog.vue';
import PoWorkflowPushInventoryDialog, {
    type PoPushInventoryPreview,
    type PoPushInventorySummary,
} from '../components/purchaseOrders/PoWorkflowPushInventoryDialog.vue';
import PoWorkflowMarkPublishedDialog from '../components/purchaseOrders/PoWorkflowMarkPublishedDialog.vue';
import BulkPushShopifyDialog, {
    type BulkPushShopifyPreview,
    type ShopifyProductPushOptions,
} from '../components/products/BulkPushShopifyDialog.vue';
import PoImportPreviewDialog, {
    type PoImportPreview,
} from '../components/purchaseOrders/PoImportPreviewDialog.vue';
import { isPmBrokerVendor } from '../composables/purchaseOrders/pmBrokerVendor';
import BulkExportDialog, {
    type ProductsBulkExportType,
} from '../components/products/BulkExportDialog.vue';
import BulkRecrawlDialog, {
    type ProductsRecrawlSource,
} from '../components/products/BulkRecrawlDialog.vue';
import ImportHandlesCard from '../components/products/ImportHandlesCard.vue';
import ImportInventoryQuantityOverrideCard from '../components/products/ImportInventoryQuantityOverrideCard.vue';
import ProductPoLinesDrawer from '../components/products/ProductPoLinesDrawer.vue';
import PoSellingPriceHistoryPanel, {
    type PoSellingPriceHistoryEntry,
} from '../components/purchaseOrders/PoSellingPriceHistoryPanel.vue';
import {
    poItemSortHeaderClass,
    poItemSortIndicator,
    sortPoItems,
    type PoItemSortKey,
} from '../lib/poItemsSort';

type PurchaseOrderItem = {
    id: number;
    product_id: string | null;
    product_name: string | null;
    product_barcode: string | null;
    product_handle: string | null;
    product_vendor: string | null;
    product_vendor_missing?: boolean;
    sku: string;
    vendor: string;
    shipment_method: 'air' | 'sea' | null;
    shipment_method_effective: 'air' | 'sea' | null;
    unit_cost: string | null;
    shipping_per_unit: string | null;
    qty_ordered: number | null;
    qty_shipped: number | null;
    qty_received: number | null;
    qty_damaged: number;
    store_preorder_unfulfilled_qty?: number;
    qty_applied_to_inventory: number;
    available: number | null;
    maintain: number | null;
    not_arrived: number | null;
    reorder: number | null;
    total_ordered: number | null;
    total_sold: number | null;
    latest_landed_unit_cost: string | null;
    selling_price: string | null;
    multiplier: string | null;
};

type InventoryCheckPickRow = {
    id: string;
    name: string | null;
    source: string | null;
    workflow_state?: string | null;
    created_by_role?: string | null;
    created_at: string | null;
    counts: {
        items: number;
        matched: number;
        unmatched: number;
        ambiguous: number;
        applied: number;
    };
};

type ApplyInventoryCheckWarning = {
    kind: string;
    sku?: string;
    purchase_order_item_id?: number;
    quantity_in_store?: number;
};

type PurchaseOrder = {
    id: string;
    vendor: string;
    supplier_order_id: string | null;
    shipment_tracking_numbers: string[];
    vendor_currency_code: string;
    ordered_date: string | null;
    shipped_date: string | null;
    estimated_arrival_date: string | null;
    received_date: string | null;
    fully_on_shelves_date: string | null;
    shipping_total: string | null;
    surcharge_total: string | null;
    product_total: string | null;
    vendor_product_total: string | null;
    vendor_shipping_total: string | null;
    fx_rate_to_cad: string | null;
    fx_rate_cad_to_vendor: string | null;
    notes: string | null;
    exclude_from_latest_arrivals_ordering: boolean;
    workflow_checklist: Record<string, boolean> | null;
    status: 'draft' | 'ordered' | 'shipped' | 'received' | 'on_shelves';
    shipment_method: 'air' | 'sea' | null;
    counts: { items: number; unassigned_product_vendor?: number };
    items: PurchaseOrderItem[];
    created_at: string | null;
};

const route = useRoute();
const router = useRouter();
const id = computed(() => String(route.params.id ?? ''));

const loading = ref(false);
const error = ref<string | null>(null);
const po = ref<PurchaseOrder | null>(null);
const { resolutionFor, isTrackingPending, resolveTrackingNumbers } =
    useShipmentTrackingResolution();

function poTrackingNumbers(): string[] {
    return (po.value?.shipment_tracking_numbers ?? [])
        .map((trackingNumber) => trackingNumber.trim())
        .filter((trackingNumber) => trackingNumber !== '');
}
const productsGridHref = computed<string>(() => {
    if (!po.value) return '';

    return router.resolve({
        name: 'products',
        query: { purchase_order_uuid: po.value.id },
    }).href;
});
const saving = ref(false);
const editOpen = ref(false);
const deleting = ref(false);
const reimporting = ref(false);
const importMoreing = ref(false);
const reimportFile = ref<File | null>(null);
const reimportError = ref<string | null>(null);
const importPreviewOpen = ref(false);
const importPreviewLoading = ref(false);
const importPreviewError = ref<string | null>(null);
const importPreview = ref<PoImportPreview | null>(null);
const pendingImportMode = ref<'replace' | 'append'>('append');
const importProductTotal = ref('');
const importShippingTotal = ref('');
const importProductTotalIncludesFees = ref(false);
/** When true, replace re-import deletes PO-linked lots/movements and clears qty received before replacing lines. */
const reimportResetReceipt = ref(false);

const isPmBrokerVendorPo = computed(() => isPmBrokerVendor(po.value?.vendor ?? ''));

const unassignedProductVendorCount = computed<number>(() => {
    if (po.value?.counts?.unassigned_product_vendor !== undefined) {
        return po.value.counts.unassigned_product_vendor;
    }
    return (po.value?.items ?? []).filter((it) => it.product_vendor_missing).length;
});

const savingQtyOrdered = ref<number | null>(null);
const savingLineShipment = ref<number | null>(null);
const deletingLineId = ref<number | null>(null);
const editingQtyOrderedId = ref<number | null>(null);
const qtyOrderedDrafts = reactive<Record<number, string>>({});

const savingQtyShipped = ref<number | null>(null);
const editingQtyShippedId = ref<number | null>(null);
const qtyShippedDrafts = reactive<Record<number, string>>({});

const savingQtyReceived = ref<number | null>(null);
const editingQtyReceivedId = ref<number | null>(null);
const qtyReceivedDrafts = reactive<Record<number, string>>({});

const savingQtyDamaged = ref<number | null>(null);
const editingQtyDamagedId = ref<number | null>(null);
const qtyDamagedDrafts = reactive<Record<number, string>>({});

const savingBarcodeProductId = ref<string | null>(null);
const editingBarcodeItemId = ref<number | null>(null);
const barcodeDrafts = reactive<Record<number, string>>({});

const savingProductVendorProductId = ref<string | null>(null);
const editingProductVendorItemId = ref<number | null>(null);
const productVendorDrafts = reactive<Record<number, string>>({});
const productVendorOptions = ref<string[]>([]);
const productVendorDatalistOptions = computed<string[]>(() => {
    const draftItemId = editingProductVendorItemId.value;
    const draft = draftItemId !== null ? (productVendorDrafts[draftItemId] ?? '') : '';
    return vendorChoicesIncludingDraft(productVendorOptions.value, draft);
});

const savingUnitCost = ref<number | null>(null);
const editingUnitCostId = ref<number | null>(null);
const unitCostDrafts = reactive<Record<number, string>>({});

const itemQtyError = ref<string | null>(null);

const itemsSearch = ref('');
const itemsSortBy = ref<PoItemSortKey>('sku');
const itemsSortDir = ref<'asc' | 'desc'>('asc');

const selectedItemIds = ref<Set<number>>(new Set());
const bulkUpdateOpen = ref(false);
const bulkUpdating = ref(false);
const bulkError = ref<string | null>(null);

const waterDecalPromoteOpen = ref(false);
const waterDecalPromoteBusy = ref(false);
const waterDecalPreviewBusy = ref(false);
const waterDecalPromoteError = ref<string | null>(null);
const waterDecalPromoteRows = ref<WaterDecalPromoteRow[]>([]);

const poProductUuids = computed<string[]>(() => {
    const items = po.value?.items ?? [];
    const out: string[] = [];
    for (const it of items) {
        const uuid = typeof it.product_id === 'string' ? it.product_id.trim() : '';
        if (uuid) out.push(uuid);
    }
    return Array.from(new Set(out));
});

const poHasProducts = computed<boolean>(() => poProductUuids.value.length > 0);

const exportDialogOpen = ref(false);
const exportBusy = ref(false);
const exportError = ref<string | null>(null);
const exportDraftLinesBusy = ref(false);
const exportDraftLinesError = ref<string | null>(null);

const recrawlDialogOpen = ref(false);
const recrawlBusy = ref(false);
const recrawlError = ref<string | null>(null);

const importHandlesOpen = ref(false);
const importQtyOpen = ref(false);
const applyingReceivedToAvailable = ref(false);
const applyReceivedError = ref<string | null>(null);
const applyReceivedSummary = ref<string | null>(null);
const applyReceivedDialogOpen = ref(false);
const applyReceivedPullShopify = ref(true);
const applyReceivedPushShopify = ref(true);
const applyReceivedOpenStorePreorders = ref<Array<{ id: string; sku: string; name: string }>>([]);
const applyReceivedOpenStorePreordersLoading = ref(false);
const applyReceivedOpenStorePreordersError = ref<string | null>(null);
const applyReceivedProgressVisible = ref(false);
const applyReceivedProgressMessage = ref<string | null>(null);
let applyReceivedProgressTimer: number | null = null;
let applyReceivedProgressPoll: number | null = null;

const inventoryChecksLoading = ref(false);
const inventoryChecksList = ref<InventoryCheckPickRow[]>([]);
const inventoryChecksMetaLastPage = ref(1);
const selectedInventoryCheckId = ref<string>('');
const applyingInventoryCheck = ref(false);
const applyInventoryCheckError = ref<string | null>(null);
const applyInventoryCheckSummary = ref<string | null>(null);
const applyInventoryCheckWarnings = ref<ApplyInventoryCheckWarning[]>([]);
const usingShippedAsReceived = ref(false);
const useShippedAsReceivedError = ref<string | null>(null);
const useShippedAsReceivedSummary = ref<string | null>(null);

const checklistBusy = ref(false);
const checklistError = ref<string | null>(null);
const workflowVerifyBusy = ref(false);
const workflowActionBusy = ref<Partial<Record<WorkflowChecklistKey, boolean>>>({});
const workflowActionError = ref<string | null>(null);
const clearingStaleLatestArrival = ref(false);
const clearStaleLatestArrivalSummary = ref<string | null>(null);

const setPricesDialogOpen = ref(false);
const setPricesPreview = ref<PoSetPricePreview | null>(null);
const setPricesPreviewLoading = ref(false);
const setPricesApplyBusy = ref(false);
const setPricesPreviewError = ref<string | null>(null);
const setPricesApplySummary = ref<string | null>(null);

const SET_PRICES_SHOPIFY_PUSH_OPTIONS: ShopifyProductPushOptions = {
    info: false,
    images: false,
    quantities: false,
    price: true,
    publish_status: false,
    sales_channels: false,
};
const exportShopifyDialogOpen = ref(false);
const exportShopifyPreview = ref<PoExportShopifyPreview | null>(null);
const exportShopifyPreviewLoading = ref(false);
const exportShopifyPrepareBusy = ref(false);
const exportShopifyPreviewError = ref<string | null>(null);
const exportShopifyPushSummary = ref<PoExportShopifyPushSummary | null>(null);
const exportShopifyProgressPercent = ref(0);
const exportShopifyPhaseLabel = ref('');
let exportShopifyPollTimer: ReturnType<typeof setInterval> | null = null;
const pullHandlesDialogOpen = ref(false);
const pullHandlesPreview = ref<PoPullHandlesPreview | null>(null);
const pullHandlesPreviewLoading = ref(false);
const pullHandlesApplyBusy = ref(false);
const pullHandlesPreviewError = ref<string | null>(null);
const pullHandlesSummary = ref<PoPullHandlesSummary | null>(null);
const pushInventoryDialogOpen = ref(false);
const pushInventoryPreview = ref<PoPushInventoryPreview | null>(null);
const pushInventoryPreviewLoading = ref(false);
const pushInventoryPushBusy = ref(false);
const pushInventoryPreviewError = ref<string | null>(null);
const pushInventoryPushSummary = ref<PoPushInventorySummary | null>(null);
const pushInventoryProgressPercent = ref(0);
const pushInventoryPhaseLabel = ref('');
let pushInventoryPollTimer: ReturnType<typeof setInterval> | null = null;
const markPublishedDialogOpen = ref(false);
const markPublishedBusy = ref(false);
const bulkShopifyPushOpen = ref(false);
const bulkShopifyPushing = ref(false);
const bulkShopifyPushInitialOptions = ref<Partial<ShopifyProductPushOptions> | null>(null);
const draftAddSkus = ref('');
const addingDraftProducts = ref(false);
const addDraftProductsError = ref<string | null>(null);
const addDraftProductsSummary = ref<string | null>(null);
const poLinesOpen = ref(false);
const poLinesProductId = ref<string | null>(null);
const sellingPriceHistory = ref<PoSellingPriceHistoryEntry[]>([]);
const sellingPriceHistoryLoading = ref(false);
const sellingPriceHistoryError = ref<string | null>(null);
const poLinesProductSku = ref<string | null>(null);
const poLinesProductName = ref<string | null>(null);

type WorkflowChecklistKey =
    | 'import_po'
    | 'crawl_desc_image_price'
    | 'select_and_arrange_product_images'
    | 'set_selling_price'
    | 'ensure_all_products_have_barcode'
    | 'export_to_shopify_get_handles'
    | 'import_handle_only'
    | 'check_received_quantity'
    | 'update_product_available_with_shopify_current_inventory_quantity'
    | 'mark_published_on_shopify'
    | 'mark_latest_arrival'
    | 'import_product_available_quantity';

const checklistLabels: Array<{ key: WorkflowChecklistKey; label: string }> = [
    { key: 'import_po', label: 'Import PO' },
    {
        key: 'crawl_desc_image_price',
        label: 'Crawl desc, image, price (Plamod new products only)',
    },
    {
        key: 'select_and_arrange_product_images',
        label: 'Select and rearrange product images (manual — open each product)',
    },
    { key: 'set_selling_price', label: 'Set/review selling price (new/existing products)' },
    { key: 'ensure_all_products_have_barcode', label: 'Ensure all products have barcode' },
    {
        key: 'export_to_shopify_get_handles',
        label: 'Export to Shopify to get handles (new products only)',
    },
    {
        key: 'import_handle_only',
        label: 'Import the HANDLE ONLY back into the system (new products only)',
    },
    {
        key: 'check_received_quantity',
        label: 'Check received quantity',
    },
    {
        key: 'update_product_available_with_shopify_current_inventory_quantity',
        label: 'Add qty received to qty available',
    },
    {
        key: 'mark_published_on_shopify',
        label: 'Mark products published on Shopify (ERP flag — push sets ACTIVE + channels)',
    },
    {
        key: 'mark_latest_arrival',
        label: 'Mark latest arrival (ERP flag — push adds tag; skips tools; toggle on Products for exceptions)',
    },
    {
        key: 'import_product_available_quantity',
        label: 'Push to Shopify — Latest Arrivals order (content, tags, price, inventory; sorted by type, newest first)',
    },
];

type WorkflowStepStatus = {
    done: boolean;
    checked: boolean;
    newly_checked?: boolean;
    detail?: string;
};

function applyWorkflowPoResponse(data: {
    purchase_order?: PurchaseOrder;
    steps?: Record<string, WorkflowStepStatus>;
}): void {
    if (data.purchase_order && po.value) {
        po.value = { ...po.value, ...data.purchase_order };
    }
}

async function runWorkflowVerify(): Promise<void> {
    if (!po.value) return;
    workflowVerifyBusy.value = true;
    workflowActionError.value = null;
    try {
        const res = await api.post<{ ok: boolean; data: { purchase_order: PurchaseOrder } }>(
            `/api/v1/purchase-orders/${po.value.id}/workflow-verify`,
            {},
            { validateStatus: () => true },
        );
        if (res.status !== 200) {
            const msg = (res.data as any)?.message as string | undefined;
            throw new Error(msg ?? `Verify failed (HTTP ${res.status}).`);
        }
        applyWorkflowPoResponse(res.data.data ?? {});
    } catch (e: unknown) {
        workflowActionError.value = e instanceof Error ? e.message : 'Workflow verify failed.';
    } finally {
        workflowVerifyBusy.value = false;
    }
}

async function runWorkflowAction(
    key: WorkflowChecklistKey,
    path: string,
    options?: { expect202?: boolean },
): Promise<void> {
    if (!po.value) return;
    workflowActionBusy.value = { ...workflowActionBusy.value, [key]: true };
    workflowActionError.value = null;
    try {
        const res = await api.post<{
            ok: boolean;
            data: { purchase_order?: PurchaseOrder; summary?: Record<string, unknown> };
            message?: string;
            issues?: Array<{ sku: string; reason: string }>;
        }>(path, {}, { validateStatus: () => true });
        const expected = options?.expect202 ? 202 : 200;
        if (res.status !== expected) {
            const issues = (res.data as any)?.issues as
                Array<{ sku: string; reason: string }> | undefined;
            let msg = (res.data as any)?.message as string | undefined;
            if (issues?.length) {
                const lines = issues
                    .slice(0, 8)
                    .map((i) => `${i.sku}: ${i.reason}`)
                    .join('; ');
                msg = `${msg ?? 'Action failed.'} ${lines}`;
            }
            throw new Error(msg ?? `Action failed (HTTP ${res.status}).`);
        }
        applyWorkflowPoResponse(res.data.data ?? {});
        const batchId = (res.data.data as { recrawl_batch_id?: string } | undefined)
            ?.recrawl_batch_id;
        if (key === 'crawl_desc_image_price' && batchId) {
            await router.push({
                name: 'sync-progress',
                query: { batch_id: batchId },
            });
        }
    } catch (e: unknown) {
        workflowActionError.value = e instanceof Error ? e.message : 'Workflow action failed.';
    } finally {
        workflowActionBusy.value = { ...workflowActionBusy.value, [key]: false };
    }
}

async function postMarkPublishedOnShopify(): Promise<boolean> {
    if (!po.value) {
        return false;
    }
    workflowActionError.value = null;
    try {
        const res = await api.post<{
            ok: boolean;
            data: { purchase_order?: PurchaseOrder };
            message?: string;
        }>(
            `/api/v1/purchase-orders/${po.value.id}/workflow-actions/mark-published-on-shopify`,
            {},
            { validateStatus: () => true },
        );
        if (res.status !== 200) {
            throw new Error(
                (res.data as { message?: string })?.message ??
                    `Mark published failed (HTTP ${res.status}).`,
            );
        }
        applyWorkflowPoResponse(res.data.data ?? {});

        return true;
    } catch (e: unknown) {
        workflowActionError.value =
            e instanceof Error ? e.message : 'Mark published on Shopify failed.';

        return false;
    }
}

async function confirmMarkPublishedOnly(): Promise<void> {
    markPublishedBusy.value = true;
    try {
        const ok = await postMarkPublishedOnShopify();
        if (ok) {
            markPublishedDialogOpen.value = false;
        }
    } finally {
        markPublishedBusy.value = false;
    }
}

async function confirmMarkPublishedAndPush(): Promise<void> {
    markPublishedBusy.value = true;
    try {
        const ok = await postMarkPublishedOnShopify();
        if (!ok) {
            return;
        }
        markPublishedDialogOpen.value = false;
        bulkShopifyPushInitialOptions.value = {
            publish_status: true,
            sales_channels: true,
        };
        bulkShopifyPushOpen.value = true;
    } finally {
        markPublishedBusy.value = false;
    }
}

function closeBulkShopifyPushDialog(): void {
    bulkShopifyPushOpen.value = false;
    bulkShopifyPushInitialOptions.value = null;
}

async function confirmPoBulkShopifyPush(payload: {
    pushOptions: ShopifyProductPushOptions;
    preview: BulkPushShopifyPreview;
}): Promise<void> {
    if (poProductUuids.value.length === 0) {
        workflowActionError.value = 'No products on this PO to push.';
        return;
    }
    if (payload.preview.push_count === 0) {
        workflowActionError.value = 'No eligible products to push.';
        return;
    }

    bulkShopifyPushing.value = true;
    workflowActionError.value = null;
    try {
        const res = await api.post<{ ok: boolean; batch_id: string; queued: number }>(
            '/api/v1/products/shopify-push/selected',
            { ids: poProductUuids.value, push_options: payload.pushOptions },
            { validateStatus: () => true },
        );
        if (res.status !== 202 || !res.data?.batch_id) {
            const anyData = res.data as { message?: string } | undefined;
            const details = anyData?.message?.trim() ?? '';
            throw new Error(
                `Failed to queue Shopify push (HTTP ${res.status}).${details ? ` ${details}` : ''}`,
            );
        }
        closeBulkShopifyPushDialog();
        await router.push({ name: 'sync-progress', query: { batch_id: res.data.batch_id } });
    } catch (e: unknown) {
        workflowActionError.value =
            e instanceof Error ? e.message : 'Failed to queue Shopify push.';
    } finally {
        bulkShopifyPushing.value = false;
    }
}

function formatPoReceiveValidationError(
    message: string,
    issues: Array<{ sku: string; reason: string }>,
): string {
    const lines = issues
        .slice(0, 8)
        .map((i) => `${i.sku}: ${i.reason}`)
        .join('; ');
    const suffix = lines !== '' ? ` ${lines}` : '';
    const missingReceived = issues.some(
        (i) => i.reason === 'missing_qty_received' || i.reason === 'missing_or_zero_qty_received',
    );
    const hint = missingReceived
        ? ' Plamod import sets Qty shipped only — enter Qty received on each line, use Bulk update → Set qty received to qty shipped, or apply an inventory check first.'
        : '';
    return `${message}${suffix}${hint}`;
}

function poItemIdsMissingReceivedWithShipped(): number[] {
    return (po.value?.items ?? [])
        .filter((it) => {
            const received = it.qty_received;
            const shipped = it.qty_shipped ?? 0;
            return received === null && shipped > 0;
        })
        .map((it) => it.id);
}

async function bulkSetReceivedToShipped(itemIds: number[]): Promise<boolean> {
    if (!po.value || itemIds.length === 0) {
        return false;
    }

    const res = await api.patch(
        `/api/v1/purchase-orders/${po.value.id}/items`,
        { ids: itemIds, changes: { set_received_to_shipped: true } },
        { validateStatus: () => true },
    );

    if (res.status < 200 || res.status >= 300) {
        workflowActionError.value =
            (res.data as { message?: string })?.message ??
            'Failed to set qty received from qty shipped.';
        return false;
    }

    po.value = (res.data as { data?: PurchaseOrder })?.data ?? po.value;
    return true;
}

async function useShippedQuantitiesAsReceived(): Promise<void> {
    if (!po.value) return;

    useShippedAsReceivedError.value = null;
    useShippedAsReceivedSummary.value = null;
    const items = po.value.items;
    const missingShipped = items.filter((item) => (item.qty_shipped ?? 0) <= 0);
    if (missingShipped.length > 0) {
        useShippedAsReceivedError.value =
            `${missingShipped.length} PO line(s) have no positive Qty shipped. ` +
            'Enter shipped quantities before using this exception.';
        return;
    }

    const confirmed = window.confirm(
        `Skip receiving-kit scanning for this PO?\n\nThis will overwrite Qty received with Qty shipped on all ${items.length} line(s). Damaged quantities remain separate and will be subtracted when inventory is applied.`,
    );
    if (!confirmed) return;

    usingShippedAsReceived.value = true;
    try {
        const updated = await bulkSetReceivedToShipped(items.map((item) => item.id));
        if (!updated) {
            useShippedAsReceivedError.value =
                workflowActionError.value ?? 'Failed to use shipped quantities.';
            return;
        }
        useShippedAsReceivedSummary.value = `Copied Qty shipped to Qty received on ${items.length} PO line(s).`;
    } catch (e: unknown) {
        useShippedAsReceivedError.value =
            e instanceof Error ? e.message : 'Failed to use shipped quantities.';
    } finally {
        usingShippedAsReceived.value = false;
    }
}

async function maybeFillReceivedFromShippedBeforePrepare(
    issues: Array<{ sku: string; reason: string }>,
): Promise<boolean> {
    const hasMissingReceived = issues.some(
        (i) => i.reason === 'missing_qty_received' || i.reason === 'missing_or_zero_qty_received',
    );
    if (!hasMissingReceived) {
        return false;
    }

    const ids = poItemIdsMissingReceivedWithShipped();
    if (ids.length === 0) {
        return false;
    }

    const confirmed = window.confirm(
        `${ids.length} PO line(s) have no Qty received (Plamod import only sets Qty shipped).\n\nCopy Qty shipped → Qty received on those lines and continue Prepare?`,
    );
    if (!confirmed) {
        return false;
    }

    return bulkSetReceivedToShipped(ids);
}

function newApplyReceivedProgressToken(): string {
    if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
        return crypto.randomUUID();
    }

    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (ch) => {
        const n = Math.floor(Math.random() * 16);
        const v = ch === 'x' ? n : (n & 0x3) | 0x8;

        return v.toString(16);
    });
}

function stopApplyReceivedProgress(): void {
    if (applyReceivedProgressTimer !== null) {
        window.clearTimeout(applyReceivedProgressTimer);
        applyReceivedProgressTimer = null;
    }
    if (applyReceivedProgressPoll !== null) {
        window.clearInterval(applyReceivedProgressPoll);
        applyReceivedProgressPoll = null;
    }
    applyReceivedProgressVisible.value = false;
    applyReceivedProgressMessage.value = null;
}

function startApplyReceivedProgress(token: string): void {
    stopApplyReceivedProgress();
    applyReceivedProgressMessage.value = 'Syncing with Shopify…';
    applyReceivedProgressTimer = window.setTimeout(() => {
        applyReceivedProgressVisible.value = true;
        void pollApplyReceivedProgress(token);
        applyReceivedProgressPoll = window.setInterval(() => {
            void pollApplyReceivedProgress(token);
        }, 1000);
    }, 5000);
}

async function pollApplyReceivedProgress(token: string): Promise<void> {
    if (!po.value) return;
    try {
        const res = await api.get<{ data: { message: string; done: number; total: number } }>(
            `/api/v1/purchase-orders/${po.value.id}/apply-received-sync-progress/${token}`,
        );
        const data = res.data.data;
        const total = Math.max(1, data.total);
        applyReceivedProgressMessage.value = `${data.message} (${data.done} of ${total})`;
    } catch {
        // Keep last message while apply is in flight.
    }
}

const latestArrivalsPushBlockedReason = computed((): string | null => {
    if (!po.value) {
        return null;
    }
    if (!po.value.received_date) {
        return 'Set Received date before pushing to Latest Arrivals.';
    }
    if (!po.value.fully_on_shelves_date) {
        return 'Set On shelves date before pushing. Latest Arrivals should run after kits are on the shelf — otherwise you will have to push again.';
    }

    return null;
});

function workflowRowButtonLabel(key: WorkflowChecklistKey): string | null {
    switch (key) {
        case 'crawl_desc_image_price':
            return 'Crawl new';
        case 'select_and_arrange_product_images':
            return 'Review images';
        case 'set_selling_price':
            return 'Set/review';
        case 'import_handle_only':
            return 'Pull handles';
        case 'update_product_available_with_shopify_current_inventory_quantity':
            return null;
        case 'mark_published_on_shopify':
            return 'Mark published';
        case 'mark_latest_arrival':
            return 'Mark latest';
        case 'export_to_shopify_get_handles':
            return 'Export';
        case 'import_product_available_quantity':
            return 'Push to Shopify';
        default:
            return null;
    }
}

function isPlamodVendor(vendor: string | null | undefined): boolean {
    return (vendor ?? '').trim().toLowerCase() === 'plamod';
}

async function onWorkflowRowAction(key: WorkflowChecklistKey): Promise<void> {
    if (!po.value) return;
    switch (key) {
        case 'crawl_desc_image_price':
            if (!isPlamodVendor(po.value.vendor)) {
                const proceed = window.confirm(
                    `Vendor is "${po.value.vendor}". Crawling desc/images/prices is only required for Plamod POs. Run crawl anyway?`,
                );
                if (!proceed) return;
            }
            await patchChecklist({ crawl_desc_image_price_skipped: false });
            await runWorkflowAction(
                key,
                `/api/v1/purchase-orders/${po.value.id}/workflow-actions/crawl-new-products`,
                { expect202: true },
            );
            return;
        case 'select_and_arrange_product_images': {
            const productsRoute = router.resolve({
                name: 'products',
                query: {
                    purchase_order_uuid: po.value.id,
                    po_product_novelty: 'all',
                },
            });
            window.open(productsRoute.href, '_blank', 'noopener,noreferrer');
            return;
        }
        case 'set_selling_price':
            await openSetPricesPreview();
            return;
        case 'import_handle_only':
            await openPullHandlesPreview();
            return;
        case 'mark_published_on_shopify':
            if (!poHasProducts.value) {
                workflowActionError.value = 'This PO has no products to mark published.';
                return;
            }
            markPublishedDialogOpen.value = true;
            return;
        case 'mark_latest_arrival':
            await runWorkflowAction(
                key,
                `/api/v1/purchase-orders/${po.value.id}/workflow-actions/mark-latest-arrival`,
            );
            return;
        case 'export_to_shopify_get_handles':
            await openExportShopifyPreview();
            return;
        case 'import_product_available_quantity':
            await openPushInventoryPreview();
            return;
        default:
            return;
    }
}

async function openSetPricesPreview(): Promise<void> {
    if (!po.value) return;
    setPricesDialogOpen.value = true;
    setPricesPreview.value = null;
    setPricesPreviewError.value = null;
    setPricesPreviewLoading.value = true;
    try {
        const res = await api.get<{ ok: boolean; data: PoSetPricePreview }>(
            `/api/v1/purchase-orders/${po.value.id}/workflow-actions/set-prices/preview`,
            { validateStatus: () => true },
        );
        if (res.status !== 200) {
            throw new Error(extractApiError({ response: res }));
        }
        setPricesPreview.value = res.data.data;
    } catch (e: unknown) {
        setPricesPreviewError.value = extractApiError(e);
    } finally {
        setPricesPreviewLoading.value = false;
    }
}

function closeSetPricesDialog(): void {
    if (setPricesApplyBusy.value) return;
    setPricesDialogOpen.value = false;
    setPricesPreview.value = null;
    setPricesPreviewError.value = null;
}

async function openExportShopifyPreview(): Promise<void> {
    if (!po.value) return;
    exportShopifyDialogOpen.value = true;
    exportShopifyPreview.value = null;
    exportShopifyPushSummary.value = null;
    exportShopifyPreviewError.value = null;
    exportShopifyPreviewLoading.value = true;
    try {
        const res = await api.get<{ ok: boolean; data: PoExportShopifyPreview }>(
            `/api/v1/purchase-orders/${po.value.id}/workflow-actions/export-shopify-content/preview`,
            { validateStatus: () => true },
        );
        if (res.status !== 200) {
            const msg = (res.data as { message?: string })?.message;
            throw new Error(msg ?? `Preview failed (HTTP ${res.status}).`);
        }
        exportShopifyPreview.value = res.data.data;
    } catch (e: unknown) {
        exportShopifyPreviewError.value =
            e instanceof Error ? e.message : 'Failed to load export preview.';
    } finally {
        exportShopifyPreviewLoading.value = false;
    }
}

function closeExportShopifyDialog(): void {
    if (exportShopifyPrepareBusy.value) return;
    clearExportShopifyPoll();
    exportShopifyDialogOpen.value = false;
    exportShopifyPreview.value = null;
    exportShopifyPushSummary.value = null;
    exportShopifyPreviewError.value = null;
    exportShopifyProgressPercent.value = 0;
    exportShopifyPhaseLabel.value = '';
}

function clearExportShopifyPoll(): void {
    if (exportShopifyPollTimer !== null) {
        clearInterval(exportShopifyPollTimer);
        exportShopifyPollTimer = null;
    }
}

type PoExportShopifyStatusResponse = {
    phase: 'pushing' | 'finalizing' | 'complete' | 'failed';
    batch?: {
        progress_percent: number;
        processed_jobs: number;
        total_jobs: number;
        failed_jobs: number;
    };
    summary?: PoExportShopifyPushSummary;
    steps?: Record<string, unknown>;
    purchase_order?: PurchaseOrder;
    message?: string;
};

async function pollExportShopifyStatus(batchId: string): Promise<void> {
    if (!po.value) return;

    const pollOnce = async (): Promise<boolean> => {
        const res = await api.get<{ ok: boolean; data: PoExportShopifyStatusResponse }>(
            `/api/v1/purchase-orders/${po.value!.id}/workflow-actions/export-shopify-content/status`,
            { params: { batch_id: batchId }, validateStatus: () => true },
        );
        if (res.status !== 200) {
            const msg = (res.data as { message?: string })?.message;
            throw new Error(msg ?? `Export status failed (HTTP ${res.status}).`);
        }

        const data = res.data.data;
        const percent = data.batch?.progress_percent ?? 0;
        exportShopifyProgressPercent.value = percent;

        if (data.phase === 'pushing') {
            exportShopifyPhaseLabel.value = `Pushing to Shopify… ${percent}%`;
            return false;
        }
        if (data.phase === 'finalizing') {
            exportShopifyPhaseLabel.value = 'Finalizing (checklist)…';
            exportShopifyProgressPercent.value = 100;
            return false;
        }
        if (data.phase === 'failed') {
            throw new Error(
                data.message ??
                    'Export failed while finalizing. Check Sync Progress for batch details.',
            );
        }

        exportShopifyPhaseLabel.value = '';
        exportShopifyProgressPercent.value = 100;
        if (data.summary) {
            exportShopifyPushSummary.value = data.summary;
        }
        if ((data.summary?.failed ?? 0) === 0) {
            applyWorkflowPoResponse({
                steps: data.steps,
                purchase_order: data.purchase_order,
            });
            await load();
        }

        return true;
    };

    if (await pollOnce()) {
        return;
    }

    await new Promise<void>((resolve, reject) => {
        exportShopifyPollTimer = setInterval(() => {
            void (async () => {
                try {
                    if (await pollOnce()) {
                        clearExportShopifyPoll();
                        resolve();
                    }
                } catch (e: unknown) {
                    clearExportShopifyPoll();
                    reject(e);
                }
            })();
        }, 3000);
    });
}

async function openPushInventoryPreview(): Promise<void> {
    if (!po.value) return;
    pushInventoryDialogOpen.value = true;
    pushInventoryPreview.value = null;
    pushInventoryPushSummary.value = null;
    pushInventoryPreviewError.value = null;
    pushInventoryPreviewLoading.value = true;
    try {
        const res = await api.get<{ ok: boolean; data: PoPushInventoryPreview }>(
            `/api/v1/purchase-orders/${po.value.id}/workflow-actions/push-inventory/preview`,
            { validateStatus: () => true },
        );
        if (res.status !== 200) {
            const msg = (res.data as { message?: string })?.message;
            throw new Error(msg ?? `Preview failed (HTTP ${res.status}).`);
        }
        pushInventoryPreview.value = res.data.data;
    } catch (e: unknown) {
        pushInventoryPreviewError.value =
            e instanceof Error ? e.message : 'Failed to load inventory push preview.';
    } finally {
        pushInventoryPreviewLoading.value = false;
    }
}

function closePushInventoryDialog(): void {
    if (pushInventoryPushBusy.value) return;
    clearPushInventoryPoll();
    pushInventoryDialogOpen.value = false;
    pushInventoryPreview.value = null;
    pushInventoryPushSummary.value = null;
    pushInventoryPreviewError.value = null;
    pushInventoryProgressPercent.value = 0;
    pushInventoryPhaseLabel.value = '';
}

function clearPushInventoryPoll(): void {
    if (pushInventoryPollTimer !== null) {
        clearInterval(pushInventoryPollTimer);
        pushInventoryPollTimer = null;
    }
}

type PoPushInventoryStatusResponse = {
    phase: 'pushing' | 'finalizing' | 'complete' | 'failed';
    batch?: {
        progress_percent: number;
        processed_jobs: number;
        total_jobs: number;
        failed_jobs: number;
    };
    summary?: PoPushInventorySummary;
    steps?: Record<string, unknown>;
    purchase_order?: PurchaseOrder;
    message?: string;
};

async function pollPushInventoryStatus(batchId: string): Promise<void> {
    if (!po.value) return;

    const pollOnce = async (): Promise<boolean> => {
        const res = await api.get<{ ok: boolean; data: PoPushInventoryStatusResponse }>(
            `/api/v1/purchase-orders/${po.value!.id}/workflow-actions/push-inventory/status`,
            { params: { batch_id: batchId }, validateStatus: () => true },
        );
        if (res.status !== 200) {
            const msg = (res.data as { message?: string })?.message;
            throw new Error(msg ?? `Push status failed (HTTP ${res.status}).`);
        }

        const data = res.data.data;
        const percent = data.batch?.progress_percent ?? 0;
        pushInventoryProgressPercent.value = percent;

        if (data.phase === 'pushing') {
            pushInventoryPhaseLabel.value =
                data.message && data.message !== ''
                    ? data.message
                    : `Pushing to Shopify… ${percent}%`;
            return false;
        }
        if (data.phase === 'finalizing') {
            pushInventoryPhaseLabel.value = 'Finalizing (collection order + checklist)…';
            pushInventoryProgressPercent.value = 100;
            return false;
        }
        if (data.phase === 'failed') {
            throw new Error(
                data.message ??
                    'Push failed while finalizing. Check Sync Progress for batch details.',
            );
        }

        pushInventoryPhaseLabel.value = '';
        pushInventoryProgressPercent.value = 100;
        if (data.summary) {
            pushInventoryPushSummary.value = data.summary;
        }
        if ((data.summary?.failed ?? 0) === 0) {
            applyWorkflowPoResponse({
                steps: data.steps,
                purchase_order: data.purchase_order,
            });
            await load();
        }

        return true;
    };

    if (await pollOnce()) {
        return;
    }

    await new Promise<void>((resolve, reject) => {
        pushInventoryPollTimer = setInterval(() => {
            void (async () => {
                try {
                    if (await pollOnce()) {
                        clearPushInventoryPoll();
                        resolve();
                    }
                } catch (e: unknown) {
                    clearPushInventoryPoll();
                    reject(e);
                }
            })();
        }, 3000);
    });
}

async function confirmPushInventory(): Promise<void> {
    if (!po.value || !pushInventoryPreview.value || pushInventoryPreview.value.push_count === 0) {
        return;
    }
    if (!po.value.received_date) {
        pushInventoryPreviewError.value =
            'Set Received date on this PO before pushing to Shopify. Unreceived POs are ignored for Latest Arrivals storefront ordering.';
        return;
    }
    if (!po.value.fully_on_shelves_date) {
        pushInventoryPreviewError.value =
            'Set On shelves date on this PO before pushing to Shopify. Latest Arrivals should run after kits are on the shelf.';
        return;
    }
    pushInventoryPushBusy.value = true;
    pushInventoryPreviewError.value = null;
    pushInventoryPushSummary.value = null;
    pushInventoryProgressPercent.value = 0;
    pushInventoryPhaseLabel.value = 'Queuing push…';
    clearPushInventoryPoll();
    try {
        const res = await api.post<{
            ok: boolean;
            batch_id: string;
            queued: number;
        }>(
            `/api/v1/purchase-orders/${po.value.id}/workflow-actions/push-inventory`,
            {},
            { validateStatus: () => true },
        );
        if (res.status !== 202) {
            const msg = (res.data as { message?: string })?.message;
            throw new Error(msg ?? `Push failed (HTTP ${res.status}).`);
        }
        const batchId = String(res.data.batch_id ?? '').trim();
        if (batchId === '') {
            throw new Error('Push failed: missing batch id.');
        }
        await pollPushInventoryStatus(batchId);
    } catch (e: unknown) {
        pushInventoryPreviewError.value =
            e instanceof Error ? e.message : 'Failed to push inventory to Shopify.';
    } finally {
        pushInventoryPushBusy.value = false;
        pushInventoryPhaseLabel.value = '';
    }
}

async function openPullHandlesPreview(): Promise<void> {
    if (!po.value) return;
    pullHandlesDialogOpen.value = true;
    pullHandlesPreview.value = null;
    pullHandlesSummary.value = null;
    pullHandlesPreviewError.value = null;
    pullHandlesPreviewLoading.value = true;
    try {
        const res = await api.get<{ ok: boolean; data: PoPullHandlesPreview }>(
            `/api/v1/purchase-orders/${po.value.id}/workflow-actions/pull-handles/preview`,
            { validateStatus: () => true },
        );
        if (res.status !== 200) {
            const msg = (res.data as { message?: string })?.message;
            throw new Error(msg ?? `Preview failed (HTTP ${res.status}).`);
        }
        pullHandlesPreview.value = res.data.data;
    } catch (e: unknown) {
        pullHandlesPreviewError.value =
            e instanceof Error ? e.message : 'Failed to load pull-handles preview.';
    } finally {
        pullHandlesPreviewLoading.value = false;
    }
}

function closePullHandlesDialog(): void {
    if (pullHandlesApplyBusy.value) return;
    pullHandlesDialogOpen.value = false;
    pullHandlesPreview.value = null;
    pullHandlesSummary.value = null;
    pullHandlesPreviewError.value = null;
}

async function confirmPullHandles(): Promise<void> {
    if (!po.value || !pullHandlesPreview.value || pullHandlesPreview.value.pull_count === 0) {
        return;
    }
    pullHandlesApplyBusy.value = true;
    pullHandlesPreviewError.value = null;
    try {
        const res = await api.post<{
            ok: boolean;
            data: {
                summary: PoPullHandlesSummary;
                purchase_order?: PurchaseOrder;
            };
        }>(
            `/api/v1/purchase-orders/${po.value.id}/workflow-actions/pull-handles`,
            {},
            { validateStatus: () => true },
        );
        if (res.status !== 200) {
            const msg = (res.data as { message?: string })?.message;
            throw new Error(msg ?? `Pull handles failed (HTTP ${res.status}).`);
        }
        pullHandlesSummary.value = res.data.data.summary ?? null;
        applyWorkflowPoResponse(res.data.data ?? {});
        await load();
    } catch (e: unknown) {
        pullHandlesPreviewError.value =
            e instanceof Error ? e.message : 'Failed to pull handles from Shopify.';
    } finally {
        pullHandlesApplyBusy.value = false;
    }
}

async function confirmExportShopifyPush(): Promise<void> {
    if (!po.value || !exportShopifyPreview.value || exportShopifyPreview.value.export_count === 0) {
        return;
    }
    exportShopifyPrepareBusy.value = true;
    exportShopifyPreviewError.value = null;
    exportShopifyPushSummary.value = null;
    exportShopifyProgressPercent.value = 0;
    exportShopifyPhaseLabel.value = 'Queuing export…';
    clearExportShopifyPoll();
    try {
        const res = await api.post<{
            ok: boolean;
            batch_id: string;
            queued: number;
        }>(
            `/api/v1/purchase-orders/${po.value.id}/workflow-actions/export-shopify-content/push`,
            {},
            { validateStatus: () => true },
        );
        if (res.status !== 202) {
            const msg = (res.data as { message?: string })?.message;
            throw new Error(msg ?? `Push failed (HTTP ${res.status}).`);
        }
        const batchId = String(res.data.batch_id ?? '').trim();
        if (batchId === '') {
            throw new Error('Push failed: missing batch id.');
        }
        await pollExportShopifyStatus(batchId);
    } catch (e: unknown) {
        exportShopifyPreviewError.value =
            e instanceof Error ? e.message : 'Failed to push products to Shopify.';
    } finally {
        exportShopifyPrepareBusy.value = false;
        exportShopifyPhaseLabel.value = '';
    }
}

async function confirmSetPricesApply(payload: {
    overrides: PoSetPriceOverride[];
    push_to_shopify: boolean;
}): Promise<void> {
    if (
        !po.value ||
        !setPricesPreview.value ||
        (setPricesPreview.value.apply_count === 0 && payload.overrides.length === 0)
    ) {
        return;
    }
    setPricesApplyBusy.value = true;
    setPricesPreviewError.value = null;
    setPricesApplySummary.value = null;
    try {
        const res = await api.post<{
            ok: boolean;
            data: {
                purchase_order?: PurchaseOrder;
                summary?: {
                    updated?: number;
                    changed_product_uuids?: string[];
                };
            };
        }>(
            `/api/v1/purchase-orders/${po.value.id}/workflow-actions/set-prices`,
            { overrides: payload.overrides },
            { validateStatus: () => true },
        );
        if (res.status !== 200) {
            throw new Error(extractApiError({ response: res }));
        }
        applyWorkflowPoResponse(res.data.data ?? {});
        const changedUuids = (res.data.data.summary?.changed_product_uuids ?? []).filter(
            (id) => typeof id === 'string' && id.trim() !== '',
        );
        setPricesDialogOpen.value = false;
        setPricesPreview.value = null;
        await load();

        if (!payload.push_to_shopify) {
            setPricesApplySummary.value = `Saved ${res.data.data.summary?.updated ?? changedUuids.length} selling price(s) in ERP.`;
            return;
        }

        try {
            await queueSetPricesShopifyPush(changedUuids);
        } catch (pushErr: unknown) {
            workflowActionError.value =
                pushErr instanceof Error
                    ? pushErr.message
                    : 'Prices saved, but Shopify push failed.';
        }
    } catch (e: unknown) {
        setPricesPreviewError.value = extractApiError(e);
    } finally {
        setPricesApplyBusy.value = false;
    }
}

async function queueSetPricesShopifyPush(changedUuids: string[]): Promise<void> {
    if (changedUuids.length === 0) {
        setPricesApplySummary.value = 'Prices saved. No selling-price changes to push to Shopify.';
        return;
    }

    const previewRes = await api.post<{ ok: boolean; data: BulkPushShopifyPreview }>(
        '/api/v1/products/shopify-push/preview',
        { ids: changedUuids, push_options: SET_PRICES_SHOPIFY_PUSH_OPTIONS },
        { validateStatus: () => true },
    );
    if (previewRes.status !== 200 || !previewRes.data?.data) {
        throw new Error(
            extractApiError({ response: previewRes }) || 'Failed to preview Shopify price push.',
        );
    }

    const preview = previewRes.data.data;
    if (preview.push_count <= 0) {
        setPricesApplySummary.value = `Prices saved. None of the ${changedUuids.length} changed SKU(s) are ready for a Shopify price push (usually missing a Shopify listing/handle).`;
        return;
    }

    const pushRes = await api.post<{ ok: boolean; batch_id: string; queued: number }>(
        '/api/v1/products/shopify-push/selected',
        { ids: changedUuids, push_options: SET_PRICES_SHOPIFY_PUSH_OPTIONS },
        { validateStatus: () => true },
    );
    if (pushRes.status !== 202 || !pushRes.data?.batch_id) {
        const anyData = pushRes.data as { message?: string; error?: string } | undefined;
        const details = anyData?.message?.trim() || anyData?.error?.trim() || '';
        throw new Error(
            `Prices saved, but Shopify push failed (HTTP ${pushRes.status}).${details ? ` ${details}` : ''}`,
        );
    }

    const skipped = Math.max(0, changedUuids.length - (pushRes.data.queued ?? preview.push_count));
    if (skipped > 0) {
        setPricesApplySummary.value = `Queued Shopify price push for ${pushRes.data.queued} SKU(s); skipped ${skipped} without a listing/handle.`;
    }

    await router.push({ name: 'sync-progress', query: { batch_id: pushRes.data.batch_id } });
}

async function clearStaleLatestArrivalFromWorkflow(): Promise<void> {
    if (!po.value) return;
    const ok = window.confirm(
        'Remove the latest arrival flag from products on POs older than 4 weeks (skipping products also on a PO within the last 4 weeks), and remove only the "latest arrival" tag on Shopify for those cleared? Published on Shopify and other tags are not changed.',
    );
    if (!ok) return;

    clearingStaleLatestArrival.value = true;
    workflowActionError.value = null;
    clearStaleLatestArrivalSummary.value = null;
    try {
        const res = await api.post<{
            ok: boolean;
            data: {
                purchase_orders_matched: number;
                products_cleared: number;
                cutoff_date: string;
                shopify_tags_removed: number;
                shopify_skipped_no_gid: number;
                shopify_tag_removals_failed: number;
            };
        }>(
            `/api/v1/purchase-orders/${po.value.id}/workflow-actions/clear-stale-latest-arrival`,
            {},
            { validateStatus: () => true },
        );
        if (res.status !== 200) {
            const msg = (res.data as { message?: string })?.message;
            throw new Error(msg ?? `Clear failed (HTTP ${res.status}).`);
        }
        const d = res.data.data;
        let msg = `Cleared latest arrival on ${d.products_cleared} product(s) from ${d.purchase_orders_matched} PO(s) before ${d.cutoff_date}.`;
        if (d.shopify_tags_removed > 0) {
            msg += ` Removed the latest arrival tag on ${d.shopify_tags_removed} Shopify product(s).`;
        }
        if (d.shopify_skipped_no_gid > 0) {
            msg += ` ${d.shopify_skipped_no_gid} had no Shopify mirror.`;
        }
        if (d.shopify_tag_removals_failed > 0) {
            msg += ` ${d.shopify_tag_removals_failed} Shopify tag removal(s) failed.`;
        }
        clearStaleLatestArrivalSummary.value = msg;
    } catch (e: unknown) {
        workflowActionError.value =
            e instanceof Error ? e.message : 'Failed to clear stale latest arrival flags.';
    } finally {
        clearingStaleLatestArrival.value = false;
    }
}

async function loadApplyReceivedOpenStorePreorders(): Promise<void> {
    if (!po.value) {
        applyReceivedOpenStorePreorders.value = [];
        return;
    }
    applyReceivedOpenStorePreordersLoading.value = true;
    applyReceivedOpenStorePreordersError.value = null;
    try {
        const { data } = await api.get<{
            ok: boolean;
            data: { offers: Array<{ id: string; sku: string; name: string }>; count: number };
        }>(`/api/v1/purchase-orders/${po.value.id}/open-store-preorders`);
        applyReceivedOpenStorePreorders.value = Array.isArray(data.data?.offers)
            ? data.data.offers
            : [];
    } catch (e: unknown) {
        applyReceivedOpenStorePreorders.value = [];
        applyReceivedOpenStorePreordersError.value =
            e instanceof Error ? e.message : 'Failed to load open store-preorder offers.';
    } finally {
        applyReceivedOpenStorePreordersLoading.value = false;
    }
}

async function openApplyReceivedDialog(): Promise<void> {
    if (!po.value || applyingReceivedToAvailable.value || !poHasProducts.value) {
        return;
    }
    applyReceivedError.value = null;
    applyReceivedDialogOpen.value = true;
    await loadApplyReceivedOpenStorePreorders();
}

function closeApplyReceivedDialog(): void {
    if (applyingReceivedToAvailable.value) {
        return;
    }
    applyReceivedDialogOpen.value = false;
}

const applyReceivedConfirmLabel = computed(() =>
    applyReceivedOpenStorePreorders.value.length > 0
        ? 'Close offers & apply received'
        : 'Apply received',
);

async function confirmApplyReceivedFromDialog(): Promise<void> {
    await applyReceivedQtyToAvailable();
}

const checklist = computed<Record<WorkflowChecklistKey, boolean>>(() => {
    const raw = (po.value?.workflow_checklist ?? {}) as Record<string, boolean>;
    const legacy = Boolean(raw.mark_latest_arrival_and_published_on_shopify);
    return {
        import_po: Boolean(raw.import_po),
        crawl_desc_image_price: Boolean(raw.crawl_desc_image_price),
        select_and_arrange_product_images: Boolean(raw.select_and_arrange_product_images),
        set_selling_price: Boolean(raw.set_selling_price),
        ensure_all_products_have_barcode: Boolean(raw.ensure_all_products_have_barcode),
        export_to_shopify_get_handles: Boolean(raw.export_to_shopify_get_handles),
        import_handle_only: Boolean(raw.import_handle_only),
        check_received_quantity: Boolean(raw.check_received_quantity),
        update_product_available_with_shopify_current_inventory_quantity: Boolean(
            raw.update_product_available_with_shopify_current_inventory_quantity,
        ),
        mark_published_on_shopify: Boolean(raw.mark_published_on_shopify ?? legacy),
        mark_latest_arrival: Boolean(raw.mark_latest_arrival ?? legacy),
        import_product_available_quantity: Boolean(raw.import_product_available_quantity),
    };
});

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

function poShipmentMethodLabel(method: PurchaseOrder['shipment_method']): string {
    switch (method) {
        case 'air':
            return 'Air';
        case 'sea':
            return 'Sea';
        default:
            return '—';
    }
}

function poDefaultLineShipmentOptionLabel(): string {
    const label = poShipmentMethodLabel(po.value?.shipment_method ?? null);
    return label === '—' ? 'PO default' : `PO default (${label})`;
}

function lineShipmentSelectValue(item: PurchaseOrderItem): '' | 'air' | 'sea' {
    return item.shipment_method ?? '';
}

async function saveLineShipment(itemId: number, raw: string): Promise<void> {
    if (!po.value) return;
    itemQtyError.value = null;
    savingLineShipment.value = itemId;
    const next: 'air' | 'sea' | null = raw === 'air' || raw === 'sea' ? raw : null;
    const row = po.value.items.find((it) => it.id === itemId);
    const previous = row?.shipment_method ?? null;
    try {
        if (row) {
            row.shipment_method = next;
            row.shipment_method_effective = next ?? po.value.shipment_method;
        }
        const res = await api.patch(
            `/api/v1/purchase-order-items/${itemId}`,
            { shipment_method: next },
            { validateStatus: () => true },
        );
        if (res.status < 200 || res.status >= 300) {
            if (row) {
                row.shipment_method = previous;
                row.shipment_method_effective = previous ?? po.value.shipment_method;
            }
            itemQtyError.value =
                (res.data as { message?: string })?.message ?? 'Failed to save shipment.';
            return;
        }
        const saved = (res.data as { data?: PurchaseOrderItem })?.data;
        if (saved && row) {
            row.shipment_method = saved.shipment_method ?? null;
            row.shipment_method_effective =
                saved.shipment_method_effective ?? po.value.shipment_method;
        }
    } catch {
        if (row) {
            row.shipment_method = previous;
            row.shipment_method_effective = previous ?? po.value.shipment_method;
        }
        itemQtyError.value = 'Failed to save shipment.';
    } finally {
        savingLineShipment.value = null;
    }
}

async function deleteLineItem(item: PurchaseOrderItem): Promise<void> {
    if (!po.value) return;
    const label = item.sku || item.product_name || `line ${item.id}`;
    if (!window.confirm(`Remove ${label} from this purchase order? This cannot be undone.`)) {
        return;
    }
    deletingLineId.value = item.id;
    itemQtyError.value = null;
    try {
        const res = await api.delete<{ data: PurchaseOrder; message?: string }>(
            `/api/v1/purchase-order-items/${item.id}`,
            { validateStatus: () => true },
        );
        if (res.status < 200 || res.status >= 300) {
            itemQtyError.value = res.data?.message ?? 'Failed to delete line.';
            return;
        }
        po.value = res.data.data;
        const nextSelected = new Set(selectedItemIds.value);
        nextSelected.delete(item.id);
        selectedItemIds.value = nextSelected;
    } catch {
        itemQtyError.value = 'Failed to delete line.';
    } finally {
        deletingLineId.value = null;
    }
}

function draftStatusLabel(status: PurchaseOrder['status']): string {
    switch (status) {
        case 'on_shelves':
            return 'On shelves';
        case 'received':
            return 'Received';
        case 'shipped':
            return 'Shipped';
        case 'ordered':
            return 'Ordered';
        default:
            return 'Draft';
    }
}

function openPoLines(item: PurchaseOrderItem): void {
    if (!item.product_id) return;
    poLinesProductId.value = item.product_id;
    poLinesProductSku.value = item.sku;
    poLinesProductName.value = item.product_name ?? null;
    poLinesOpen.value = true;
}

function closePoLines(): void {
    poLinesOpen.value = false;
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
            sort_by: 'sku',
            sort_dir: 'asc',
            // For PO detail, export must include all products in the PO (even if selling price isn't set yet).
            include_missing_selling_price: exportType === 'shopify',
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
        parseFilenameFromContentDisposition(header) ?? `po-products-selected-${exportType}.csv`;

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

async function onConfirmExport(payload: { exportType: ProductsBulkExportType }): Promise<void> {
    if (!poHasProducts.value) return;
    exportError.value = null;
    exportBusy.value = true;
    try {
        await bulkExportSelected(poProductUuids.value, payload.exportType);
        exportDialogOpen.value = false;
    } catch (e: unknown) {
        exportError.value = e instanceof Error ? e.message : 'Export failed.';
    } finally {
        exportBusy.value = false;
    }
}

async function onConfirmRecrawl(payload: { sources: ProductsRecrawlSource[] }): Promise<void> {
    if (!poHasProducts.value) return;
    recrawlError.value = null;
    recrawlBusy.value = true;
    try {
        await bulkRecrawlSelected(poProductUuids.value, payload.sources);
        recrawlDialogOpen.value = false;
    } catch (e: unknown) {
        recrawlError.value = e instanceof Error ? e.message : 'Failed to queue recrawl.';
    } finally {
        recrawlBusy.value = false;
    }
}

async function exportDraftLinesCsv(): Promise<void> {
    if (!po.value) return;
    exportDraftLinesError.value = null;
    exportDraftLinesBusy.value = true;
    try {
        const res = await api.get(`/api/v1/purchase-orders/${po.value.id}/draft-lines-export`, {
            responseType: 'blob',
            validateStatus: () => true,
        });
        if (res.status !== 200) {
            throw new Error(`Failed to export draft lines (HTTP ${res.status}).`);
        }

        const header = (res.headers as Record<string, string | undefined>)['content-disposition'];
        const filename =
            parseFilenameFromContentDisposition(header) ??
            `purchase-order-${po.value.id}-lines.csv`;
        const blob = res.data as Blob;
        const url = window.URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = filename;
        document.body.appendChild(a);
        a.click();
        a.remove();
        window.URL.revokeObjectURL(url);
    } catch (e: unknown) {
        exportDraftLinesError.value =
            e instanceof Error ? e.message : 'Failed to export draft lines.';
    } finally {
        exportDraftLinesBusy.value = false;
    }
}

async function addProductsToDraftBySku(): Promise<void> {
    if (!po.value) return;
    addDraftProductsError.value = null;
    addDraftProductsSummary.value = null;
    const skus = draftAddSkus.value
        .split(/[\s,]+/)
        .map((s) => s.trim())
        .filter((s) => s !== '');
    if (skus.length === 0) {
        addDraftProductsError.value = 'Enter at least one SKU.';
        return;
    }

    addingDraftProducts.value = true;
    try {
        const res = await api.post<{
            ok: boolean;
            requested_skus: number;
            found_products: number;
            added: number;
            skipped_existing: number;
            skipped_vendor_mismatch: number;
            skipped_not_found: number;
        }>(
            `/api/v1/purchase-orders/${po.value.id}/draft-products`,
            { skus },
            { validateStatus: () => true },
        );
        if (res.status !== 200) {
            const msg = (res.data as any)?.message as string | undefined;
            throw new Error(msg ?? `Failed to add products (HTTP ${res.status}).`);
        }

        addDraftProductsSummary.value =
            `Added ${res.data.added} line(s). ` +
            `Skipped existing: ${res.data.skipped_existing}, vendor mismatch: ${res.data.skipped_vendor_mismatch}, not found: ${res.data.skipped_not_found}.`;
        draftAddSkus.value = '';
        await load();
    } catch (e: unknown) {
        addDraftProductsError.value = e instanceof Error ? e.message : 'Failed to add products.';
    } finally {
        addingDraftProducts.value = false;
    }
}

async function patchChecklist(changes: Record<string, boolean>): Promise<void> {
    if (!po.value) return;
    checklistError.value = null;
    checklistBusy.value = true;

    const prev = po.value.workflow_checklist ?? {};
    po.value.workflow_checklist = { ...prev, ...changes };

    try {
        const res = await api.patch<{ data: PurchaseOrder }>(
            `/api/v1/purchase-orders/${po.value.id}/workflow-checklist`,
            changes,
            { validateStatus: () => true },
        );
        if (res.status !== 200) {
            const msg = (res.data as any)?.message as string | undefined;
            throw new Error(msg ?? `Failed to save checklist (HTTP ${res.status}).`);
        }
        const updatedPo = (res.data as any)?.data as PurchaseOrder | undefined;
        if (updatedPo && po.value) {
            po.value.workflow_checklist =
                updatedPo.workflow_checklist ?? po.value.workflow_checklist;
        }
    } catch (e: unknown) {
        // revert
        po.value.workflow_checklist = prev;
        checklistError.value = e instanceof Error ? e.message : 'Failed to save checklist.';
    } finally {
        checklistBusy.value = false;
    }
}

async function toggleChecklist(key: WorkflowChecklistKey, next: boolean): Promise<void> {
    const changes: Record<string, boolean> = { [key]: next };
    if (key === 'select_and_arrange_product_images' && !next) {
        changes.select_and_arrange_product_images_deferred = false;
    }
    if (key === 'crawl_desc_image_price' && !next) {
        changes.crawl_desc_image_price_skipped = false;
    }
    if (key === 'check_received_quantity' && !next) {
        changes.check_received_quantity_skipped = false;
    }
    await patchChecklist(changes);
}

async function skipCrawlStep(): Promise<void> {
    if (!po.value || checklist.value.crawl_desc_image_price) return;

    if (isPlamodVendor(po.value.vendor)) {
        const ok = window.confirm(
            'Skip crawling for this Plamod PO? New products will not get desc, images, or prices from crawl. You can run Crawl new later if needed.',
        );
        if (!ok) return;
    }

    await patchChecklist({
        crawl_desc_image_price: true,
        crawl_desc_image_price_skipped: true,
    });
}

async function skipCheckReceivedQuantityStep(): Promise<void> {
    if (!po.value || checklist.value.check_received_quantity) return;

    const ok = window.confirm(
        'Skip checking received quantity for this PO? Qty received will not be filled from an inventory check. You can still edit line Qty received or use shipped quantities as received later.',
    );
    if (!ok) return;

    await patchChecklist({
        check_received_quantity: true,
        check_received_quantity_skipped: true,
    });
}

async function deferImageCuration(): Promise<void> {
    if (!po.value || checklist.value.select_and_arrange_product_images) return;

    const ok = window.confirm(
        'Defer image curation for this PO? You can add and arrange product photos later. This checks off the step so the rest of the workflow can continue.',
    );
    if (!ok) return;

    await patchChecklist({
        select_and_arrange_product_images: true,
        select_and_arrange_product_images_deferred: true,
    });
}

function inventoryCheckLabel(c: InventoryCheckPickRow): string {
    const date = formatTorontoDateTime(c.created_at) || '—';
    const st = c.workflow_state ?? '—';
    const src = c.source ?? '—';
    const role = c.created_by_role ?? '—';
    const n = c.counts?.items ?? 0;

    return `${date} · ${st} · ${src} · ${role} · ${n} rows · ${c.id.slice(0, 8)}…`;
}

function formatApplyInventoryCheckWarning(w: ApplyInventoryCheckWarning): string {
    switch (w.kind) {
        case 'po_line_no_inventory_match':
            return `PO line #${w.purchase_order_item_id ?? '?'}: no inventory check row for SKU "${w.sku ?? '?'}"`;
        case 'check_sku_not_on_po':
            return `Check has SKU "${w.sku ?? '?'}" (${w.quantity_in_store ?? 0} scanned) but no matching PO line`;
        case 'po_line_empty_sku':
            return `PO line #${w.purchase_order_item_id ?? '?'}: empty SKU — skipped`;
        default:
            return `${w.kind}${w.sku != null ? ` (${w.sku})` : ''}`;
    }
}

async function loadInventoryChecksForPicker(): Promise<void> {
    inventoryChecksLoading.value = true;
    try {
        const res = await api.get<{
            data: InventoryCheckPickRow[];
            meta: { last_page: number };
        }>('/api/v1/inventory-check', { params: { per_page: 200 } });
        inventoryChecksList.value = res.data.data;
        inventoryChecksMetaLastPage.value = res.data.meta?.last_page ?? 1;
    } catch {
        inventoryChecksList.value = [];
        inventoryChecksMetaLastPage.value = 1;
    } finally {
        inventoryChecksLoading.value = false;
    }
}

async function applyInventoryCheckToQtyReceived(): Promise<void> {
    if (!po.value || selectedInventoryCheckId.value.trim() === '') return;
    applyingInventoryCheck.value = true;
    applyInventoryCheckError.value = null;
    applyInventoryCheckSummary.value = null;
    applyInventoryCheckWarnings.value = [];
    try {
        const res = await api.post<{
            ok: boolean;
            data: {
                lines_updated: number;
                total_received_added: number;
                already_applied: boolean;
                prior_total_received_added: number;
                warnings: ApplyInventoryCheckWarning[];
            };
        }>(
            `/api/v1/purchase-orders/${po.value.id}/apply-inventory-check`,
            { inventory_check_id: selectedInventoryCheckId.value.trim() },
            { validateStatus: () => true },
        );
        if (res.status !== 200) {
            const msg = (res.data as { message?: string })?.message;
            throw new Error(msg ?? `Failed to apply inventory check (HTTP ${res.status}).`);
        }
        const data = (
            res.data as {
                data?: {
                    lines_updated: number;
                    total_received_added: number;
                    already_applied: boolean;
                    prior_total_received_added: number;
                    warnings: ApplyInventoryCheckWarning[];
                };
            }
        ).data ?? {
            lines_updated: 0,
            total_received_added: 0,
            already_applied: false,
            prior_total_received_added: 0,
            warnings: [],
        };
        applyInventoryCheckSummary.value = data.already_applied
            ? `This inventory check was already applied to this PO (${data.prior_total_received_added} unit(s)); no quantities were added again.`
            : `Added ${data.total_received_added} received unit(s) across ${data.lines_updated} PO line(s). Existing received quantities were kept.`;
        applyInventoryCheckWarnings.value = Array.isArray(data.warnings) ? data.warnings : [];
        for (const k of Object.keys(qtyReceivedDrafts)) {
            delete qtyReceivedDrafts[Number(k)];
        }
        await load();
    } catch (e: unknown) {
        applyInventoryCheckError.value =
            e instanceof Error ? e.message : 'Failed to apply inventory check.';
    } finally {
        applyingInventoryCheck.value = false;
    }
}

async function applyReceivedQtyToAvailable(): Promise<void> {
    if (!po.value) return;
    applyingReceivedToAvailable.value = true;
    applyReceivedError.value = null;
    applyReceivedSummary.value = null;
    const token = newApplyReceivedProgressToken();
    const shopifySync = applyReceivedPullShopify.value || applyReceivedPushShopify.value;
    if (shopifySync) {
        startApplyReceivedProgress(token);
    }
    try {
        const postApply = async (): Promise<number> => {
            const res = await api.post<{
                ok: boolean;
                message?: string;
                issues?: Array<{ sku: string; reason: string }>;
                data: {
                    apply: {
                        products_updated: number;
                        total_added: number;
                        lines_considered: number;
                        skipped_missing_product_id: number;
                        skipped_non_positive_qty: number;
                        total_damaged: number;
                        total_already_applied: number;
                        lines_newly_applied: number;
                        lines_already_fully_applied: number;
                    };
                    shopify?: {
                        push?: {
                            pushed?: number;
                            failed?: number;
                            missing_mirror?: number;
                        } | null;
                    };
                    purchase_order?: PurchaseOrder;
                };
            }>(
                `/api/v1/purchase-orders/${po.value!.id}/apply-received-to-available`,
                {
                    pull_shopify: applyReceivedPullShopify.value,
                    push_shopify: applyReceivedPushShopify.value,
                    progress_token: shopifySync ? token : null,
                    close_open_store_preorders: applyReceivedOpenStorePreorders.value.length > 0,
                },
                { validateStatus: () => true, timeout: shopifySync ? 0 : undefined },
            );
            if (res.status === 422) {
                const body = res.data as {
                    code?: string;
                    message?: string;
                    issues?: Array<{ sku: string; reason: string }>;
                    open_store_preorders?: Array<{ id: string; sku: string; name: string }>;
                };
                if (body.code === 'open_store_preorders_require_confirm') {
                    applyReceivedOpenStorePreorders.value = Array.isArray(body.open_store_preorders)
                        ? body.open_store_preorders
                        : [];
                    throw new Error(
                        body.message ??
                            'Confirm closing open store-preorder offers before applying received.',
                    );
                }
                const issues = body.issues ?? [];
                if (await maybeFillReceivedFromShippedBeforePrepare(issues)) {
                    return postApply();
                }
                const msg = body.message ?? 'Apply received failed validation.';
                throw new Error(formatPoReceiveValidationError(msg, issues));
            }
            if (res.status !== 200) {
                const msg = res.data?.message;
                throw new Error(msg ?? `Failed to apply received qty (HTTP ${res.status}).`);
            }
            const data = res.data.data ?? ({} as (typeof res.data)['data']);
            const apply = data.apply ?? (data as unknown as typeof data.apply);
            const productsUpdated = Number(apply.products_updated ?? 0);
            const totalAdded = Number(apply.total_added ?? 0);
            const totalDamaged = Number(apply.total_damaged ?? 0);
            const alreadyApplied = Number(apply.total_already_applied ?? 0);
            const linesNewlyApplied = Number(apply.lines_newly_applied ?? 0);
            const skippedNonPositive = Number(apply.skipped_non_positive_qty ?? 0);
            const skippedMissingProductId = Number(apply.skipped_missing_product_id ?? 0);
            const closedOffers = Number(
                (data.apply as { store_preorders_closed?: number })?.store_preorders_closed ?? 0,
            );
            let summary =
                `Added ${totalAdded} remaining sellable unit(s) to available qty across ${productsUpdated} product(s) from ${linesNewlyApplied} PO line(s). ` +
                `${alreadyApplied} unit(s) were already applied; ${totalDamaged} damaged unit(s) remain excluded. ` +
                `Skipped ${skippedNonPositive} line(s) with no sellable received units and ${skippedMissingProductId} line(s) missing linked product.`;
            if (closedOffers > 0) {
                summary += ` Closed ${closedOffers} store-preorder offer(s) and switched them to retail.`;
            }
            const push = data.shopify?.push;
            if (push && typeof push.pushed === 'number') {
                summary += ` Pushed ${push.pushed} SKU(s) to Shopify.`;
                if ((push.failed ?? 0) > 0 || (push.missing_mirror ?? 0) > 0) {
                    summary += ` ${(push.failed ?? 0) + (push.missing_mirror ?? 0)} Shopify push issue(s) — check logs.`;
                }
            }
            applyReceivedSummary.value = summary;
            applyWorkflowPoResponse(data);
            applyReceivedDialogOpen.value = false;
            await load();
            await runWorkflowVerify();
            return res.status;
        };
        await postApply();
    } catch (e: unknown) {
        const axiosCode = (e as { code?: string })?.code;
        if (axiosCode === 'ECONNABORTED') {
            applyReceivedError.value =
                'Apply received timed out while syncing with Shopify. Refresh and check whether quantities updated before retrying.';
        } else {
            applyReceivedError.value =
                e instanceof Error ? e.message : 'Failed to apply received qty.';
        }
    } finally {
        stopApplyReceivedProgress();
        applyingReceivedToAvailable.value = false;
    }
}

onBeforeUnmount(() => {
    stopApplyReceivedProgress();
});
const draft = reactive<{
    vendor: string;
    supplier_order_id: string;
    shipment_tracking_numbers: string;
    shipment_method: '' | 'air' | 'sea';
    vendor_currency_code: string;
    ordered_date: string;
    shipped_date: string;
    estimated_arrival_date: string;
    received_date: string;
    fully_on_shelves_date: string;
    shipping_total: string;
    surcharge_total: string;
    product_total: string;
    vendor_product_total: string;
    vendor_shipping_total: string;
    notes: string;
    exclude_from_latest_arrivals_ordering: boolean;
}>({
    vendor: '',
    supplier_order_id: '',
    shipment_tracking_numbers: '',
    shipment_method: '',
    vendor_currency_code: 'CAD',
    ordered_date: '',
    shipped_date: '',
    estimated_arrival_date: '',
    received_date: '',
    fully_on_shelves_date: '',
    shipping_total: '',
    surcharge_total: '',
    product_total: '',
    vendor_product_total: '',
    vendor_shipping_total: '',
    notes: '',
    exclude_from_latest_arrivals_ordering: false,
});

const totalUnitsReceived = computed<number>(() => {
    return po.value?.items.reduce((sum, it) => sum + (it.qty_received ?? 0), 0) ?? 0;
});

const hasAnyQtyReceivedEntered = computed<boolean>(() => {
    return (po.value?.items ?? []).some((it) => it.qty_received !== null);
});

const totalQtyOrdered = computed<number>(() => {
    return po.value?.items.reduce((sum, it) => sum + (it.qty_ordered ?? 0), 0) ?? 0;
});

const totalQtyShipped = computed<number>(() => {
    return po.value?.items.reduce((sum, it) => sum + (it.qty_shipped ?? 0), 0) ?? 0;
});

const totalQtyReceived = computed<number>(() => {
    return po.value?.items.reduce((sum, it) => sum + (it.qty_received ?? 0), 0) ?? 0;
});

const totalQtyAppliedToInventory = computed<number>(() => {
    return po.value?.items.reduce((sum, it) => sum + it.qty_applied_to_inventory, 0) ?? 0;
});

const totalQtyDamaged = computed<number>(() => {
    return po.value?.items.reduce((sum, it) => sum + it.qty_damaged, 0) ?? 0;
});

const totalStorePreorderUnfulfilledQty = computed<number>(() => {
    return (
        po.value?.items.reduce((sum, it) => sum + (it.store_preorder_unfulfilled_qty ?? 0), 0) ?? 0
    );
});

function storePreorderOrdersHref(sku: string): string {
    const trimmed = sku.trim();
    const params = new URLSearchParams({
        preorder: 'only',
        status: 'eligible',
        fulfillment: 'unfulfilled',
        from: shopifyOrderAllTimeFromDate(),
    });
    if (trimmed !== '') {
        params.set('sku', trimmed);
    }

    return `/orders?${params.toString()}`;
}

const totalSkuCount = computed<number>(() => {
    const items = po.value?.items ?? [];
    const unique = new Set<string>();
    for (const it of items) {
        const sku = it.sku.trim();
        if (sku !== '') unique.add(sku);
    }
    return unique.size;
});

const totalUnitsForAllocation = computed<number>(() => {
    // Use received totals when qty_received has been entered (including zero); otherwise use ordered totals.
    if (hasAnyQtyReceivedEntered.value) return totalUnitsReceived.value;
    return po.value?.items.reduce((sum, it) => sum + (it.qty_ordered ?? 0), 0) ?? 0;
});

function qtyForAllocation(item: PurchaseOrderItem): number {
    return item.qty_received !== null ? item.qty_received : (item.qty_ordered ?? 0);
}

const allocationQtyNote = computed<string | null>(() => {
    if (!po.value) return null;
    const hasTotals =
        (po.value.shipping_total ?? '') !== '' || (po.value.surcharge_total ?? '') !== '';
    if (!hasTotals) return null;
    if (totalUnitsForAllocation.value > 0) return null;
    if (po.value.items.length === 0) return null;
    return 'Cannot compute per-unit amounts because all quantities are 0. Set qty ordered/received to enable ship/unit + landed.';
});

function moneyToCents(value: string | null | undefined): number | null {
    if (value === null || value === undefined) return null;
    const s = String(value).trim();
    if (s === '') return null;

    const clean = s.replace(/[^0-9.\-]/g, '');
    if (clean === '' || clean === '-' || !/^-?\d+(\.\d+)?$/.test(clean)) return null;

    const neg = clean.startsWith('-');
    const raw = neg ? clean.slice(1) : clean;
    const parts = raw.split('.', 2);
    const whole = parts[0] === '' ? '0' : parts[0];
    const frac = (parts[1] ?? '').padEnd(3, '0'); // need 3rd digit for rounding
    const cents2 = frac.slice(0, 2);
    const third = Number(frac[2] ?? '0');

    let cents = Number(whole) * 100 + Number(cents2);
    if (third >= 5) cents += 1;

    return neg ? -cents : cents;
}

function centsToMoney(cents: number): string {
    const sign = cents < 0 ? '-' : '';
    const abs = Math.abs(cents);
    const dollars = Math.floor(abs / 100);
    const rem = abs % 100;
    return `${sign}${dollars}.${String(rem).padStart(2, '0')}`;
}

function perUnitCents(totalCents: number | null, units: number): number | null {
    if (totalCents === null) return null;
    if (units <= 0) return null;
    // half-up rounding for positive values (these totals are non-negative in our domain)
    return Math.floor((totalCents + units / 2) / units);
}

const shippingPerUnitCents = computed<number | null>(() => {
    const total = moneyToCents(po.value?.shipping_total ?? null);
    return perUnitCents(total, totalUnitsForAllocation.value);
});

const surchargePerUnitCents = computed<number | null>(() => {
    const total = moneyToCents(po.value?.surcharge_total ?? null);
    return perUnitCents(total, totalUnitsForAllocation.value);
});

type TotalsCheck = {
    ok: boolean;
    // deltas are header - computed, in cents
    deltas: {
        product: number | null;
        shipping: number | null;
        surcharge: number | null;
        landed_total: number | null;
    };
    computed: {
        product_total: number | null; // cents
        shipping_total_allocated: number | null; // cents (from rounded ship/unit allocation)
        surcharge_total_allocated: number | null; // cents (from rounded surcharge/unit allocation)
        landed_lines_total: number | null; // cents
        po_grand_total: number | null; // cents (header product+shipping+surcharge)
    };
    missing_unit_cost_lines: number;
};

const totalsCheck = computed<TotalsCheck>(() => {
    const toleranceCents = 5;

    const units = totalUnitsForAllocation.value;
    const headerProduct = moneyToCents(po.value?.product_total ?? null);
    const headerShipping = moneyToCents(po.value?.shipping_total ?? null);
    const headerSurcharge = moneyToCents(po.value?.surcharge_total ?? null);

    let computedProduct: number | null = 0;
    if (po.value?.items) {
        for (const it of po.value.items) {
            const qty = qtyForAllocation(it);
            if (qty <= 0) continue;
            const unitCents = moneyToCents(it.unit_cost ?? null);
            if (unitCents === null) continue;
            computedProduct += unitCents * qty;
        }
    }
    if (!po.value?.items || po.value.items.length === 0) {
        computedProduct = 0;
    }

    const deltaProduct = headerProduct === null ? null : headerProduct - computedProduct;

    // For shipping/surcharge, we crosscheck against "allocated" totals using rounded per-unit cents.
    // This catches cases where the per-unit display rounding cannot reconcile back to the header total.
    let shippingAllocated: number | null = null;
    let surchargeAllocated: number | null = null;
    let deltaShipping: number | null = null;
    let deltaSurcharge: number | null = null;

    if (units > 0 && headerShipping !== null) {
        const perUnitCents = Math.round(headerShipping / units);
        shippingAllocated = perUnitCents * units;
        deltaShipping = headerShipping - shippingAllocated;
    }
    if (units > 0 && headerSurcharge !== null) {
        const perUnitCents = Math.round(headerSurcharge / units);
        surchargeAllocated = perUnitCents * units;
        deltaSurcharge = headerSurcharge - surchargeAllocated;
    }

    const okProduct = deltaProduct === null ? true : Math.abs(deltaProduct) <= toleranceCents;
    const okShipping = deltaShipping === null ? true : Math.abs(deltaShipping) <= toleranceCents;
    const okSurcharge = deltaSurcharge === null ? true : Math.abs(deltaSurcharge) <= toleranceCents;

    // Check-and-balance requested by user:
    // sum(line landed * qty) should reconcile to PO grand total.
    let landedLinesTotal = 0;
    let missingUnitCostLines = 0;
    const shipUnit = shippingPerUnitCents.value ?? 0;
    const surchargeUnit = surchargePerUnitCents.value ?? 0;
    if (po.value?.items) {
        for (const it of po.value.items) {
            const qty = qtyForAllocation(it);
            if (qty <= 0) continue;
            const unitCents = moneyToCents(it.unit_cost ?? null);
            if (unitCents === null) {
                missingUnitCostLines++;
                continue;
            }
            const itemShip = shipCentsForItem(it) ?? shipUnit;
            landedLinesTotal += (unitCents + itemShip + surchargeUnit) * qty;
        }
    }

    const poGrandTotal = (headerProduct ?? 0) + (headerShipping ?? 0) + (headerSurcharge ?? 0);
    const deltaLandedTotal = poGrandTotal - landedLinesTotal;
    const okLanded = missingUnitCostLines === 0 && Math.abs(deltaLandedTotal) <= toleranceCents;

    return {
        ok: okProduct && okShipping && okSurcharge && okLanded,
        deltas: {
            product: deltaProduct,
            shipping: deltaShipping,
            surcharge: deltaSurcharge,
            landed_total: deltaLandedTotal,
        },
        computed: {
            product_total: computedProduct,
            shipping_total_allocated: shippingAllocated,
            surcharge_total_allocated: surchargeAllocated,
            landed_lines_total: landedLinesTotal,
            po_grand_total: poGrandTotal,
        },
        missing_unit_cost_lines: missingUnitCostLines,
    };
});

function formatCentsDelta(cents: number | null): string {
    if (cents === null) return '—';
    const sign = cents === 0 ? '' : cents > 0 ? '+' : '−';
    const abs = Math.abs(cents);
    return `${sign}$${(abs / 100).toFixed(2)}`;
}

function shipCentsForItem(item: PurchaseOrderItem): number | null {
    const line = moneyToCents(item.shipping_per_unit ?? null);
    if (line !== null) return line;
    return shippingPerUnitCents.value;
}

function landedFor(
    unitCost: string | null,
    shipPerUnitCents: number | null,
    surchargeUnitCents: number | null,
): string {
    const unitCents = moneyToCents(unitCost ?? null);
    if (unitCents === null) return '';
    const ship = shipPerUnitCents ?? 0;
    const surcharge = surchargeUnitCents ?? 0;
    return centsToMoney(unitCents + ship + surcharge);
}

async function loadProductVendorOptions(): Promise<void> {
    try {
        const res = await api.get<{ data: { vendors: string[] } }>(
            '/api/v1/products/filter-options',
        );
        productVendorOptions.value = (res.data.data?.vendors ?? []).filter(
            (v) => typeof v === 'string' && v.trim() !== '',
        );
    } catch {
        productVendorOptions.value = [];
    }
}

async function loadSellingPriceHistory(): Promise<void> {
    if (!po.value) return;
    sellingPriceHistoryLoading.value = true;
    sellingPriceHistoryError.value = null;
    try {
        const res = await api.get<{ data: { entries: PoSellingPriceHistoryEntry[] } }>(
            `/api/v1/purchase-orders/${po.value.id}/selling-price-history`,
        );
        sellingPriceHistory.value = res.data.data.entries ?? [];
    } catch {
        sellingPriceHistoryError.value = 'Failed to load selling price history.';
        sellingPriceHistory.value = [];
    } finally {
        sellingPriceHistoryLoading.value = false;
    }
}

async function load(): Promise<void> {
    loading.value = true;
    error.value = null;
    try {
        const res = await api.get<{ data: PurchaseOrder }>(`/api/v1/purchase-orders/${id.value}`);
        po.value = res.data.data;
        if (!editOpen.value && po.value) {
            draft.vendor = po.value.vendor ?? '';
            draft.supplier_order_id = po.value.supplier_order_id ?? '';
            draft.shipment_tracking_numbers = (po.value.shipment_tracking_numbers ?? []).join('\n');
            draft.vendor_currency_code = po.value.vendor_currency_code ?? 'CAD';
            draft.ordered_date = po.value.ordered_date ?? '';
            draft.shipped_date = po.value.shipped_date ?? '';
            draft.estimated_arrival_date = po.value.estimated_arrival_date ?? '';
            draft.received_date = po.value.received_date ?? '';
            draft.fully_on_shelves_date = po.value.fully_on_shelves_date ?? '';
            draft.shipping_total = po.value.shipping_total ?? '';
            draft.surcharge_total = po.value.surcharge_total ?? '';
            draft.product_total = po.value.product_total ?? '';
            draft.vendor_product_total = po.value.vendor_product_total ?? '';
            draft.vendor_shipping_total = po.value.vendor_shipping_total ?? '';
            draft.notes = po.value.notes ?? '';
            draft.exclude_from_latest_arrivals_ordering =
                po.value.exclude_from_latest_arrivals_ordering ?? false;
            draft.shipment_method = po.value.shipment_method ?? '';
        }
    } catch (err: unknown) {
        if (isAxiosError(err) && err.response?.status === 404) {
            error.value =
                'Purchase order not found. It may have been deleted or the link is from an older database backup — open it from Purchase Orders → List.';
        } else {
            error.value = 'Failed to load purchase order.';
        }
    } finally {
        loading.value = false;
        if (po.value) {
            void resolveTrackingNumbers(poTrackingNumbers());
            await Promise.all([runWorkflowVerify(), loadSellingPriceHistory()]);
        }
    }
}

function startEdit(): void {
    if (!po.value) return;
    editOpen.value = true;
    draft.vendor = po.value.vendor ?? '';
    draft.supplier_order_id = po.value.supplier_order_id ?? '';
    draft.shipment_tracking_numbers = (po.value.shipment_tracking_numbers ?? []).join('\n');
    draft.vendor_currency_code = po.value.vendor_currency_code ?? 'CAD';
    draft.ordered_date = po.value.ordered_date ?? '';
    draft.shipped_date = po.value.shipped_date ?? '';
    draft.estimated_arrival_date = po.value.estimated_arrival_date ?? '';
    draft.received_date = po.value.received_date ?? '';
    draft.fully_on_shelves_date = po.value.fully_on_shelves_date ?? '';
    draft.shipping_total = po.value.shipping_total ?? '';
    draft.surcharge_total = po.value.surcharge_total ?? '';
    draft.product_total = po.value.product_total ?? '';
    draft.vendor_product_total = po.value.vendor_product_total ?? '';
    draft.vendor_shipping_total = po.value.vendor_shipping_total ?? '';
    draft.notes = po.value.notes ?? '';
    draft.exclude_from_latest_arrivals_ordering =
        po.value.exclude_from_latest_arrivals_ordering ?? false;
    draft.shipment_method = po.value.shipment_method ?? '';
}

function cancelEdit(): void {
    editOpen.value = false;
    error.value = null;
}

async function save(): Promise<void> {
    if (!po.value) return;
    saving.value = true;
    error.value = null;
    try {
        const payload = {
            vendor: draft.vendor.trim(),
            supplier_order_id:
                draft.supplier_order_id.trim() === '' ? null : draft.supplier_order_id.trim(),
            shipment_tracking_numbers: parseShipmentTrackingNumbers(
                draft.shipment_tracking_numbers,
            ),
            vendor_currency_code: draft.vendor_currency_code.trim().toUpperCase(),
            ordered_date: draft.ordered_date || null,
            shipped_date: draft.shipped_date || null,
            estimated_arrival_date: draft.estimated_arrival_date || null,
            received_date: draft.received_date || null,
            fully_on_shelves_date: draft.fully_on_shelves_date || null,
            shipping_total: draft.shipping_total.trim() === '' ? null : draft.shipping_total.trim(),
            surcharge_total:
                draft.surcharge_total.trim() === '' ? null : draft.surcharge_total.trim(),
            product_total: draft.product_total.trim() === '' ? null : draft.product_total.trim(),
            vendor_product_total:
                draft.vendor_product_total.trim() === '' ? null : draft.vendor_product_total.trim(),
            vendor_shipping_total:
                draft.vendor_shipping_total.trim() === ''
                    ? null
                    : draft.vendor_shipping_total.trim(),
            notes: draft.notes.trim() === '' ? null : draft.notes.trim(),
            exclude_from_latest_arrivals_ordering: draft.exclude_from_latest_arrivals_ordering,
            shipment_method: draft.shipment_method === '' ? null : draft.shipment_method,
        };

        const res = await api.patch<{ data: PurchaseOrder }>(
            `/api/v1/purchase-orders/${po.value.id}`,
            payload,
        );
        po.value = res.data.data;
        editOpen.value = false;
        void resolveTrackingNumbers(poTrackingNumbers());
    } catch {
        error.value = 'Failed to save purchase order.';
    } finally {
        saving.value = false;
    }
}

async function deletePo(): Promise<void> {
    if (!po.value) return;
    const lineCount = po.value.items?.length ?? po.value.counts.items ?? 0;
    const hasReceived = (po.value.items ?? []).some((it) => (it.qty_received ?? 0) > 0);
    if (hasReceived) {
        error.value =
            'Cannot delete a purchase order that has received inventory. This would corrupt inventory history.';
        return;
    }

    const msg =
        lineCount > 0
            ? `Delete this purchase order and its ${lineCount} line item(s)? This cannot be undone.`
            : 'Delete this purchase order? This cannot be undone.';
    if (!window.confirm(msg)) {
        return;
    }

    deleting.value = true;
    error.value = null;

    try {
        const res = await api.delete<{ message?: string }>(
            `/api/v1/purchase-orders/${po.value.id}`,
            {
                validateStatus: () => true,
            },
        );
        if (res.status !== 200) {
            error.value = res.data?.message ?? 'Failed to delete purchase order.';
            return;
        }
        window.location.assign('/purchase-orders');
    } catch {
        error.value = 'Failed to delete purchase order.';
    } finally {
        deleting.value = false;
    }
}

function startQtyOrderedEdit(itemId: number, current: number | null): void {
    editingQtyOrderedId.value = itemId;
    if (qtyOrderedDrafts[itemId] === undefined) {
        qtyOrderedDrafts[itemId] = current === null ? '' : String(current);
    }
}

function updateQtyOrderedDraft(itemId: number, value: string): void {
    qtyOrderedDrafts[itemId] = value;
}

function commitQtyOrderedEdit(itemId: number): void {
    if (editingQtyOrderedId.value !== itemId) return;
    editingQtyOrderedId.value = null;
    const value = qtyOrderedDrafts[itemId] ?? '';
    delete qtyOrderedDrafts[itemId];
    void saveQtyOrdered(itemId, value);
}

function startQtyShippedEdit(itemId: number, current: number | null): void {
    editingQtyShippedId.value = itemId;
    if (qtyShippedDrafts[itemId] === undefined) {
        qtyShippedDrafts[itemId] = current === null ? '' : String(current);
    }
}

function updateQtyShippedDraft(itemId: number, value: string): void {
    qtyShippedDrafts[itemId] = value;
}

function commitQtyShippedEdit(itemId: number): void {
    if (editingQtyShippedId.value !== itemId) return;
    editingQtyShippedId.value = null;
    const value = qtyShippedDrafts[itemId] ?? '';
    delete qtyShippedDrafts[itemId];
    void saveQtyShipped(itemId, value);
}

function startBarcodeEdit(itemId: number, current: string | null): void {
    editingBarcodeItemId.value = itemId;
    if (barcodeDrafts[itemId] === undefined) {
        barcodeDrafts[itemId] = current ?? '';
    }
}

function updateBarcodeDraft(itemId: number, value: string): void {
    barcodeDrafts[itemId] = value;
}

function commitBarcodeEdit(itemId: number): void {
    if (editingBarcodeItemId.value !== itemId) return;
    editingBarcodeItemId.value = null;
    const value = barcodeDrafts[itemId] ?? '';
    delete barcodeDrafts[itemId];
    void saveBarcode(itemId, value);
}

function setProductBarcodeLocal(productId: string, barcode: string | null): void {
    if (!po.value) return;
    for (const item of po.value.items) {
        if (item.product_id === productId) {
            item.product_barcode = barcode;
        }
    }
}

async function saveBarcode(itemId: number, value: string | null): Promise<void> {
    if (!po.value) return;
    itemQtyError.value = null;

    const row = po.value.items.find((it) => it.id === itemId);
    if (!row) {
        itemQtyError.value = 'Failed to save barcode.';
        return;
    }

    const productId = typeof row.product_id === 'string' ? row.product_id.trim() : '';
    if (productId === '') {
        itemQtyError.value = 'Cannot save barcode for a line without product id.';
        return;
    }

    const previous = row.product_barcode ?? null;
    const barcode = value !== null && value.trim() !== '' ? value.trim() : null;
    savingBarcodeProductId.value = productId;

    try {
        setProductBarcodeLocal(productId, barcode);

        const res = await api.patch(
            `/api/v1/products/${productId}/barcode`,
            { barcode },
            { validateStatus: () => true },
        );

        if (res.status < 200 || res.status >= 300) {
            setProductBarcodeLocal(productId, previous);
            itemQtyError.value = (res.data as any)?.message ?? 'Failed to save barcode.';
            return;
        }

        const saved = (res.data as any)?.data?.barcode as string | null | undefined;
        setProductBarcodeLocal(productId, saved ?? null);
    } catch {
        setProductBarcodeLocal(productId, previous);
        itemQtyError.value = 'Failed to save barcode.';
    } finally {
        if (savingBarcodeProductId.value === productId) {
            savingBarcodeProductId.value = null;
        }
    }
}

function setProductVendorLocal(productId: string, vendor: string | null): void {
    if (!po.value) return;
    for (const item of po.value.items) {
        if (item.product_id === productId) {
            item.product_vendor = vendor;
            item.product_vendor_missing = vendor === null || vendor.trim() === '';
        }
    }
    if (po.value.counts) {
        po.value.counts.unassigned_product_vendor = po.value.items.filter(
            (it) => it.product_vendor_missing,
        ).length;
    }
}

function startProductVendorEdit(itemId: number, current: string | null): void {
    editingProductVendorItemId.value = itemId;
    if (productVendorDrafts[itemId] === undefined) {
        productVendorDrafts[itemId] = current ?? '';
    }
}

function updateProductVendorDraft(itemId: number, value: string): void {
    productVendorDrafts[itemId] = value;
}

function registerProductVendorOption(vendor: string | null | undefined): void {
    productVendorOptions.value = mergeVendorOption(productVendorOptions.value, vendor);
}

function commitProductVendorEdit(itemId: number): void {
    if (editingProductVendorItemId.value !== itemId) return;
    editingProductVendorItemId.value = null;
    const value = productVendorDrafts[itemId] ?? '';
    delete productVendorDrafts[itemId];
    void saveProductVendor(itemId, value);
}

async function saveProductVendor(itemId: number, value: string): Promise<void> {
    if (!po.value) return;
    itemQtyError.value = null;

    const row = po.value.items.find((it) => it.id === itemId);
    if (!row) {
        itemQtyError.value = 'Failed to save product vendor.';
        return;
    }

    const productId = typeof row.product_id === 'string' ? row.product_id.trim() : '';
    if (productId === '') {
        itemQtyError.value = 'Cannot set vendor for a line without product id.';
        return;
    }

    const previous = row.product_vendor ?? null;
    const vendor = value.trim() === '' ? null : value.trim();
    if (vendor === previous) {
        return;
    }

    savingProductVendorProductId.value = productId;

    try {
        setProductVendorLocal(productId, vendor);

        const res = await api.patch(
            `/api/v1/products/${productId}/vendor`,
            { vendor },
            { validateStatus: () => true },
        );

        if (res.status < 200 || res.status >= 300) {
            setProductVendorLocal(productId, previous);
            itemQtyError.value = (res.data as any)?.message ?? 'Failed to save product vendor.';
            return;
        }

        const saved = (res.data as any)?.data?.vendor as string | null | undefined;
        setProductVendorLocal(productId, saved ?? null);
        registerProductVendorOption(saved ?? vendor);
    } catch {
        setProductVendorLocal(productId, previous);
        itemQtyError.value = 'Failed to save product vendor.';
    } finally {
        if (savingProductVendorProductId.value === productId) {
            savingProductVendorProductId.value = null;
        }
    }
}

function parseUnitCostOrNull(value: string): number | null {
    const v = value.trim();
    if (v === '') return null;
    const n = parseMoney(v);
    if (n === null || n < 0) return null;
    return n;
}

function startUnitCostEdit(itemId: number, current: string | null): void {
    editingUnitCostId.value = itemId;
    if (unitCostDrafts[itemId] === undefined) {
        unitCostDrafts[itemId] = current ?? '';
    }
}

function updateUnitCostDraft(itemId: number, value: string): void {
    unitCostDrafts[itemId] = value;
}

function commitUnitCostEdit(itemId: number): void {
    if (editingUnitCostId.value !== itemId) return;
    editingUnitCostId.value = null;
    const value = unitCostDrafts[itemId] ?? '';
    delete unitCostDrafts[itemId];
    void saveUnitCost(itemId, value);
}

async function saveUnitCost(itemId: number, value: string): Promise<void> {
    if (!po.value) return;
    itemQtyError.value = null;
    savingUnitCost.value = itemId;

    const row = po.value.items.find((it) => it.id === itemId);
    const previous = row?.unit_cost ?? null;
    const next = parseUnitCostOrNull(value);

    if (value.trim() !== '' && next === null) {
        itemQtyError.value = 'Unit cost must be a non-negative number.';
        savingUnitCost.value = null;
        return;
    }

    try {
        if (row) row.unit_cost = next === null ? null : next.toFixed(2);

        const res = await api.patch(
            `/api/v1/purchase-order-items/${itemId}`,
            { unit_cost: next },
            { validateStatus: () => true },
        );

        if (res.status < 200 || res.status >= 300) {
            if (row) row.unit_cost = previous;
            itemQtyError.value = (res.data as any)?.message ?? 'Failed to save unit cost.';
            return;
        }

        const saved = (res.data as any)?.data as PurchaseOrderItem | undefined;
        if (saved && row) {
            row.unit_cost = saved.unit_cost ?? null;
        }
    } catch {
        if (row) row.unit_cost = previous;
        itemQtyError.value = 'Failed to save unit cost.';
    } finally {
        savingUnitCost.value = null;
    }
}

function parseQtyOrNull(value: string): number | null {
    const v = value.trim();
    if (v === '') return null;
    const n = Number(v);
    if (!Number.isFinite(n) || !Number.isInteger(n) || n < 0) return null;
    return n;
}

function effectiveQtyOrdered(item: PurchaseOrderItem): number | null {
    if (qtyOrderedDrafts[item.id] !== undefined) {
        return parseQtyOrNull(qtyOrderedDrafts[item.id] ?? '');
    }
    return item.qty_ordered;
}

function effectiveQtyReceived(item: PurchaseOrderItem): number | null {
    if (qtyReceivedDrafts[item.id] !== undefined) {
        return parseQtyOrNull(qtyReceivedDrafts[item.id] ?? '');
    }
    return item.qty_received;
}

function isQtyReceivedMismatch(item: PurchaseOrderItem): boolean {
    const ordered = effectiveQtyOrdered(item);
    const received = effectiveQtyReceived(item);
    if (ordered === null || received === null) return false;
    return ordered !== received;
}

async function saveQtyOrdered(itemId: number, value: string): Promise<void> {
    if (!po.value) return;
    itemQtyError.value = null;
    savingQtyOrdered.value = itemId;

    const next = parseQtyOrNull(value);
    const row = po.value.items.find((it) => it.id === itemId);
    const previous = row?.qty_ordered ?? null;

    try {
        if (row) row.qty_ordered = next;

        const res = await api.patch(
            `/api/v1/purchase-order-items/${itemId}`,
            { qty_ordered: next },
            { validateStatus: () => true },
        );

        if (res.status < 200 || res.status >= 300) {
            if (row) row.qty_ordered = previous;
            itemQtyError.value = (res.data as any)?.message ?? 'Failed to save qty ordered.';
            return;
        }

        const saved = (res.data as any)?.data as PurchaseOrderItem | undefined;
        if (saved && row) {
            row.qty_ordered = saved.qty_ordered ?? null;
        }
    } catch {
        if (row) row.qty_ordered = previous;
        itemQtyError.value = 'Failed to save qty ordered.';
    } finally {
        savingQtyOrdered.value = null;
    }
}

async function saveQtyShipped(itemId: number, value: string): Promise<void> {
    if (!po.value) return;
    itemQtyError.value = null;
    savingQtyShipped.value = itemId;

    const next = parseQtyOrNull(value);
    const row = po.value.items.find((it) => it.id === itemId);
    const previous = row?.qty_shipped ?? null;

    try {
        if (row) row.qty_shipped = next;

        const res = await api.patch(
            `/api/v1/purchase-order-items/${itemId}`,
            { qty_shipped: next },
            { validateStatus: () => true },
        );

        if (res.status < 200 || res.status >= 300) {
            if (row) row.qty_shipped = previous;
            itemQtyError.value = (res.data as any)?.message ?? 'Failed to save qty shipped.';
            return;
        }

        const saved = (res.data as any)?.data as PurchaseOrderItem | undefined;
        if (saved && row) {
            row.qty_shipped = saved.qty_shipped ?? null;
        }
    } catch {
        if (row) row.qty_shipped = previous;
        itemQtyError.value = 'Failed to save qty shipped.';
    } finally {
        savingQtyShipped.value = null;
    }
}

function purchaseOrderItemSearchHaystack(item: PurchaseOrderItem): string {
    return [
        item.sku,
        item.product_name ?? '',
        item.product_barcode ?? '',
        item.product_handle ?? '',
        item.product_vendor ?? '',
        item.vendor,
    ]
        .join(' ')
        .toLowerCase();
}

function purchaseOrderItemMatchesSearch(item: PurchaseOrderItem, query: string): boolean {
    const q = query.trim().toLowerCase();
    if (q === '') return true;
    const haystack = purchaseOrderItemSearchHaystack(item);
    const terms = q.split(/\s+/).filter((term) => term !== '');
    return terms.every((term) => haystack.includes(term));
}

const filteredPoItems = computed<PurchaseOrderItem[]>(() => {
    const items = po.value?.items ?? [];
    const query = itemsSearch.value;
    if (query.trim() === '') return items;
    return items.filter((item) => purchaseOrderItemMatchesSearch(item, query));
});

function toggleItemsSort(key: PoItemSortKey): void {
    if (itemsSortBy.value === key) {
        itemsSortDir.value = itemsSortDir.value === 'asc' ? 'desc' : 'asc';
        return;
    }
    itemsSortBy.value = key;
    itemsSortDir.value = 'asc';
}

const sortedFilteredPoItems = computed<PurchaseOrderItem[]>(() =>
    sortPoItems(
        filteredPoItems.value,
        itemsSortBy.value,
        itemsSortDir.value,
        shippingPerUnitCents.value,
        surchargePerUnitCents.value,
    ),
);

function toggleAllItems(checked: boolean): void {
    if (!po.value) return;
    const visible = filteredPoItems.value;
    if (!checked) {
        const next = new Set(selectedItemIds.value);
        for (const it of visible) {
            next.delete(it.id);
        }
        selectedItemIds.value = next;
        return;
    }
    const next = new Set(selectedItemIds.value);
    for (const it of visible) {
        next.add(it.id);
    }
    selectedItemIds.value = next;
}

function toggleItemSelection(itemId: number, checked: boolean): void {
    const next = new Set(selectedItemIds.value);
    if (checked) next.add(itemId);
    else next.delete(itemId);
    selectedItemIds.value = next;
}

const allItemsSelected = computed<boolean>(() => {
    const visible = filteredPoItems.value;
    if (visible.length === 0) return false;
    return visible.every((it) => selectedItemIds.value.has(it.id));
});

async function confirmBulkUpdate(payload: { changes: PoItemsBulkChanges }): Promise<void> {
    if (!po.value) return;
    bulkError.value = null;
    bulkUpdating.value = true;

    try {
        const ids = Array.from(selectedItemIds.value);
        if (ids.length === 0) {
            bulkError.value = 'No items selected.';
            return;
        }

        const res = await api.patch(
            `/api/v1/purchase-orders/${po.value.id}/items`,
            { ids, changes: payload.changes },
            { validateStatus: () => true },
        );

        if (res.status < 200 || res.status >= 300) {
            bulkError.value = (res.data as any)?.message ?? 'Bulk update failed.';
            return;
        }

        po.value = (res.data as any)?.data ?? po.value;
        bulkUpdateOpen.value = false;
    } catch {
        bulkError.value = 'Bulk update failed.';
    } finally {
        bulkUpdating.value = false;
    }
}

function mapWaterDecalPreviewRows(raw: unknown[]): WaterDecalPromoteRow[] {
    return raw.map((row) => {
        const r = row as WaterDecalPromoteRow;
        return {
            ...r,
            confirm_merge: false,
        };
    });
}

async function loadWaterDecalPreview(rowsOverride?: WaterDecalPromoteRow[]): Promise<void> {
    if (!po.value) return;

    const ids = Array.from(selectedItemIds.value);
    if (ids.length === 0) {
        waterDecalPromoteError.value = 'No items selected.';
        return;
    }

    waterDecalPreviewBusy.value = true;
    waterDecalPromoteError.value = null;

    try {
        const proposed =
            rowsOverride?.map((row) => ({
                item_id: row.item_id,
                proposed_sku: row.proposed_sku,
            })) ?? [];

        const res = await api.post(
            `/api/v1/purchase-orders/${po.value.id}/water-decals/preview`,
            {
                item_ids: ids,
                ...(proposed.length > 0 ? { proposed } : {}),
            },
            { validateStatus: () => true },
        );

        if (res.status < 200 || res.status >= 300) {
            waterDecalPromoteError.value =
                (res.data as { message?: string })?.message ?? 'Preview failed.';
            return;
        }

        const payload = res.data as { rows?: unknown[] };
        const mapped = mapWaterDecalPreviewRows(payload.rows ?? []);
        if (rowsOverride !== undefined) {
            const byId = new Map(rowsOverride.map((row) => [row.item_id, row]));
            waterDecalPromoteRows.value = mapped.map((row) => {
                const prior = byId.get(row.item_id);
                if (prior === undefined) {
                    return row;
                }

                return {
                    ...row,
                    proposed_description: prior.proposed_description,
                    proposed_vendor: prior.proposed_vendor,
                    proposed_type: prior.proposed_type,
                    confirm_merge: prior.confirm_merge,
                };
            });
        } else {
            waterDecalPromoteRows.value = mapped;
        }
    } catch {
        waterDecalPromoteError.value = 'Preview failed.';
    } finally {
        waterDecalPreviewBusy.value = false;
    }
}

async function openWaterDecalPromote(): Promise<void> {
    waterDecalPromoteOpen.value = true;
    waterDecalPromoteRows.value = [];
    await loadWaterDecalPreview();
}

async function refreshWaterDecalPreview(rows: WaterDecalPromoteRow[]): Promise<void> {
    waterDecalPromoteRows.value = rows;
    await loadWaterDecalPreview(rows);
}

async function confirmWaterDecalPromote(rows: WaterDecalPromoteRow[]): Promise<void> {
    if (!po.value) return;

    waterDecalPromoteBusy.value = true;
    waterDecalPromoteError.value = null;

    try {
        const res = await api.post(
            `/api/v1/purchase-orders/${po.value.id}/water-decals/apply`,
            {
                rows: rows.map((row) => ({
                    item_id: row.item_id,
                    sku: row.proposed_sku,
                    description: row.proposed_description,
                    vendor: row.proposed_vendor,
                    type: row.proposed_type,
                    confirm_merge: row.confirm_merge,
                })),
            },
            { validateStatus: () => true },
        );

        if (res.status < 200 || res.status >= 300) {
            waterDecalPromoteError.value =
                (
                    res.data as {
                        message?: string;
                        water_decals?: { errors?: Record<number, string> };
                    }
                )?.message ??
                Object.values(
                    (res.data as { water_decals?: { errors?: Record<number, string> } })
                        ?.water_decals?.errors ?? {},
                ).join(' ') ??
                'Apply failed.';
            return;
        }

        po.value = (res.data as { data?: PurchaseOrder })?.data ?? po.value;
        waterDecalPromoteOpen.value = false;
        selectedItemIds.value = new Set();
        await load();
    } catch {
        waterDecalPromoteError.value = 'Apply failed.';
    } finally {
        waterDecalPromoteBusy.value = false;
    }
}

function startQtyReceivedEdit(itemId: number, current: number | null): void {
    editingQtyReceivedId.value = itemId;
    if (qtyReceivedDrafts[itemId] === undefined) {
        qtyReceivedDrafts[itemId] = current === null ? '' : String(current);
    }
}

function updateQtyReceivedDraft(itemId: number, value: string): void {
    qtyReceivedDrafts[itemId] = value;
}

function commitQtyReceivedEdit(itemId: number): void {
    if (editingQtyReceivedId.value !== itemId) return;
    editingQtyReceivedId.value = null;
    const value = qtyReceivedDrafts[itemId] ?? '';
    delete qtyReceivedDrafts[itemId];
    void saveQtyReceived(itemId, value);
}

async function saveQtyReceived(itemId: number, value: string): Promise<void> {
    if (!po.value) return;
    itemQtyError.value = null;
    savingQtyReceived.value = itemId;

    const next = parseQtyOrNull(value);
    const row = po.value.items.find((it) => it.id === itemId);
    const previous = row?.qty_received ?? null;

    try {
        if (row) row.qty_received = next;

        const res = await api.patch(
            `/api/v1/purchase-order-items/${itemId}`,
            { qty_received: next },
            { validateStatus: () => true },
        );

        if (res.status < 200 || res.status >= 300) {
            if (row) row.qty_received = previous;
            itemQtyError.value = (res.data as any)?.message ?? 'Failed to save qty received.';
            return;
        }

        const saved = (res.data as any)?.data as PurchaseOrderItem | undefined;
        if (saved && row) {
            row.qty_received = saved.qty_received ?? null;
        }
    } catch {
        if (row) row.qty_received = previous;
        itemQtyError.value = 'Failed to save qty received.';
    } finally {
        savingQtyReceived.value = null;
    }
}

function startQtyDamagedEdit(itemId: number, current: number): void {
    editingQtyDamagedId.value = itemId;
    if (qtyDamagedDrafts[itemId] === undefined) {
        qtyDamagedDrafts[itemId] = String(current);
    }
}

function updateQtyDamagedDraft(itemId: number, value: string): void {
    qtyDamagedDrafts[itemId] = value;
}

function commitQtyDamagedEdit(itemId: number): void {
    if (editingQtyDamagedId.value !== itemId) return;
    editingQtyDamagedId.value = null;
    const value = qtyDamagedDrafts[itemId] ?? '0';
    delete qtyDamagedDrafts[itemId];
    void saveQtyDamaged(itemId, value);
}

async function saveQtyDamaged(itemId: number, value: string): Promise<void> {
    if (!po.value) return;
    itemQtyError.value = null;
    savingQtyDamaged.value = itemId;

    const next = parseQtyOrNull(value) ?? 0;
    const row = po.value.items.find((it) => it.id === itemId);
    const previous = row?.qty_damaged ?? 0;

    try {
        if (row) row.qty_damaged = next;

        const res = await api.patch(
            `/api/v1/purchase-order-items/${itemId}`,
            { qty_damaged: next },
            { validateStatus: () => true },
        );

        if (res.status < 200 || res.status >= 300) {
            if (row) row.qty_damaged = previous;
            itemQtyError.value =
                (res.data as { message?: string })?.message ?? 'Failed to save damaged quantity.';
            return;
        }

        const saved = (res.data as { data?: PurchaseOrderItem })?.data;
        if (saved && row) {
            const previousPreorderQty = row.store_preorder_unfulfilled_qty ?? 0;
            row.qty_damaged = saved.qty_damaged ?? 0;
            row.store_preorder_unfulfilled_qty =
                saved.store_preorder_unfulfilled_qty ?? previousPreorderQty;
        }
    } catch {
        if (row) row.qty_damaged = previous;
        itemQtyError.value = 'Failed to save damaged quantity.';
    } finally {
        savingQtyDamaged.value = null;
    }
}

function onReimportFileChange(e: Event): void {
    const input = e.target as HTMLInputElement;
    reimportFile.value = input.files?.[0] ?? null;
}

async function reimportCsvIntoPo(): Promise<void> {
    await startPoImport('replace');
}

async function importMoreCsvIntoPo(): Promise<void> {
    await startPoImport('append');
}

function buildPoImportFormData(mode: 'replace' | 'append'): FormData {
    if (!po.value || !reimportFile.value) {
        throw new Error('Missing PO or file');
    }

    const fd = new FormData();
    fd.append('file', reimportFile.value);
    fd.append('vendor', po.value.vendor);
    fd.append('purchase_order_uuid', po.value.id);
    fd.append('import_mode', mode);
    if (mode === 'replace' && reimportResetReceipt.value) {
        fd.append('reset_receipt_before_reimport', '1');
    }
    if (importProductTotal.value.trim() !== '') {
        fd.append('product_total', importProductTotal.value.trim());
    }
    if (importProductTotalIncludesFees.value) {
        fd.append('product_total_includes_fees', '1');
    }
    if (importShippingTotal.value.trim() !== '' && !importProductTotalIncludesFees.value) {
        fd.append('shipping_total', importShippingTotal.value.trim());
    }
    if (po.value.shipment_method) {
        fd.append('shipment_method', po.value.shipment_method);
    }

    return fd;
}

function closePoImportPreview(): void {
    importPreviewOpen.value = false;
    importPreviewLoading.value = false;
    importPreviewError.value = null;
    importPreview.value = null;
}

async function loadPoImportPreview(mode: 'replace' | 'append'): Promise<void> {
    importPreviewError.value = null;
    importPreview.value = null;
    importPreviewLoading.value = true;
    importPreviewOpen.value = true;
    pendingImportMode.value = mode;

    try {
        const fd = buildPoImportFormData(mode);
        const res = await api.post<PoImportPreview>('/api/v1/purchase-orders/import/preview', fd, {
            headers: { 'Content-Type': 'multipart/form-data' },
        });
        importPreview.value = res.data;
    } catch (e: unknown) {
        const anyErr = e as any;
        importPreviewError.value =
            anyErr?.response?.data?.message ??
            'Preview failed. Check the file format and try again.';
    } finally {
        importPreviewLoading.value = false;
    }
}

async function startPoImport(mode: 'replace' | 'append'): Promise<void> {
    if (!po.value) return;
    reimportError.value = null;

    if (!reimportFile.value) {
        reimportError.value = 'Please choose a CSV or XLSX file.';
        return;
    }

    if (isPmBrokerVendorPo.value) {
        await loadPoImportPreview(mode);
        return;
    }

    await executePoImport(mode);
}

async function confirmPoImportPreview(): Promise<void> {
    await executePoImport(pendingImportMode.value);
}

async function executePoImport(mode: 'replace' | 'append'): Promise<void> {
    if (!po.value) return;
    reimportError.value = null;

    const resetNote =
        mode === 'replace' && reimportResetReceipt.value
            ? '\n\nYou asked to clear PO receipt data first: PO-linked inventory lots and movement rows will be removed and qty received cleared on all lines before lines are replaced. Product available qty is not adjusted.'
            : '';

    const msg =
        mode === 'replace'
            ? po.value.counts.items > 0
                ? `Re-import this file into the current PO? This will REPLACE ${po.value.counts.items} existing line item(s) and update product barcodes/names.${resetNote}`
                : `Re-import this file into the current PO? This will update product barcodes/names.${resetNote}`
            : `Import additional products into this PO? This will ADD line items and keep the existing ${po.value.counts.items} line item(s). PO header totals from this import will be combined with the current PO totals.`;

    if (!window.confirm(msg)) return;

    if (mode === 'replace') reimporting.value = true;
    else importMoreing.value = true;

    try {
        const fd = buildPoImportFormData(mode);

        const res = await api.post('/api/v1/purchase-orders/import', fd, {
            headers: { 'Content-Type': 'multipart/form-data' },
            validateStatus: () => true,
        });

        if (res.status !== 200) {
            const message = (res.data as any)?.message as string | undefined;
            const issues = (res.data as any)?.issues as any;
            reimportError.value = formatPoImportError(message ?? 'Import failed.', issues);
            importPreviewError.value = reimportError.value;
            return;
        }

        reimportFile.value = null;
        reimportResetReceipt.value = false;
        importProductTotal.value = '';
        importShippingTotal.value = '';
        importProductTotalIncludesFees.value = false;
        closePoImportPreview();
        await load();
    } catch {
        reimportError.value = mode === 'replace' ? 'Re-import failed.' : 'Import more failed.';
        importPreviewError.value = reimportError.value;
    } finally {
        if (mode === 'replace') reimporting.value = false;
        else importMoreing.value = false;
    }
}

function formatPoImportError(message: string, issues: unknown): string {
    if (!Array.isArray(issues) || issues.length === 0) {
        return message;
    }
    const first = issues[0] as { kind?: string } | undefined;
    if (first?.kind === 'reimport_not_allowed') {
        return message;
    }
    return `${message} (${JSON.stringify(first)})`;
}

watch(id, () => {
    void load();
});

onMounted(() => {
    void load();
    void loadInventoryChecksForPicker();
    void loadProductVendorOptions();
});
</script>

<template>
    <div class="w-full">
        <div class="mb-4">
            <h1 class="text-xl font-semibold text-slate-900">Purchase Order Detail</h1>
            <p class="mt-1 text-sm text-slate-600">
                <a class="underline underline-offset-2" href="/purchase-orders">Back to history</a>
            </p>
        </div>

        <p v-if="error" class="text-sm text-red-700">{{ error }}</p>
        <p v-else-if="loading" class="text-sm text-slate-600">Loading…</p>

        <div v-else-if="po" class="space-y-6">
            <div
                v-if="unassignedProductVendorCount > 0"
                class="rounded-md border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-950"
                data-testid="po-unassigned-product-vendor-alert"
            >
                <span class="font-semibold">{{ unassignedProductVendorCount }}</span>
                line(s) on this PO have no product vendor assigned. Set
                <span class="font-semibold">Product vendor</span> on each row below (or bulk-update
                selected lines). Other/multi imports leave new catalog products unassigned on
                purpose.
            </div>

            <section class="rounded-lg border border-slate-200 bg-white p-4">
                <div class="flex items-start justify-between gap-3">
                    <div class="text-sm text-slate-800">
                        <div><span class="font-medium">ID:</span> {{ po.id }}</div>
                        <div>
                            <span class="font-medium">Supplier order ID:</span>
                            {{ po.supplier_order_id ?? '—' }}
                        </div>
                        <div>
                            <span class="font-medium">Created:</span>
                            {{ formatTorontoDateTime(po.created_at) }}
                        </div>
                        <div>
                            <span class="font-medium">Status:</span>
                            {{ draftStatusLabel(po.status) }}
                        </div>
                        <div>
                            <span class="font-medium">Shipment:</span>
                            {{ poShipmentMethodLabel(po.shipment_method) }}
                        </div>
                        <div>
                            <span class="font-medium">Tracking:</span>
                            <span
                                v-for="(trackingNumber, index) in po.shipment_tracking_numbers ??
                                []"
                                :key="trackingNumber"
                                class="ml-1 inline-flex max-w-full items-center gap-1 text-xs"
                                :data-testid="`po-tracking-link-${index}`"
                            >
                                <a
                                    v-if="
                                        resolutionFor(trackingNumber)?.status === 'resolved' &&
                                        resolutionFor(trackingNumber)?.tracking_url
                                    "
                                    :href="resolutionFor(trackingNumber)?.tracking_url ?? undefined"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="truncate text-indigo-700 underline underline-offset-2"
                                    :title="`Open in ${resolutionFor(trackingNumber)?.provider ?? 'tracking provider'}`"
                                >
                                    {{ trackingNumber }}
                                </a>
                                <span
                                    v-else
                                    class="truncate text-slate-600"
                                    :title="
                                        isTrackingPending(trackingNumber)
                                            ? 'Finding a tracking provider…'
                                            : 'No tracking provider found yet'
                                    "
                                >
                                    {{ trackingNumber }}
                                </span>
                                <svg
                                    v-if="isTrackingPending(trackingNumber)"
                                    data-testid="tracking-resolution-spinner"
                                    class="h-3 w-3 shrink-0 animate-spin text-slate-400"
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    aria-label="Finding tracking provider"
                                >
                                    <circle
                                        class="opacity-25"
                                        cx="12"
                                        cy="12"
                                        r="9"
                                        stroke="currentColor"
                                        stroke-width="3"
                                    />
                                    <path
                                        class="opacity-75"
                                        fill="currentColor"
                                        d="M12 3a9 9 0 0 1 9 9h-3a6 6 0 0 0-6-6V3Z"
                                    />
                                </svg>
                            </span>
                            <span v-if="(po.shipment_tracking_numbers ?? []).length === 0">—</span>
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center justify-end gap-2">
                        <router-link
                            :to="`/purchase-orders/${id}/beta`"
                            class="rounded-md border border-slate-200 bg-white px-3 py-1.5 text-sm text-slate-700 hover:bg-slate-50"
                            data-testid="po-try-beta-ui"
                        >
                            Try beta UI
                        </router-link>
                        <a
                            :href="productsGridHref"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="rounded-md border border-slate-200 bg-white px-3 py-1.5 text-sm text-slate-700 hover:bg-slate-50"
                        >
                            View products in grid
                        </a>
                        <a
                            v-if="totalStorePreorderUnfulfilledQty > 0"
                            :href="`/purchase-orders/${id}/preorder-pick-list`"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="rounded-md border border-amber-300 bg-amber-50 px-3 py-1.5 text-sm text-amber-900 hover:bg-amber-100"
                            data-testid="po-print-preorder-pick-list"
                            :title="`Print preorder pick list (${totalStorePreorderUnfulfilledQty} units)`"
                        >
                            Print preorder list ({{ totalStorePreorderUnfulfilledQty }})
                        </a>
                        <button
                            type="button"
                            class="rounded-md border border-slate-200 bg-white px-3 py-1.5 text-sm text-slate-700 hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-60"
                            :disabled="exportDraftLinesBusy"
                            @click="exportDraftLinesCsv"
                        >
                            {{ exportDraftLinesBusy ? 'Exporting…' : 'Export order CSV' }}
                        </button>
                        <button
                            type="button"
                            class="rounded-md border border-slate-200 bg-white px-3 py-1.5 text-sm text-slate-700 hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-60"
                            :disabled="saving || deleting"
                            @click="startEdit"
                        >
                            Edit
                        </button>
                        <button
                            type="button"
                            class="rounded-md border border-rose-200 bg-white px-3 py-1.5 text-sm text-rose-700 hover:bg-rose-50 disabled:cursor-not-allowed disabled:opacity-50"
                            :disabled="saving || deleting"
                            :title="
                                po.counts.items > 0
                                    ? 'Cannot delete a PO that has items.'
                                    : 'Delete purchase order'
                            "
                            @click="deletePo"
                        >
                            {{ deleting ? 'Deleting…' : 'Delete' }}
                        </button>
                    </div>
                </div>
                <p v-if="exportDraftLinesError" class="mt-2 text-sm text-rose-700">
                    {{ exportDraftLinesError }}
                </p>

                <div class="mt-4 rounded-md border border-slate-200 bg-slate-50 p-3">
                    <div class="text-xs font-semibold text-slate-800">
                        Re-import file into this PO
                    </div>
                    <div class="mt-2 grid grid-cols-1 gap-3 lg:grid-cols-6 lg:items-end">
                        <div class="lg:col-span-2">
                            <label class="text-xs font-medium text-slate-700">
                                {{
                                    importProductTotalIncludesFees
                                        ? 'Total paid (CAD)'
                                        : 'Product total (CAD)'
                                }}
                            </label>
                            <input
                                v-model="importProductTotal"
                                type="text"
                                inputmode="decimal"
                                class="mt-1 block w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm"
                                :placeholder="
                                    importProductTotalIncludesFees
                                        ? 'Product + shipping'
                                        : 'Optional'
                                "
                                :disabled="reimporting || importMoreing || importPreviewLoading"
                            />
                            <label
                                v-if="isPmBrokerVendorPo"
                                class="mt-2 flex items-start gap-2 text-[11px] text-slate-600"
                            >
                                <input
                                    v-model="importProductTotalIncludesFees"
                                    type="checkbox"
                                    class="mt-0.5 rounded border-slate-300"
                                    :disabled="reimporting || importMoreing || importPreviewLoading"
                                />
                                <span
                                    >Total includes product and shipping (split using invoice
                                    HKD)</span
                                >
                            </label>
                        </div>
                        <div class="lg:col-span-1">
                            <label class="text-xs font-medium text-slate-700">Shipping total</label>
                            <input
                                v-model="importShippingTotal"
                                type="text"
                                inputmode="decimal"
                                class="mt-1 block w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm disabled:bg-slate-50 disabled:text-slate-500"
                                placeholder="Optional"
                                :disabled="
                                    importProductTotalIncludesFees ||
                                    reimporting ||
                                    importMoreing ||
                                    importPreviewLoading
                                "
                            />
                        </div>
                        <div class="lg:col-span-3">
                            <label class="text-xs font-medium text-slate-700"
                                >CSV / XLSX file</label
                            >
                            <input
                                type="file"
                                accept=".csv,.xlsx,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                                class="mt-1 block w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm"
                                :disabled="reimporting || importMoreing || importPreviewLoading"
                                @change="onReimportFileChange"
                            />
                            <label
                                class="mt-2 flex cursor-pointer items-start gap-2 text-[11px] text-slate-700"
                            >
                                <input
                                    v-model="reimportResetReceipt"
                                    type="checkbox"
                                    class="mt-0.5 h-4 w-4 rounded border-slate-300 text-slate-900"
                                    :disabled="reimporting || importMoreing || importPreviewLoading"
                                />
                                <span>
                                    <span class="font-medium text-slate-800"
                                        >Clear PO receipt data first</span
                                    >
                                    (removes PO-linked inventory lots and movement rows, clears
                                    <span class="font-medium">Qty received</span> on all lines, then
                                    replaces lines). Use when re-import was blocked after receiving
                                    stock. Does not change product available qty.
                                </span>
                            </label>
                            <div class="mt-1 text-[11px] text-slate-500">
                                Re-import replaces existing lines unless you use the option above
                                when receipt data exists. Import more appends new lines and keeps
                                existing lines. For Dspiae, Stedi, or Other/multi PM invoices, use
                                Preview import first. Import more combines product, shipping, and
                                vendor totals from each import into the PO header.
                            </div>
                        </div>
                        <div class="lg:col-span-1 space-y-2">
                            <button
                                type="button"
                                class="inline-flex w-full items-center justify-center rounded-md bg-slate-900 px-4 py-2 text-sm font-medium text-white transition hover:bg-slate-800 disabled:cursor-not-allowed disabled:opacity-60"
                                :disabled="reimporting || importMoreing || importPreviewLoading"
                                @click="reimportCsvIntoPo"
                            >
                                {{
                                    reimporting
                                        ? 'Re-importing…'
                                        : isPmBrokerVendorPo
                                          ? 'Preview re-import'
                                          : 'Re-import'
                                }}
                            </button>
                            <button
                                type="button"
                                class="inline-flex w-full items-center justify-center rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-800 transition hover:bg-slate-100 disabled:cursor-not-allowed disabled:opacity-60"
                                :disabled="reimporting || importMoreing || importPreviewLoading"
                                @click="importMoreCsvIntoPo"
                            >
                                {{
                                    importMoreing
                                        ? 'Importing…'
                                        : importPreviewLoading
                                          ? 'Previewing…'
                                          : isPmBrokerVendorPo
                                            ? 'Preview import more'
                                            : 'Import more'
                                }}
                            </button>
                        </div>
                    </div>
                    <p v-if="reimportError" class="mt-2 text-sm text-red-700">
                        {{ reimportError }}
                    </p>
                </div>

                <div class="mt-4 rounded-md border border-slate-200 bg-slate-50 p-3">
                    <div class="flex flex-col gap-3 md:flex-row md:items-start md:justify-between">
                        <div>
                            <div class="text-xs font-semibold text-slate-800">
                                PO actions (products in this PO)
                            </div>
                            <div class="mt-1 text-xs text-slate-600">
                                Actions below apply to
                                <span class="font-semibold text-slate-900">{{
                                    poProductUuids.length
                                }}</span>
                                product(s) linked to items in this PO.
                            </div>
                            <div v-if="!poHasProducts" class="mt-2 text-xs text-rose-700">
                                No products are linked to this PO yet (product_id missing on PO
                                items), so these actions are disabled.
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <button
                                type="button"
                                class="rounded-md border border-slate-200 bg-white px-3 py-1.5 text-sm text-slate-700 hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-60"
                                :disabled="!poHasProducts || recrawlBusy"
                                @click="recrawlDialogOpen = true"
                            >
                                Recrawl
                            </button>
                            <button
                                type="button"
                                class="rounded-md border border-slate-200 bg-white px-3 py-1.5 text-sm text-slate-700 hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-60"
                                :disabled="!poHasProducts || exportBusy"
                                @click="exportDialogOpen = true"
                            >
                                Export products to Shopify (get handles)
                            </button>
                            <button
                                type="button"
                                class="rounded-md border border-slate-200 bg-white px-3 py-1.5 text-sm text-slate-700 hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-60"
                                :disabled="!poHasProducts"
                                @click="importHandlesOpen = !importHandlesOpen"
                            >
                                Import product handles
                            </button>
                            <button
                                type="button"
                                class="rounded-md border border-slate-200 bg-white px-3 py-1.5 text-sm text-slate-700 hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-60"
                                :disabled="!poHasProducts"
                                @click="importQtyOpen = !importQtyOpen"
                            >
                                Import product quantity
                            </button>
                        </div>
                    </div>

                    <p v-if="exportError" class="mt-3 text-sm text-rose-700">{{ exportError }}</p>
                    <p v-if="recrawlError" class="mt-3 text-sm text-rose-700">{{ recrawlError }}</p>
                    <p v-if="applyReceivedError" class="mt-3 text-sm text-rose-700">
                        {{ applyReceivedError }}
                    </p>
                    <p v-if="applyReceivedSummary" class="mt-3 text-sm text-emerald-800">
                        {{ applyReceivedSummary }}
                    </p>

                    <div v-if="importHandlesOpen" class="mt-4">
                        <ImportHandlesCard :embedded="true" :purchase-order-uuid="po.id" />
                    </div>
                    <div v-if="importQtyOpen" class="mt-4">
                        <ImportInventoryQuantityOverrideCard
                            :embedded="true"
                            :purchase-order-uuid="po.id"
                        />
                    </div>
                </div>

                <div
                    v-if="po.status === 'draft'"
                    class="mt-4 rounded-md border border-slate-200 bg-slate-50 p-3"
                >
                    <div class="text-xs font-semibold text-slate-800">
                        Draft PO: add products by SKU
                    </div>
                    <p class="mt-1 text-xs text-slate-600">
                        Paste SKUs separated by comma, space, or newline. Existing lines are
                        skipped.
                    </p>
                    <textarea
                        v-model="draftAddSkus"
                        rows="4"
                        class="mt-2 w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm"
                        placeholder="SKU-001&#10;SKU-002"
                    />
                    <div class="mt-2">
                        <button
                            type="button"
                            class="rounded-md bg-slate-900 px-3 py-1.5 text-sm font-medium text-white hover:bg-slate-800 disabled:cursor-not-allowed disabled:opacity-60"
                            :disabled="addingDraftProducts"
                            @click="addProductsToDraftBySku"
                        >
                            {{ addingDraftProducts ? 'Adding…' : 'Add products' }}
                        </button>
                    </div>
                    <p v-if="addDraftProductsError" class="mt-2 text-sm text-rose-700">
                        {{ addDraftProductsError }}
                    </p>
                    <p v-if="addDraftProductsSummary" class="mt-2 text-sm text-emerald-800">
                        {{ addDraftProductsSummary }}
                    </p>
                </div>

                <div class="mt-4 rounded-md border border-slate-200 bg-slate-50 p-3">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <div class="text-xs font-semibold text-slate-800">
                                Workflow checklist
                            </div>
                            <div class="mt-1 text-xs text-slate-600">
                                This checklist is saved on this PO. Checked steps stay checked; use
                                Re-verify to auto-check completed steps. Only
                                <span class="font-medium">Plamod</span> POs auto-complete crawl when
                                PDP data exists; use <span class="font-medium">Skip</span> or
                                <span class="font-medium">Crawl new</span> with confirmation when
                                needed. Check
                                <span class="font-medium">Set/review selling price</span> only after
                                you review and approve prices in the dialog.
                            </div>
                        </div>
                        <div class="flex shrink-0 items-center gap-2">
                            <button
                                type="button"
                                class="rounded-md border border-slate-200 bg-white px-2 py-1 text-xs font-medium text-slate-700 hover:bg-slate-100 disabled:opacity-60"
                                :disabled="checklistBusy || workflowVerifyBusy || !po"
                                @click="runWorkflowVerify"
                            >
                                {{ workflowVerifyBusy ? 'Verifying…' : 'Re-verify' }}
                            </button>
                            <div v-if="checklistBusy" class="text-xs text-slate-600">Saving…</div>
                        </div>
                    </div>

                    <div class="mt-3 space-y-2">
                        <div v-for="row in checklistLabels" :key="row.key" class="space-y-1">
                            <div class="flex items-center gap-2">
                                <label
                                    class="flex min-w-0 flex-1 items-center gap-2 text-sm text-slate-800"
                                >
                                    <input
                                        type="checkbox"
                                        class="h-4 w-4 shrink-0 rounded border-slate-300"
                                        :disabled="checklistBusy"
                                        :checked="checklist[row.key]"
                                        @change="
                                            toggleChecklist(
                                                row.key,
                                                ($event.target as HTMLInputElement).checked,
                                            )
                                        "
                                    />
                                    <span class="min-w-0">{{ row.label }}</span>
                                </label>
                                <button
                                    v-if="row.key === 'mark_latest_arrival'"
                                    type="button"
                                    class="shrink-0 rounded-md border border-amber-200 bg-white px-2 py-1 text-xs font-medium text-amber-900 hover:bg-amber-50 disabled:cursor-not-allowed disabled:opacity-60"
                                    :disabled="checklistBusy || clearingStaleLatestArrival"
                                    data-testid="workflow-clear-stale-latest-arrival"
                                    title="Remove latest arrival from products on POs older than 4 weeks"
                                    @click="clearStaleLatestArrivalFromWorkflow"
                                >
                                    {{
                                        clearingStaleLatestArrival
                                            ? 'Clearing…'
                                            : 'Clear old latest'
                                    }}
                                </button>
                                <button
                                    v-if="workflowRowButtonLabel(row.key)"
                                    type="button"
                                    class="shrink-0 rounded-md border border-slate-200 bg-white px-2 py-1 text-xs font-medium text-slate-700 hover:bg-slate-100 disabled:cursor-not-allowed disabled:opacity-60"
                                    :title="
                                        row.key === 'import_product_available_quantity' &&
                                        latestArrivalsPushBlockedReason
                                            ? latestArrivalsPushBlockedReason
                                            : row.key === 'mark_published_on_shopify'
                                              ? 'Sets published_on_shopify in the ERP only until push'
                                              : row.key === 'mark_latest_arrival'
                                                ? 'Sets latest_arrival in the ERP for non-tools; push adds the Shopify tag'
                                                : row.key ===
                                                    'update_product_available_with_shopify_current_inventory_quantity'
                                                  ? 'Apply received adds remaining sellable received units (increment only — no overwrite). Optional Shopify pull/push in the confirm dialog.'
                                                  : undefined
                                    "
                                    :disabled="
                                        checklistBusy ||
                                        Boolean(workflowActionBusy[row.key]) ||
                                        (row.key === 'export_to_shopify_get_handles' &&
                                            !poHasProducts) ||
                                        (row.key === 'mark_published_on_shopify' &&
                                            !poHasProducts) ||
                                        (row.key === 'crawl_desc_image_price' && !poHasProducts) ||
                                        (row.key === 'import_product_available_quantity' &&
                                            Boolean(latestArrivalsPushBlockedReason))
                                    "
                                    @click="onWorkflowRowAction(row.key)"
                                >
                                    {{
                                        workflowActionBusy[row.key]
                                            ? 'Working…'
                                            : workflowRowButtonLabel(row.key)
                                    }}
                                </button>
                                <button
                                    v-if="
                                        row.key ===
                                        'update_product_available_with_shopify_current_inventory_quantity'
                                    "
                                    type="button"
                                    class="shrink-0 rounded-md border border-emerald-200 bg-white px-2 py-1 text-xs font-medium text-emerald-800 hover:bg-emerald-50 disabled:cursor-not-allowed disabled:opacity-60"
                                    :disabled="applyingReceivedToAvailable || !poHasProducts"
                                    data-testid="po-apply-received-open"
                                    @click="openApplyReceivedDialog"
                                >
                                    {{
                                        applyingReceivedToAvailable ? 'Applying…' : 'Apply received'
                                    }}
                                </button>
                                <button
                                    v-if="
                                        row.key === 'crawl_desc_image_price' &&
                                        !checklist.crawl_desc_image_price
                                    "
                                    type="button"
                                    class="shrink-0 rounded-md border border-amber-200 bg-white px-2 py-1 text-xs font-medium text-amber-900 hover:bg-amber-50 disabled:cursor-not-allowed disabled:opacity-60"
                                    :disabled="checklistBusy"
                                    data-testid="workflow-skip-crawl"
                                    @click="skipCrawlStep"
                                >
                                    Skip
                                </button>
                                <button
                                    v-if="
                                        row.key === 'check_received_quantity' &&
                                        !checklist.check_received_quantity
                                    "
                                    type="button"
                                    class="shrink-0 rounded-md border border-amber-200 bg-white px-2 py-1 text-xs font-medium text-amber-900 hover:bg-amber-50 disabled:cursor-not-allowed disabled:opacity-60"
                                    :disabled="checklistBusy"
                                    data-testid="workflow-skip-check-received-quantity"
                                    @click="skipCheckReceivedQuantityStep"
                                >
                                    Skip
                                </button>
                                <button
                                    v-if="
                                        row.key === 'select_and_arrange_product_images' &&
                                        !checklist.select_and_arrange_product_images
                                    "
                                    type="button"
                                    class="shrink-0 rounded-md border border-amber-200 bg-white px-2 py-1 text-xs font-medium text-amber-900 hover:bg-amber-50 disabled:cursor-not-allowed disabled:opacity-60"
                                    :disabled="checklistBusy"
                                    data-testid="workflow-defer-image-curation"
                                    @click="deferImageCuration"
                                >
                                    Defer
                                </button>
                            </div>
                            <div
                                v-if="row.key === 'check_received_quantity'"
                                class="ml-6 space-y-3 rounded-md border border-slate-200 bg-white p-3"
                                data-testid="workflow-check-received-quantity-panel"
                            >
                                <div>
                                    <div class="text-xs font-semibold text-slate-800">
                                        Add package receipt from inventory check
                                    </div>
                                    <p class="mt-1 text-xs text-slate-600">
                                        Adds the check's
                                        <span class="font-medium">Qty in store</span> to the PO's
                                        existing <span class="font-medium">Qty received</span> by
                                        trimmed SKU. Lines absent from this package stay unchanged.
                                        Each inventory check can be added once; product available
                                        inventory is updated separately by
                                        <span class="font-medium">Apply received</span>.
                                    </p>
                                    <div
                                        class="mt-3 flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-end"
                                    >
                                        <div class="min-w-[min(100%,320px)] flex-1">
                                            <label class="text-xs font-medium text-slate-700"
                                                >Inventory check</label
                                            >
                                            <select
                                                v-model="selectedInventoryCheckId"
                                                class="mt-1 block w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm"
                                                :disabled="
                                                    inventoryChecksLoading || applyingInventoryCheck
                                                "
                                                data-testid="workflow-inventory-check-select"
                                            >
                                                <option value="">
                                                    {{
                                                        inventoryChecksLoading
                                                            ? 'Loading checks…'
                                                            : 'Choose inventory check…'
                                                    }}
                                                </option>
                                                <option
                                                    v-for="c in inventoryChecksList"
                                                    :key="c.id"
                                                    :value="c.id"
                                                >
                                                    {{ inventoryCheckLabel(c) }}
                                                </option>
                                            </select>
                                            <p
                                                v-if="inventoryChecksMetaLastPage > 1"
                                                class="mt-1 text-[11px] text-amber-800"
                                            >
                                                Showing the newest 200 sessions only. Use Inventory
                                                Check history for full list.
                                            </p>
                                        </div>
                                        <button
                                            type="button"
                                            class="inline-flex items-center justify-center rounded-md bg-slate-900 px-4 py-2 text-sm font-medium text-white transition hover:bg-slate-800 disabled:cursor-not-allowed disabled:opacity-60"
                                            :disabled="
                                                selectedInventoryCheckId.trim() === '' ||
                                                applyingInventoryCheck ||
                                                inventoryChecksLoading
                                            "
                                            data-testid="workflow-add-package-receipt"
                                            @click="applyInventoryCheckToQtyReceived"
                                        >
                                            {{
                                                applyingInventoryCheck
                                                    ? 'Adding…'
                                                    : 'Add package receipt'
                                            }}
                                        </button>
                                    </div>
                                    <p
                                        v-if="applyInventoryCheckError"
                                        class="mt-2 text-sm text-rose-700"
                                    >
                                        {{ applyInventoryCheckError }}
                                    </p>
                                    <p
                                        v-if="applyInventoryCheckSummary"
                                        class="mt-2 text-sm text-emerald-800"
                                    >
                                        {{ applyInventoryCheckSummary }}
                                    </p>
                                    <div
                                        v-if="applyInventoryCheckWarnings.length > 0"
                                        class="mt-2 rounded-md border border-amber-200 bg-amber-50 px-3 py-2"
                                    >
                                        <div class="text-xs font-semibold text-amber-900">
                                            Warnings ({{ applyInventoryCheckWarnings.length }})
                                        </div>
                                        <ul
                                            class="mt-1 list-inside list-disc text-xs text-amber-950"
                                        >
                                            <li
                                                v-for="(w, idx) in applyInventoryCheckWarnings"
                                                :key="idx"
                                            >
                                                {{ formatApplyInventoryCheckWarning(w) }}
                                            </li>
                                        </ul>
                                    </div>
                                </div>
                                <div
                                    class="rounded-md border border-amber-200 bg-amber-50 p-3"
                                    data-testid="workflow-skip-receiving-scan"
                                >
                                    <div class="text-xs font-semibold text-amber-950">
                                        Skip receiving-kit scanning
                                    </div>
                                    <p class="mt-1 text-xs text-amber-900">
                                        Exception only: copy each line's Qty shipped into Qty
                                        received. Review and enter any damaged quantities before
                                        applying inventory.
                                    </p>
                                    <button
                                        type="button"
                                        class="mt-3 inline-flex items-center justify-center rounded-md border border-amber-300 bg-white px-3 py-2 text-sm font-medium text-amber-950 transition hover:bg-amber-100 disabled:cursor-not-allowed disabled:opacity-60"
                                        :disabled="usingShippedAsReceived || po.items.length === 0"
                                        @click="useShippedQuantitiesAsReceived"
                                    >
                                        {{
                                            usingShippedAsReceived
                                                ? 'Copying…'
                                                : 'Use shipped quantities as received'
                                        }}
                                    </button>
                                    <p
                                        v-if="useShippedAsReceivedError"
                                        class="mt-2 text-sm text-rose-700"
                                    >
                                        {{ useShippedAsReceivedError }}
                                    </p>
                                    <p
                                        v-if="useShippedAsReceivedSummary"
                                        class="mt-2 text-sm text-emerald-800"
                                    >
                                        {{ useShippedAsReceivedSummary }}
                                    </p>
                                </div>
                            </div>
                            <p
                                v-if="
                                    row.key === 'import_product_available_quantity' &&
                                    latestArrivalsPushBlockedReason
                                "
                                class="ml-6 rounded-md border border-amber-200 bg-amber-50 px-2 py-1 text-xs text-amber-950"
                                data-testid="workflow-latest-arrivals-push-blocked"
                            >
                                {{ latestArrivalsPushBlockedReason }}
                            </p>
                        </div>
                    </div>

                    <div
                        v-if="applyReceivedProgressVisible && applyReceivedProgressMessage"
                        class="mt-2 rounded-md border border-amber-200 bg-amber-50/70 p-2 text-xs text-amber-900"
                        data-testid="po-apply-received-progress"
                    >
                        {{ applyReceivedProgressMessage }}
                    </div>
                    <p v-if="clearStaleLatestArrivalSummary" class="mt-2 text-xs text-amber-900">
                        {{ clearStaleLatestArrivalSummary }}
                    </p>
                    <p
                        v-if="setPricesApplySummary"
                        class="mt-2 text-sm text-emerald-800"
                        data-testid="po-set-prices-apply-summary"
                    >
                        {{ setPricesApplySummary }}
                    </p>
                    <p v-if="workflowActionError" class="mt-3 text-sm text-rose-700">
                        {{ workflowActionError }}
                    </p>
                    <p v-if="checklistError" class="mt-3 text-sm text-rose-700">
                        {{ checklistError }}
                    </p>
                </div>

                <PoSellingPriceHistoryPanel
                    :entries="sellingPriceHistory"
                    :loading="sellingPriceHistoryLoading"
                    :error="sellingPriceHistoryError"
                />

                <div
                    v-if="editOpen"
                    class="mt-4 rounded-md border border-slate-200 bg-slate-50 p-3"
                >
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-6">
                        <div class="lg:col-span-2">
                            <label class="text-xs font-medium text-slate-700">Vendor</label>
                            <input
                                v-model="draft.vendor"
                                type="text"
                                class="mt-1 block w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm"
                            />
                        </div>
                        <div class="lg:col-span-2">
                            <label class="text-xs font-medium text-slate-700"
                                >Supplier order ID</label
                            >
                            <input
                                v-model="draft.supplier_order_id"
                                type="text"
                                class="mt-1 block w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm"
                            />
                        </div>
                        <div class="lg:col-span-2">
                            <label class="text-xs font-medium text-slate-700"
                                >Shipment tracking numbers</label
                            >
                            <textarea
                                v-model="draft.shipment_tracking_numbers"
                                rows="3"
                                autocomplete="off"
                                class="mt-1 block w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm"
                                data-testid="po-tracking-input"
                            ></textarea>
                            <p class="mt-1 text-xs text-slate-500">
                                Enter one tracking number per line (maximum 40).
                            </p>
                        </div>
                        <div>
                            <label class="text-xs font-medium text-slate-700">Shipment</label>
                            <select
                                v-model="draft.shipment_method"
                                class="mt-1 block w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm"
                            >
                                <option value="">—</option>
                                <option value="air">Air</option>
                                <option value="sea">Sea</option>
                            </select>
                        </div>
                        <div>
                            <label class="text-xs font-medium text-slate-700">Ordered</label>
                            <input
                                v-model="draft.ordered_date"
                                type="date"
                                class="mt-1 block w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm"
                            />
                        </div>
                        <div>
                            <label class="text-xs font-medium text-slate-700">Shipped</label>
                            <input
                                v-model="draft.shipped_date"
                                type="date"
                                class="mt-1 block w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm"
                            />
                        </div>
                        <div>
                            <label class="text-xs font-medium text-slate-700">Received</label>
                            <input
                                v-model="draft.received_date"
                                type="date"
                                class="mt-1 block w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm"
                            />
                        </div>
                        <div>
                            <label class="text-xs font-medium text-slate-700"
                                >Estimated arrival</label
                            >
                            <input
                                v-model="draft.estimated_arrival_date"
                                type="date"
                                class="mt-1 block w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm"
                            />
                        </div>
                        <div>
                            <label class="text-xs font-medium text-slate-700">On shelves</label>
                            <input
                                v-model="draft.fully_on_shelves_date"
                                type="date"
                                class="mt-1 block w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm"
                            />
                        </div>
                    </div>

                    <div
                        class="mt-3 rounded-md border border-slate-200 bg-slate-50 px-3 py-3"
                        data-testid="po-exclude-latest-arrivals-ordering"
                    >
                        <label class="flex items-start gap-2 text-sm text-slate-800">
                            <input
                                v-model="draft.exclude_from_latest_arrivals_ordering"
                                type="checkbox"
                                class="mt-0.5 rounded border-slate-300"
                            />
                            <span>
                                <span class="font-medium"
                                    >Exclude from Latest Arrivals storefront ordering</span
                                >
                                <span class="mt-1 block text-xs text-slate-600">
                                    Keeps the received date for inventory. Products on this PO will
                                    not rank using this invoice in the homepage Latest Arrivals
                                    collection. Re-push a received PO to refresh collection order.
                                </span>
                            </span>
                        </label>
                    </div>

                    <div
                        class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-6 lg:items-end"
                    >
                        <div>
                            <label class="text-xs font-medium text-slate-700">Product total</label>
                            <input
                                v-model="draft.product_total"
                                type="text"
                                inputmode="decimal"
                                class="mt-1 block w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm"
                                placeholder="0.00"
                            />
                        </div>
                        <div>
                            <label class="text-xs font-medium text-slate-700">Shipping total</label>
                            <input
                                v-model="draft.shipping_total"
                                type="text"
                                inputmode="decimal"
                                class="mt-1 block w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm"
                                placeholder="0.00"
                            />
                        </div>
                        <div>
                            <label class="text-xs font-medium text-slate-700"
                                >Surcharge total</label
                            >
                            <input
                                v-model="draft.surcharge_total"
                                type="text"
                                inputmode="decimal"
                                class="mt-1 block w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm"
                                placeholder="0.00"
                            />
                        </div>
                        <div>
                            <label class="text-xs font-medium text-slate-700"
                                >Vendor currency</label
                            >
                            <input
                                v-model="draft.vendor_currency_code"
                                type="text"
                                class="mt-1 block w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm"
                                placeholder="CAD"
                            />
                        </div>
                        <div>
                            <label class="text-xs font-medium text-slate-700"
                                >Vendor product total</label
                            >
                            <input
                                v-model="draft.vendor_product_total"
                                type="text"
                                inputmode="decimal"
                                class="mt-1 block w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm"
                                placeholder="0.00"
                            />
                            <div class="mt-1 text-[11px] text-slate-500">
                                FX auto-calculates when currency ≠ CAD.
                            </div>
                        </div>
                        <div>
                            <label class="text-xs font-medium text-slate-700"
                                >Vendor shipping total</label
                            >
                            <input
                                v-model="draft.vendor_shipping_total"
                                type="text"
                                inputmode="decimal"
                                class="mt-1 block w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm"
                                placeholder="0.00"
                            />
                            <div class="mt-1 text-[11px] text-slate-500">
                                Original invoice currency; used by combined payments.
                            </div>
                        </div>
                        <div class="sm:col-span-2 lg:col-span-2">
                            <label class="text-xs font-medium text-slate-700">Notes</label>
                            <input
                                v-model="draft.notes"
                                type="text"
                                class="mt-1 block w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm"
                            />
                        </div>
                        <div class="flex items-center gap-2">
                            <button
                                type="button"
                                class="inline-flex items-center justify-center rounded-md bg-slate-900 px-4 py-2 text-sm font-medium text-white transition hover:bg-slate-800 disabled:cursor-not-allowed disabled:opacity-60"
                                :disabled="saving"
                                @click="save"
                            >
                                {{ saving ? 'Saving…' : 'Save' }}
                            </button>
                            <button
                                type="button"
                                class="rounded-md border border-slate-200 bg-white px-4 py-2 text-sm text-slate-700 hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-60"
                                :disabled="saving"
                                @click="cancelEdit"
                            >
                                Cancel
                            </button>
                        </div>
                    </div>
                </div>

                <div class="text-sm text-slate-800">
                    <div class="mt-2 grid grid-cols-2 gap-x-6 gap-y-1 sm:grid-cols-4">
                        <div><span class="font-medium">Vendor:</span> {{ po.vendor }}</div>
                        <div>
                            <span class="font-medium">Currency:</span> {{ po.vendor_currency_code }}
                        </div>
                        <div>
                            <span class="font-medium">Product total:</span>
                            {{ formatMoney2OrEmpty(po.product_total) }}
                        </div>
                        <div>
                            <span class="font-medium">Vendor product total:</span>
                            {{ formatMoney2OrEmpty(po.vendor_product_total) }}
                            <span v-if="po.vendor_product_total" class="text-slate-500">
                                {{ po.vendor_currency_code }}</span
                            >
                        </div>
                        <div>
                            <span class="font-medium">Shipping total:</span>
                            {{ formatMoney2(po.shipping_total) }}
                        </div>
                        <div>
                            <span class="font-medium">Vendor shipping total:</span>
                            {{ formatMoney2OrEmpty(po.vendor_shipping_total) }}
                            <span v-if="po.vendor_shipping_total" class="text-slate-500">
                                {{ po.vendor_currency_code }}</span
                            >
                        </div>
                        <div>
                            <span class="font-medium">Surcharge total:</span>
                            {{ formatMoney2OrEmpty(po.surcharge_total) }}
                        </div>
                        <div>
                            <span class="font-medium">FX CAD→{{ po.vendor_currency_code }}:</span>
                            {{ po.fx_rate_cad_to_vendor ?? '—' }}
                            <span
                                v-if="
                                    po.vendor_currency_code !== 'CAD' && !po.fx_rate_cad_to_vendor
                                "
                                class="font-medium text-rose-700"
                            >
                                (missing)</span
                            >
                        </div>
                        <div>
                            <span class="font-medium">Ship/unit:</span>
                            {{
                                shippingPerUnitCents === null
                                    ? '—'
                                    : centsToMoney(shippingPerUnitCents)
                            }}
                        </div>
                        <div><span class="font-medium">Items:</span> {{ po.counts.items }}</div>
                        <div data-testid="po-total-quantity">
                            <span class="font-medium">Total quantity:</span>
                            {{ totalQtyOrdered }}
                        </div>
                    </div>

                    <div class="mt-3 flex flex-wrap items-center gap-2 text-xs">
                        <span
                            class="inline-flex items-center rounded-full px-2 py-1 font-semibold"
                            :class="
                                totalsCheck.ok
                                    ? 'bg-emerald-50 text-emerald-800'
                                    : 'bg-rose-50 text-rose-800'
                            "
                        >
                            Totals check: {{ totalsCheck.ok ? 'OK' : 'NOT OK' }}
                        </span>
                        <span class="text-slate-600">
                            Product Δ {{ formatCentsDelta(totalsCheck.deltas.product) }} · Shipping
                            Δ {{ formatCentsDelta(totalsCheck.deltas.shipping) }} · Surcharge Δ
                            {{ formatCentsDelta(totalsCheck.deltas.surcharge) }} · Landed Σ Δ
                            {{ formatCentsDelta(totalsCheck.deltas.landed_total) }}
                        </span>
                        <span class="text-slate-500">(±$0.05 allowed)</span>
                    </div>
                    <div
                        v-if="totalsCheck.missing_unit_cost_lines > 0"
                        class="mt-1 text-xs text-rose-700"
                    >
                        {{ totalsCheck.missing_unit_cost_lines }} line(s) are missing unit cost, so
                        landed total cannot fully reconcile.
                    </div>
                    <div v-if="allocationQtyNote" class="mt-2 text-xs text-amber-800">
                        {{ allocationQtyNote }}
                    </div>
                    <div class="mt-2 grid grid-cols-2 gap-x-6 gap-y-1 sm:grid-cols-4">
                        <div>
                            <span class="font-medium">Ordered:</span> {{ po.ordered_date ?? '—' }}
                        </div>
                        <div>
                            <span class="font-medium">Shipped:</span> {{ po.shipped_date ?? '—' }}
                        </div>
                        <div>
                            <span class="font-medium">Estimated arrival:</span>
                            {{ po.estimated_arrival_date ?? '—' }}
                        </div>
                        <div>
                            <span class="font-medium">Received:</span> {{ po.received_date ?? '—' }}
                        </div>
                        <div>
                            <span class="font-medium">On shelves:</span>
                            {{ po.fully_on_shelves_date ?? '—' }}
                        </div>
                    </div>
                    <div
                        v-if="po.received_date && !po.fully_on_shelves_date"
                        class="mt-2 rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-900"
                        data-testid="po-missing-on-shelves-date-badge"
                    >
                        No On shelves date. Set it on Edit before
                        <span class="font-semibold">Push to Shopify — Latest Arrivals order</span>
                        so you only push once.
                    </div>
                    <div
                        v-if="po.exclude_from_latest_arrivals_ordering"
                        class="mt-2 rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-900"
                        data-testid="po-exclude-latest-arrivals-ordering-badge"
                    >
                        Excluded from Latest Arrivals storefront ordering. Received date is kept for
                        inventory; re-push another PO to refresh homepage collection order.
                    </div>
                    <div v-if="po.notes" class="mt-2">
                        <span class="font-medium">Notes:</span> {{ po.notes }}
                    </div>
                </div>
            </section>

            <section class="rounded-lg border border-slate-200 bg-white p-4">
                <div class="flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-end">
                    <h2 class="text-sm font-semibold text-slate-900">Items</h2>
                    <div class="w-full sm:max-w-md">
                        <label for="po-items-search" class="text-xs font-medium text-slate-600"
                            >Search</label
                        >
                        <input
                            id="po-items-search"
                            v-model="itemsSearch"
                            type="search"
                            placeholder="SKU, barcode, name, handle…"
                            class="mt-1 h-9 w-full rounded-md border border-slate-200 bg-white px-2 text-sm text-slate-900"
                            data-testid="po-items-search"
                        />
                    </div>
                </div>
                <p
                    v-if="itemsSearch.trim() !== '' && po.items.length > 0"
                    class="mt-2 text-xs text-slate-600"
                    data-testid="po-items-search-summary"
                >
                    Showing {{ filteredPoItems.length }} of {{ po.items.length }} items
                </p>

                <div
                    v-if="selectedItemIds.size > 0"
                    class="mt-3 flex items-center justify-between gap-3 rounded-md border border-slate-200 bg-slate-50 px-3 py-2 text-sm"
                >
                    <div class="text-slate-700">
                        <span class="font-semibold">{{ selectedItemIds.size }}</span> selected
                    </div>
                    <div class="flex items-center gap-2">
                        <button
                            class="rounded-md border border-slate-200 bg-white px-3 py-1.5 text-sm font-medium text-slate-900 transition hover:bg-slate-50 disabled:opacity-50"
                            type="button"
                            :disabled="bulkUpdating"
                            @click="selectedItemIds = new Set()"
                        >
                            Clear
                        </button>
                        <button
                            class="rounded-md border border-slate-200 bg-white px-3 py-1.5 text-sm font-medium text-slate-900 transition hover:bg-slate-50 disabled:opacity-50"
                            type="button"
                            :disabled="bulkUpdating || waterDecalPromoteBusy"
                            data-testid="po-turn-into-water-decals"
                            @click="openWaterDecalPromote"
                        >
                            Turn into water decals
                        </button>
                        <button
                            class="rounded-md bg-slate-900 px-3 py-1.5 text-sm font-medium text-white transition hover:bg-slate-800 disabled:opacity-50"
                            type="button"
                            :disabled="bulkUpdating"
                            @click="bulkUpdateOpen = true"
                        >
                            {{ bulkUpdating ? 'Updating…' : 'Update selected' }}
                        </button>
                    </div>
                </div>

                <div
                    v-if="bulkError"
                    class="mt-3 rounded-md border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-800"
                >
                    {{ bulkError }}
                </div>

                <p v-if="itemQtyError" class="mt-3 text-sm text-red-700">{{ itemQtyError }}</p>

                <div
                    class="mt-3 max-h-[calc(100dvh-var(--app-nav-height,4.5rem)-10rem)] overflow-auto rounded-md border border-slate-200"
                    data-testid="po-items-table-scroll"
                >
                    <table class="min-w-full text-left text-xs" data-testid="po-items-table">
                        <thead
                            class="sticky top-0 z-20 bg-white text-slate-600 shadow-sm [&_th]:bg-white"
                            data-testid="po-items-table-header"
                        >
                            <tr>
                                <th class="px-2 py-1">
                                    <input
                                        class="h-4 w-4 rounded border-slate-300"
                                        type="checkbox"
                                        :checked="allItemsSelected"
                                        :disabled="filteredPoItems.length === 0"
                                        @change="
                                            toggleAllItems(
                                                ($event.target as HTMLInputElement).checked,
                                            )
                                        "
                                    />
                                </th>
                                <th class="px-2 py-1">
                                    <button
                                        type="button"
                                        class="hover:underline"
                                        :class="poItemSortHeaderClass(itemsSortBy, 'sku')"
                                        data-testid="po-items-sort-sku"
                                        @click="toggleItemsSort('sku')"
                                    >
                                        SKU{{
                                            poItemSortIndicator(itemsSortBy, itemsSortDir, 'sku')
                                        }}
                                    </button>
                                </th>
                                <th class="px-2 py-1">
                                    <button
                                        type="button"
                                        class="hover:underline"
                                        :class="poItemSortHeaderClass(itemsSortBy, 'product_name')"
                                        data-testid="po-items-sort-product"
                                        @click="toggleItemsSort('product_name')"
                                    >
                                        Product{{
                                            poItemSortIndicator(
                                                itemsSortBy,
                                                itemsSortDir,
                                                'product_name',
                                            )
                                        }}
                                    </button>
                                </th>
                                <th class="px-2 py-1">
                                    <button
                                        type="button"
                                        class="hover:underline"
                                        :class="poItemSortHeaderClass(itemsSortBy, 'vendor')"
                                        data-testid="po-items-sort-vendor"
                                        @click="toggleItemsSort('vendor')"
                                    >
                                        Product vendor{{
                                            poItemSortIndicator(itemsSortBy, itemsSortDir, 'vendor')
                                        }}
                                    </button>
                                </th>
                                <th class="px-2 py-1">Shipment</th>
                                <th class="px-2 py-1 text-right">
                                    <button
                                        type="button"
                                        class="w-full text-right hover:underline"
                                        :class="poItemSortHeaderClass(itemsSortBy, 'unit_cost')"
                                        data-testid="po-items-sort-unit-cost"
                                        @click="toggleItemsSort('unit_cost')"
                                    >
                                        Unit cost{{
                                            poItemSortIndicator(
                                                itemsSortBy,
                                                itemsSortDir,
                                                'unit_cost',
                                            )
                                        }}
                                    </button>
                                </th>
                                <th class="px-2 py-1 text-right">
                                    <button
                                        type="button"
                                        class="w-full text-right hover:underline"
                                        :class="poItemSortHeaderClass(itemsSortBy, 'ship_per_unit')"
                                        data-testid="po-items-sort-ship-unit"
                                        @click="toggleItemsSort('ship_per_unit')"
                                    >
                                        Ship/unit{{
                                            poItemSortIndicator(
                                                itemsSortBy,
                                                itemsSortDir,
                                                'ship_per_unit',
                                            )
                                        }}
                                    </button>
                                </th>
                                <th class="px-2 py-1 text-right">
                                    <button
                                        type="button"
                                        class="w-full text-right hover:underline"
                                        :class="
                                            poItemSortHeaderClass(itemsSortBy, 'surcharge_per_unit')
                                        "
                                        data-testid="po-items-sort-surcharge-unit"
                                        @click="toggleItemsSort('surcharge_per_unit')"
                                    >
                                        Surcharge/unit{{
                                            poItemSortIndicator(
                                                itemsSortBy,
                                                itemsSortDir,
                                                'surcharge_per_unit',
                                            )
                                        }}
                                    </button>
                                </th>
                                <th class="px-2 py-1 text-right">
                                    <button
                                        type="button"
                                        class="w-full text-right hover:underline"
                                        :class="poItemSortHeaderClass(itemsSortBy, 'landed')"
                                        data-testid="po-items-sort-landed"
                                        @click="toggleItemsSort('landed')"
                                    >
                                        Landed{{
                                            poItemSortIndicator(itemsSortBy, itemsSortDir, 'landed')
                                        }}
                                    </button>
                                </th>
                                <th class="px-2 py-1 text-right">
                                    <button
                                        type="button"
                                        class="w-full text-right hover:underline"
                                        :class="poItemSortHeaderClass(itemsSortBy, 'available')"
                                        data-testid="po-items-sort-available"
                                        @click="toggleItemsSort('available')"
                                    >
                                        Available{{
                                            poItemSortIndicator(
                                                itemsSortBy,
                                                itemsSortDir,
                                                'available',
                                            )
                                        }}
                                    </button>
                                </th>
                                <th class="px-2 py-1 text-right">
                                    <button
                                        type="button"
                                        class="w-full text-right hover:underline"
                                        :class="poItemSortHeaderClass(itemsSortBy, 'maintain')"
                                        data-testid="po-items-sort-maintain"
                                        @click="toggleItemsSort('maintain')"
                                    >
                                        Maintain{{
                                            poItemSortIndicator(
                                                itemsSortBy,
                                                itemsSortDir,
                                                'maintain',
                                            )
                                        }}
                                    </button>
                                </th>
                                <th class="px-2 py-1 text-right">
                                    <button
                                        type="button"
                                        class="w-full text-right hover:underline"
                                        :class="poItemSortHeaderClass(itemsSortBy, 'not_arrived')"
                                        data-testid="po-items-sort-not-arrived"
                                        @click="toggleItemsSort('not_arrived')"
                                    >
                                        Not arrived{{
                                            poItemSortIndicator(
                                                itemsSortBy,
                                                itemsSortDir,
                                                'not_arrived',
                                            )
                                        }}
                                    </button>
                                </th>
                                <th class="px-2 py-1 text-right">
                                    <button
                                        type="button"
                                        class="w-full text-right hover:underline"
                                        :class="poItemSortHeaderClass(itemsSortBy, 'reorder')"
                                        data-testid="po-items-sort-reorder"
                                        @click="toggleItemsSort('reorder')"
                                    >
                                        Reorder{{
                                            poItemSortIndicator(
                                                itemsSortBy,
                                                itemsSortDir,
                                                'reorder',
                                            )
                                        }}
                                    </button>
                                </th>
                                <th class="px-2 py-1 text-right">
                                    <button
                                        type="button"
                                        class="w-full text-right hover:underline"
                                        :class="poItemSortHeaderClass(itemsSortBy, 'total_ordered')"
                                        data-testid="po-items-sort-total-ordered"
                                        @click="toggleItemsSort('total_ordered')"
                                    >
                                        Total ordered{{
                                            poItemSortIndicator(
                                                itemsSortBy,
                                                itemsSortDir,
                                                'total_ordered',
                                            )
                                        }}
                                    </button>
                                </th>
                                <th class="px-2 py-1 text-right">
                                    <button
                                        type="button"
                                        class="w-full text-right hover:underline"
                                        :class="poItemSortHeaderClass(itemsSortBy, 'total_sold')"
                                        data-testid="po-items-sort-total-sold"
                                        @click="toggleItemsSort('total_sold')"
                                    >
                                        Total sold{{
                                            poItemSortIndicator(
                                                itemsSortBy,
                                                itemsSortDir,
                                                'total_sold',
                                            )
                                        }}
                                    </button>
                                </th>
                                <th class="px-2 py-1 text-right">
                                    <button
                                        type="button"
                                        class="w-full text-right hover:underline"
                                        :class="poItemSortHeaderClass(itemsSortBy, 'selling_price')"
                                        data-testid="po-items-sort-selling"
                                        @click="toggleItemsSort('selling_price')"
                                    >
                                        Selling{{
                                            poItemSortIndicator(
                                                itemsSortBy,
                                                itemsSortDir,
                                                'selling_price',
                                            )
                                        }}
                                    </button>
                                </th>
                                <th class="px-2 py-1 text-right">
                                    <button
                                        type="button"
                                        class="w-full text-right hover:underline"
                                        :class="
                                            poItemSortHeaderClass(
                                                itemsSortBy,
                                                'latest_landed_unit_cost',
                                            )
                                        "
                                        data-testid="po-items-sort-latest-landed"
                                        @click="toggleItemsSort('latest_landed_unit_cost')"
                                    >
                                        Latest landed{{
                                            poItemSortIndicator(
                                                itemsSortBy,
                                                itemsSortDir,
                                                'latest_landed_unit_cost',
                                            )
                                        }}
                                    </button>
                                </th>
                                <th class="px-2 py-1 text-right">
                                    <button
                                        type="button"
                                        class="w-full text-right hover:underline"
                                        :class="poItemSortHeaderClass(itemsSortBy, 'multiplier')"
                                        data-testid="po-items-sort-multiplier"
                                        @click="toggleItemsSort('multiplier')"
                                    >
                                        Multiplier{{
                                            poItemSortIndicator(
                                                itemsSortBy,
                                                itemsSortDir,
                                                'multiplier',
                                            )
                                        }}
                                    </button>
                                </th>
                                <th class="px-2 py-1 text-right">PO Lines</th>
                                <th class="px-2 py-1 text-right">
                                    <button
                                        type="button"
                                        class="w-full text-right hover:underline"
                                        :class="poItemSortHeaderClass(itemsSortBy, 'qty_ordered')"
                                        data-testid="po-items-sort-qty-ordered"
                                        @click="toggleItemsSort('qty_ordered')"
                                    >
                                        Qty ordered{{
                                            poItemSortIndicator(
                                                itemsSortBy,
                                                itemsSortDir,
                                                'qty_ordered',
                                            )
                                        }}
                                    </button>
                                </th>
                                <th class="px-2 py-1 text-right">
                                    <button
                                        type="button"
                                        class="w-full text-right hover:underline"
                                        :class="poItemSortHeaderClass(itemsSortBy, 'qty_shipped')"
                                        data-testid="po-items-sort-qty-shipped"
                                        @click="toggleItemsSort('qty_shipped')"
                                    >
                                        Qty shipped{{
                                            poItemSortIndicator(
                                                itemsSortBy,
                                                itemsSortDir,
                                                'qty_shipped',
                                            )
                                        }}
                                    </button>
                                </th>
                                <th class="px-2 py-1 text-right">
                                    <button
                                        type="button"
                                        class="w-full text-right hover:underline"
                                        :class="poItemSortHeaderClass(itemsSortBy, 'qty_received')"
                                        data-testid="po-items-sort-qty-received"
                                        @click="toggleItemsSort('qty_received')"
                                    >
                                        Qty received{{
                                            poItemSortIndicator(
                                                itemsSortBy,
                                                itemsSortDir,
                                                'qty_received',
                                            )
                                        }}
                                    </button>
                                </th>
                                <th class="px-2 py-1 text-right">
                                    <button
                                        type="button"
                                        class="w-full text-right hover:underline"
                                        :class="
                                            poItemSortHeaderClass(
                                                itemsSortBy,
                                                'qty_applied_to_inventory',
                                            )
                                        "
                                        data-testid="po-items-sort-qty-applied"
                                        @click="toggleItemsSort('qty_applied_to_inventory')"
                                    >
                                        Applied to inventory{{
                                            poItemSortIndicator(
                                                itemsSortBy,
                                                itemsSortDir,
                                                'qty_applied_to_inventory',
                                            )
                                        }}
                                    </button>
                                </th>
                                <th class="px-2 py-1 text-right">
                                    <button
                                        type="button"
                                        class="w-full text-right hover:underline"
                                        :class="poItemSortHeaderClass(itemsSortBy, 'qty_damaged')"
                                        data-testid="po-items-sort-qty-damaged"
                                        @click="toggleItemsSort('qty_damaged')"
                                    >
                                        Damaged{{
                                            poItemSortIndicator(
                                                itemsSortBy,
                                                itemsSortDir,
                                                'qty_damaged',
                                            )
                                        }}
                                    </button>
                                </th>
                                <th class="px-2 py-1 text-right">
                                    <button
                                        type="button"
                                        class="w-full text-right hover:underline"
                                        :class="
                                            poItemSortHeaderClass(
                                                itemsSortBy,
                                                'store_preorder_unfulfilled_qty',
                                            )
                                        "
                                        data-testid="po-items-sort-preorder"
                                        @click="toggleItemsSort('store_preorder_unfulfilled_qty')"
                                    >
                                        Preorder{{
                                            poItemSortIndicator(
                                                itemsSortBy,
                                                itemsSortDir,
                                                'store_preorder_unfulfilled_qty',
                                            )
                                        }}
                                    </button>
                                </th>
                                <th class="px-2 py-1 w-16"></th>
                            </tr>
                        </thead>
                        <tbody class="text-slate-800">
                            <tr v-if="filteredPoItems.length === 0">
                                <td
                                    colspan="26"
                                    class="px-2 py-4 text-center text-sm text-slate-500"
                                    data-testid="po-items-search-empty"
                                >
                                    No items match your search.
                                </td>
                            </tr>
                            <tr
                                v-for="it in sortedFilteredPoItems"
                                :key="it.id"
                                class="border-t border-slate-200"
                            >
                                <td class="px-2 py-1">
                                    <input
                                        class="h-4 w-4 rounded border-slate-300"
                                        type="checkbox"
                                        :checked="selectedItemIds.has(it.id)"
                                        @change="
                                            toggleItemSelection(
                                                it.id,
                                                ($event.target as HTMLInputElement).checked,
                                            )
                                        "
                                    />
                                </td>
                                <td class="px-2 py-1">{{ it.sku }}</td>
                                <td class="max-w-[28rem] px-2 py-1 text-slate-700">
                                    <div class="min-w-0">
                                        <div class="truncate" :title="it.product_name ?? ''">
                                            {{ it.product_name ?? '' }}
                                        </div>
                                        <div class="mt-0.5 space-y-0.5 text-[11px] text-slate-500">
                                            <div class="truncate">
                                                <span class="font-semibold text-slate-600"
                                                    >Barcode:</span
                                                >
                                                <input
                                                    :data-testid="`barcode-input-${it.id}`"
                                                    class="w-56 rounded border border-slate-200 bg-white px-1.5 py-0.5 font-mono text-[11px] text-slate-700 disabled:bg-slate-50 disabled:text-slate-400"
                                                    type="text"
                                                    :value="
                                                        barcodeDrafts[it.id] ??
                                                        it.product_barcode ??
                                                        ''
                                                    "
                                                    :disabled="
                                                        !it.product_id ||
                                                        savingBarcodeProductId === it.product_id
                                                    "
                                                    placeholder="—"
                                                    @focus="
                                                        startBarcodeEdit(it.id, it.product_barcode)
                                                    "
                                                    @input="
                                                        updateBarcodeDraft(
                                                            it.id,
                                                            ($event.target as HTMLInputElement)
                                                                .value,
                                                        )
                                                    "
                                                    @keydown.enter.prevent="
                                                        commitBarcodeEdit(it.id)
                                                    "
                                                    @blur="commitBarcodeEdit(it.id)"
                                                />
                                            </div>
                                            <div class="truncate">
                                                <span class="font-semibold text-slate-600"
                                                    >Handle:</span
                                                >
                                                <span class="font-mono">{{
                                                    it.product_handle ?? '—'
                                                }}</span>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-2 py-1">
                                    <input
                                        :data-testid="`product-vendor-input-${it.id}`"
                                        class="w-36 rounded border px-1.5 py-0.5 text-xs disabled:bg-slate-50 disabled:text-slate-400"
                                        :class="
                                            it.product_vendor_missing
                                                ? 'border-amber-400 bg-amber-50 text-amber-950'
                                                : 'border-slate-200 bg-white text-slate-700'
                                        "
                                        type="text"
                                        list="po-item-vendor-options"
                                        :value="
                                            productVendorDrafts[it.id] ?? it.product_vendor ?? ''
                                        "
                                        :disabled="
                                            !it.product_id ||
                                            savingProductVendorProductId === it.product_id
                                        "
                                        placeholder="Assign vendor"
                                        @focus="startProductVendorEdit(it.id, it.product_vendor)"
                                        @input="
                                            updateProductVendorDraft(
                                                it.id,
                                                ($event.target as HTMLInputElement).value,
                                            )
                                        "
                                        @keydown.enter.prevent="commitProductVendorEdit(it.id)"
                                        @blur="commitProductVendorEdit(it.id)"
                                    />
                                </td>
                                <td class="px-2 py-1">
                                    <select
                                        class="max-w-[9rem] rounded-md border border-slate-200 bg-white px-1.5 py-1 text-xs text-slate-900 disabled:bg-slate-50 disabled:text-slate-400"
                                        :data-testid="`line-shipment-select-${it.id}`"
                                        :value="lineShipmentSelectValue(it)"
                                        :disabled="savingLineShipment === it.id"
                                        @change="
                                            saveLineShipment(
                                                it.id,
                                                ($event.target as HTMLSelectElement).value,
                                            )
                                        "
                                    >
                                        <option value="">
                                            {{ poDefaultLineShipmentOptionLabel() }}
                                        </option>
                                        <option value="air">Air</option>
                                        <option value="sea">Sea</option>
                                    </select>
                                </td>
                                <td class="px-2 py-1 text-right">
                                    <input
                                        class="w-20 rounded-md border border-slate-200 bg-white px-2 py-1 text-right text-xs tabular-nums text-slate-900 disabled:bg-slate-50 disabled:text-slate-400"
                                        type="text"
                                        inputmode="decimal"
                                        :value="
                                            unitCostDrafts[it.id] ??
                                            formatMoney2OrEmpty(it.unit_cost)
                                        "
                                        :disabled="savingUnitCost === it.id"
                                        :data-testid="`unit-cost-input-${it.id}`"
                                        @focus="startUnitCostEdit(it.id, it.unit_cost)"
                                        @input="
                                            updateUnitCostDraft(
                                                it.id,
                                                ($event.target as HTMLInputElement).value,
                                            )
                                        "
                                        @keydown.enter.prevent="commitUnitCostEdit(it.id)"
                                        @blur="commitUnitCostEdit(it.id)"
                                    />
                                </td>
                                <td class="px-2 py-1 text-right">
                                    {{
                                        shipCentsForItem(it) === null
                                            ? ''
                                            : centsToMoney(shipCentsForItem(it))
                                    }}
                                </td>
                                <td class="px-2 py-1 text-right">
                                    {{
                                        surchargePerUnitCents === null
                                            ? ''
                                            : centsToMoney(surchargePerUnitCents)
                                    }}
                                </td>
                                <td class="px-2 py-1 text-right">
                                    {{
                                        landedFor(
                                            it.unit_cost,
                                            shipCentsForItem(it),
                                            surchargePerUnitCents,
                                        )
                                    }}
                                </td>
                                <td class="px-2 py-1 text-right tabular-nums">
                                    {{ it.available ?? '—' }}
                                </td>
                                <td class="px-2 py-1 text-right tabular-nums">
                                    {{ it.maintain ?? '—' }}
                                </td>
                                <td class="px-2 py-1 text-right tabular-nums">
                                    {{ it.not_arrived ?? 0 }}
                                </td>
                                <td class="px-2 py-1 text-right tabular-nums">
                                    {{ it.reorder ?? 0 }}
                                </td>
                                <td class="px-2 py-1 text-right tabular-nums">
                                    {{ it.total_ordered ?? 0 }}
                                </td>
                                <td class="px-2 py-1 text-right tabular-nums">
                                    {{ it.total_sold ?? 0 }}
                                </td>
                                <td class="px-2 py-1 text-right tabular-nums">
                                    {{ it.selling_price ? formatMoney2(it.selling_price) : '—' }}
                                </td>
                                <td class="px-2 py-1 text-right tabular-nums">
                                    {{
                                        it.latest_landed_unit_cost
                                            ? formatMoney2(it.latest_landed_unit_cost)
                                            : '—'
                                    }}
                                </td>
                                <td class="px-2 py-1 text-right tabular-nums">
                                    {{ it.multiplier ? `${it.multiplier}x` : '—' }}
                                </td>
                                <td class="px-2 py-1 text-right">
                                    <button
                                        v-if="it.product_id"
                                        type="button"
                                        class="rounded border border-slate-200 px-2 py-1 text-xs text-slate-700 hover:bg-slate-50"
                                        @click="openPoLines(it)"
                                    >
                                        PO Lines
                                    </button>
                                    <span v-else>—</span>
                                </td>
                                <td class="px-2 py-1 text-right">
                                    <input
                                        class="w-20 rounded-md border border-slate-200 bg-white px-2 py-1 text-right text-xs tabular-nums text-slate-900 disabled:bg-slate-50 disabled:text-slate-400"
                                        type="text"
                                        inputmode="numeric"
                                        :value="
                                            qtyOrderedDrafts[it.id] ??
                                            (it.qty_ordered === null ? '' : String(it.qty_ordered))
                                        "
                                        :disabled="savingQtyOrdered === it.id"
                                        placeholder=""
                                        @focus="startQtyOrderedEdit(it.id, it.qty_ordered)"
                                        @input="
                                            updateQtyOrderedDraft(
                                                it.id,
                                                ($event.target as HTMLInputElement).value,
                                            )
                                        "
                                        @keydown.enter.prevent="commitQtyOrderedEdit(it.id)"
                                        @blur="commitQtyOrderedEdit(it.id)"
                                    />
                                </td>
                                <td class="px-2 py-1 text-right">
                                    <input
                                        class="w-20 rounded-md border border-slate-200 bg-white px-2 py-1 text-right text-xs tabular-nums text-slate-900 disabled:bg-slate-50 disabled:text-slate-400"
                                        type="text"
                                        inputmode="numeric"
                                        :value="
                                            qtyShippedDrafts[it.id] ??
                                            (it.qty_shipped === null ? '' : String(it.qty_shipped))
                                        "
                                        :disabled="savingQtyShipped === it.id"
                                        placeholder=""
                                        @focus="startQtyShippedEdit(it.id, it.qty_shipped)"
                                        @input="
                                            updateQtyShippedDraft(
                                                it.id,
                                                ($event.target as HTMLInputElement).value,
                                            )
                                        "
                                        @keydown.enter.prevent="commitQtyShippedEdit(it.id)"
                                        @blur="commitQtyShippedEdit(it.id)"
                                    />
                                </td>
                                <td class="px-2 py-1 text-right">
                                    <input
                                        :class="[
                                            'w-20 rounded-md border px-2 py-1 text-right text-xs tabular-nums text-slate-900',
                                            isQtyReceivedMismatch(it)
                                                ? 'border-yellow-300 bg-yellow-100 disabled:bg-yellow-50 disabled:text-slate-400'
                                                : 'border-slate-200 bg-white disabled:bg-slate-50 disabled:text-slate-400',
                                        ]"
                                        type="text"
                                        inputmode="numeric"
                                        :data-testid="`qty-received-input-${it.id}`"
                                        :value="
                                            qtyReceivedDrafts[it.id] ??
                                            (it.qty_received === null
                                                ? ''
                                                : String(it.qty_received))
                                        "
                                        :disabled="savingQtyReceived === it.id"
                                        placeholder=""
                                        @focus="startQtyReceivedEdit(it.id, it.qty_received)"
                                        @input="
                                            updateQtyReceivedDraft(
                                                it.id,
                                                ($event.target as HTMLInputElement).value,
                                            )
                                        "
                                        @keydown.enter.prevent="commitQtyReceivedEdit(it.id)"
                                        @blur="commitQtyReceivedEdit(it.id)"
                                    />
                                </td>
                                <td class="px-2 py-1 text-right font-medium tabular-nums">
                                    {{ it.qty_applied_to_inventory }}
                                </td>
                                <td class="px-2 py-1 text-right">
                                    <input
                                        class="w-20 rounded-md border border-slate-200 bg-white px-2 py-1 text-right text-xs tabular-nums text-slate-900 disabled:bg-slate-50 disabled:text-slate-400"
                                        type="text"
                                        inputmode="numeric"
                                        :data-testid="`qty-damaged-input-${it.id}`"
                                        :value="qtyDamagedDrafts[it.id] ?? String(it.qty_damaged)"
                                        :disabled="savingQtyDamaged === it.id"
                                        placeholder="0"
                                        @focus="startQtyDamagedEdit(it.id, it.qty_damaged)"
                                        @input="
                                            updateQtyDamagedDraft(
                                                it.id,
                                                ($event.target as HTMLInputElement).value,
                                            )
                                        "
                                        @keydown.enter.prevent="commitQtyDamagedEdit(it.id)"
                                        @blur="commitQtyDamagedEdit(it.id)"
                                    />
                                </td>
                                <td
                                    class="px-2 py-1 text-right tabular-nums"
                                    :data-testid="`po-item-preorder-${it.id}`"
                                >
                                    <RouterLink
                                        v-if="(it.store_preorder_unfulfilled_qty ?? 0) > 0"
                                        :to="storePreorderOrdersHref(it.sku)"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="inline-flex min-w-[2rem] items-center justify-end rounded-md bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-950 ring-1 ring-amber-300 hover:bg-amber-200"
                                        :title="`Open unfulfilled preorder orders for ${it.sku} in a new tab`"
                                    >
                                        {{ it.store_preorder_unfulfilled_qty }}
                                    </RouterLink>
                                    <span v-else class="text-slate-400">0</span>
                                </td>
                                <td class="px-2 py-1 text-right">
                                    <button
                                        type="button"
                                        class="rounded border border-rose-200 px-2 py-1 text-xs text-rose-700 hover:bg-rose-50 disabled:cursor-not-allowed disabled:opacity-50"
                                        :data-testid="`delete-line-${it.id}`"
                                        :disabled="
                                            deletingLineId === it.id ||
                                            (it.qty_received ?? 0) > 0 ||
                                            it.qty_applied_to_inventory > 0
                                        "
                                        :title="
                                            (it.qty_received ?? 0) > 0 ||
                                            it.qty_applied_to_inventory > 0
                                                ? 'Cannot delete a line with receiving or applied inventory'
                                                : 'Remove this line from the PO'
                                        "
                                        @click="deleteLineItem(it)"
                                    >
                                        {{ deletingLineId === it.id ? '…' : 'Delete' }}
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                        <tfoot>
                            <!--
                              25 columns (must match thead/tbody):
                              1 checkbox, 2 SKU, 3 Product(+Totals label), 4 vendor, 5 shipment,
                              6 unit cost, 7 ship/unit, 8 surcharge/unit, 9 landed,
                              10 available, 11 maintain, 12 not arrived, 13 reorder,
                              14 total ordered, 15 total sold, 16 selling, 17 latest landed,
                              18 multiplier, 19 PO Lines,
                              20–24 qty ordered/shipped/received/applied/damaged, 25 Delete.
                            -->
                            <tr
                                class="border-t border-slate-200 bg-slate-50 text-slate-800"
                                data-testid="po-items-totals-row"
                            >
                                <td class="px-2 py-2"></td>
                                <td class="px-2 py-2"></td>
                                <td class="px-2 py-2 font-semibold">
                                    Totals
                                    <span class="font-normal text-slate-600">
                                        ({{ totalSkuCount }} SKU{{
                                            totalSkuCount === 1 ? '' : 's'
                                        }})
                                    </span>
                                </td>
                                <td class="px-2 py-2"></td>
                                <td class="px-2 py-2"></td>
                                <td class="px-2 py-2"></td>
                                <td class="px-2 py-2"></td>
                                <td class="px-2 py-2"></td>
                                <td class="px-2 py-2"></td>
                                <td class="px-2 py-2"></td>
                                <td class="px-2 py-2"></td>
                                <td class="px-2 py-2"></td>
                                <td class="px-2 py-2"></td>
                                <td class="px-2 py-2"></td>
                                <td class="px-2 py-2"></td>
                                <td class="px-2 py-2"></td>
                                <td class="px-2 py-2"></td>
                                <td class="px-2 py-2"></td>
                                <td class="px-2 py-2"></td>
                                <td
                                    class="px-2 py-2 text-right font-semibold tabular-nums"
                                    data-testid="po-items-total-qty-ordered"
                                >
                                    {{ totalQtyOrdered }}
                                </td>
                                <td
                                    class="px-2 py-2 text-right font-semibold tabular-nums"
                                    data-testid="po-items-total-qty-shipped"
                                >
                                    {{ totalQtyShipped }}
                                </td>
                                <td
                                    class="px-2 py-2 text-right font-semibold tabular-nums"
                                    data-testid="po-items-total-qty-received"
                                >
                                    {{ totalQtyReceived }}
                                </td>
                                <td
                                    class="px-2 py-2 text-right font-semibold tabular-nums"
                                    data-testid="po-items-total-qty-applied"
                                >
                                    {{ totalQtyAppliedToInventory }}
                                </td>
                                <td
                                    class="px-2 py-2 text-right font-semibold tabular-nums"
                                    data-testid="po-items-total-qty-damaged"
                                >
                                    {{ totalQtyDamaged }}
                                </td>
                                <td
                                    class="px-2 py-2 text-right font-semibold tabular-nums"
                                    data-testid="po-items-total-preorder"
                                    :class="
                                        totalStorePreorderUnfulfilledQty > 0 ? 'text-amber-900' : ''
                                    "
                                >
                                    {{ totalStorePreorderUnfulfilledQty }}
                                </td>
                                <td class="px-2 py-2"></td>
                            </tr>
                        </tfoot>
                    </table>
                    <datalist id="po-item-vendor-options">
                        <option
                            v-for="v in productVendorDatalistOptions"
                            :key="`vendor-opt-${v}`"
                            :value="v"
                        />
                    </datalist>
                </div>
            </section>
        </div>
    </div>

    <BulkUpdatePoItemsDialog
        :open="bulkUpdateOpen"
        :selected-count="selectedItemIds.size"
        :busy="bulkUpdating"
        :vendor-options="productVendorOptions"
        @cancel="bulkUpdateOpen = false"
        @confirm="confirmBulkUpdate"
    />

    <PoWaterDecalPromoteDialog
        :open="waterDecalPromoteOpen"
        :busy="waterDecalPromoteBusy"
        :preview-busy="waterDecalPreviewBusy"
        :rows="waterDecalPromoteRows"
        :error="waterDecalPromoteError"
        @cancel="waterDecalPromoteOpen = false"
        @confirm="confirmWaterDecalPromote"
        @refresh="refreshWaterDecalPreview"
    />

    <BulkExportDialog
        :open="exportDialogOpen"
        :selected-count="poProductUuids.length"
        :busy="exportBusy"
        @cancel="exportDialogOpen = false"
        @confirm="onConfirmExport"
    />
    <BulkRecrawlDialog
        :open="recrawlDialogOpen"
        :selected-count="poProductUuids.length"
        :busy="recrawlBusy"
        @cancel="recrawlDialogOpen = false"
        @confirm="onConfirmRecrawl"
    />
    <PoWorkflowSetPricesDialog
        :open="setPricesDialogOpen"
        :busy="setPricesApplyBusy || setPricesPreviewLoading"
        :preview="setPricesPreview"
        :error="setPricesPreviewError"
        @cancel="closeSetPricesDialog"
        @confirm="confirmSetPricesApply"
    />
    <PoWorkflowExportShopifyDialog
        :open="exportShopifyDialogOpen"
        :busy="exportShopifyPrepareBusy || exportShopifyPreviewLoading"
        :preview="exportShopifyPreview"
        :push-summary="exportShopifyPushSummary"
        :error="exportShopifyPreviewError"
        :progress-percent="exportShopifyProgressPercent"
        :phase-label="exportShopifyPhaseLabel"
        @cancel="closeExportShopifyDialog"
        @confirm="confirmExportShopifyPush"
    />
    <PoWorkflowPullHandlesDialog
        :open="pullHandlesDialogOpen"
        :busy="pullHandlesApplyBusy || pullHandlesPreviewLoading"
        :preview="pullHandlesPreview"
        :pull-summary="pullHandlesSummary"
        :error="pullHandlesPreviewError"
        @cancel="closePullHandlesDialog"
        @confirm="confirmPullHandles"
    />
    <PoWorkflowMarkPublishedDialog
        :open="markPublishedDialogOpen"
        :product-count="poProductUuids.length"
        :busy="markPublishedBusy"
        @cancel="markPublishedDialogOpen = false"
        @confirm-mark-only="confirmMarkPublishedOnly"
        @confirm-mark-and-push="confirmMarkPublishedAndPush"
    />
    <BulkPushShopifyDialog
        :open="bulkShopifyPushOpen"
        :selected-count="poProductUuids.length"
        :selected-ids="poProductUuids"
        :busy="bulkShopifyPushing"
        :initial-push-options="bulkShopifyPushInitialOptions"
        @cancel="closeBulkShopifyPushDialog"
        @confirm="confirmPoBulkShopifyPush"
    />
    <PoWorkflowPushInventoryDialog
        :open="pushInventoryDialogOpen"
        :busy="pushInventoryPushBusy || pushInventoryPreviewLoading"
        :preview="pushInventoryPreview"
        :push-summary="pushInventoryPushSummary"
        :error="pushInventoryPreviewError"
        :received-date="po?.received_date ?? null"
        :fully-on-shelves-date="po?.fully_on_shelves_date ?? null"
        :exclude-from-latest-arrivals-ordering="po?.exclude_from_latest_arrivals_ordering ?? false"
        :progress-percent="pushInventoryProgressPercent"
        :phase-label="pushInventoryPhaseLabel"
        @cancel="closePushInventoryDialog"
        @confirm="confirmPushInventory"
    />
    <PoImportPreviewDialog
        :open="importPreviewOpen"
        :busy="reimporting || importMoreing || importPreviewLoading"
        :preview="importPreview"
        :error="importPreviewError"
        @cancel="closePoImportPreview"
        @confirm="confirmPoImportPreview"
    />
    <InventoryCheckApplyDialog
        :open="applyReceivedDialogOpen"
        :busy="applyingReceivedToAvailable"
        :pull-shopify="applyReceivedPullShopify"
        :push-shopify="applyReceivedPushShopify"
        :open-store-preorders="applyReceivedOpenStorePreorders"
        :open-store-preorders-loading="applyReceivedOpenStorePreordersLoading"
        :open-store-preorders-error="applyReceivedOpenStorePreordersError"
        title="Apply received to available"
        title-id="po-apply-received-title"
        description="Adds remaining sellable received units (received minus damaged minus already applied) to ERP available qty. Quantity always increments. Overwrite is not used on PO receive. Shopify steps below are optional."
        :confirm-label="applyReceivedConfirmLabel"
        busy-confirm-label="Applying…"
        @update:pull-shopify="applyReceivedPullShopify = $event"
        @update:push-shopify="applyReceivedPushShopify = $event"
        @confirm="confirmApplyReceivedFromDialog"
        @cancel="closeApplyReceivedDialog"
    />
    <ProductPoLinesDrawer
        :open="poLinesOpen"
        :product-id="poLinesProductId"
        :product-sku="poLinesProductSku"
        :product-name="poLinesProductName"
        @close="closePoLines"
    />
</template>
