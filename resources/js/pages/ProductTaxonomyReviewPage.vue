<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import TaxonomyReviewFilters, {
    type CanonicalFilterKey,
    type TaxonomyReviewFilterPayload,
} from '../components/products/TaxonomyReviewFilters.vue';
import TaxonomyBulkUpdateDialog from '../components/products/TaxonomyBulkUpdateDialog.vue';
import TaxonomyResearchSelectedDialog from '../components/products/TaxonomyResearchSelectedDialog.vue';
import TaxonomySeriesDecisionDialog from '../components/products/TaxonomySeriesDecisionDialog.vue';
import TaxonomyVerificationTable from '../components/products/TaxonomyVerificationTable.vue';
import ConfirmDialog from '../components/ui/ConfirmDialog.vue';
import { api } from '../lib/api';
import type {
    TaxonomyResearchField,
    TaxonomySummary,
    TaxonomyValues,
    TaxonomyVerification,
} from '../types/productTaxonomy';

const loading = ref(false);
const error = ref<string | null>(null);
const notice = ref<string | null>(null);
const reviewFilters = ref<TaxonomyReviewFilterPayload>({
    search: '',
    status: '',
    canonical: {
        department: '',
        manufacturer: '',
        franchise: '',
        product_line: '',
        subline: '',
        grade: '',
        series: '',
        scale: '',
        workshop_shelf: '',
        accessory_kind: '',
    },
    maximumConfidence: '',
    archived: 'all',
    differencesOnly: false,
    missingField: '',
});
const filterOptions = ref<Record<CanonicalFilterKey, string[]>>({
    department: [],
    manufacturer: [],
    franchise: [],
    product_line: [],
    subline: [],
    grade: [],
    series: [],
    scale: [],
    workshop_shelf: [],
    accessory_kind: [],
});
const page = ref(1);
const perPage = 50;
const lastPage = ref(1);
const totalMatching = ref(0);
const items = ref<TaxonomyVerification[]>([]);
const summary = ref<TaxonomySummary>({
    total: 0,
    proposed: 0,
    verified: 0,
    overridden: 0,
    low_confidence: 0,
});
const busyId = ref<string | null>(null);
const bulkBusy = ref(false);
const confirmBulkOpen = ref(false);
const bulkUpdateOpen = ref(false);
const bulkUpdateBusy = ref(false);
const selectedIds = ref<string[]>([]);
const exportBusy = ref(false);
const researchSelectedOpen = ref(false);
const researchSelectedBusy = ref(false);
const seriesDialogOpen = ref(false);
const seriesDialogItem = ref<TaxonomyVerification | null>(null);

const summaryCards = computed(() => [
    { label: 'total researched', value: summary.value.total },
    { label: 'proposed', value: summary.value.proposed },
    { label: 'low confidence', value: summary.value.low_confidence },
    { label: 'verified', value: summary.value.verified },
    { label: 'overridden', value: summary.value.overridden },
]);

async function loadSummary(): Promise<void> {
    const response = await api.get<{ data: TaxonomySummary }>('/api/v1/products/taxonomy/summary');
    summary.value = response.data.data;
}

function verificationParams(
    includePage: boolean,
): Record<string, string | number | string[] | boolean> {
    const params: Record<string, string | number | string[] | boolean> = {};
    if (includePage) {
        params.page = page.value;
        params.per_page = perPage;
    }
    const filters = reviewFilters.value;
    if (filters.search !== '') params.search = filters.search;
    if (filters.status !== '') params.status = filters.status;
    const filterParams: Record<CanonicalFilterKey, string> = {
        department: 'departments',
        manufacturer: 'manufacturers',
        franchise: 'franchises',
        product_line: 'product_lines',
        subline: 'sublines',
        grade: 'grades',
        series: 'series_values',
        scale: 'scales',
        workshop_shelf: 'workshop_shelves',
        accessory_kind: 'accessory_kinds',
    };
    for (const [key, value] of Object.entries(filters.canonical)) {
        if (value !== '') params[filterParams[key as CanonicalFilterKey]] = [value];
    }
    if (filters.maximumConfidence !== '') {
        params.maximum_confidence = Number(filters.maximumConfidence);
    }
    if (filters.archived !== 'all') params.archived = filters.archived;
    if (filters.differencesOnly) params.differences_only = 1;
    if (filters.missingField !== '') params.missing_fields = [filters.missingField];

    return params;
}

async function loadItems(): Promise<void> {
    const params = verificationParams(true);

    const response = await api.get<{
        data: TaxonomyVerification[];
        meta: { last_page: number; total: number };
    }>('/api/v1/products/taxonomy/verifications', { params });
    items.value = response.data.data;
    lastPage.value = response.data.meta.last_page;
    totalMatching.value = response.data.meta.total;
    const visible = new Set(items.value.map((item) => item.id));
    selectedIds.value = selectedIds.value.filter((id) => visible.has(id));
}

async function loadFilterOptions(): Promise<void> {
    const response = await api.get<{
        data: {
            departments: string[];
            manufacturers: string[];
            franchises: string[];
            product_lines: string[];
            sublines: string[];
            grades: string[];
            series: string[];
            scales: string[];
            workshop_shelves: string[];
            accessory_kinds: string[];
        };
    }>('/api/v1/products/taxonomy/filter-options');
    const data = response.data.data;
    filterOptions.value = {
        department: data.departments,
        manufacturer: data.manufacturers,
        franchise: data.franchises,
        product_line: data.product_lines,
        subline: data.sublines,
        grade: data.grades,
        series: data.series,
        scale: data.scales,
        workshop_shelf: data.workshop_shelves,
        accessory_kind: data.accessory_kinds,
    };
}

async function load(): Promise<void> {
    loading.value = true;
    error.value = null;
    try {
        await Promise.all([loadSummary(), loadItems(), loadFilterOptions()]);
    } catch {
        error.value = 'Unable to load taxonomy review data.';
    } finally {
        loading.value = false;
    }
}

function applyFilters(filters: TaxonomyReviewFilterPayload): void {
    reviewFilters.value = filters;
    page.value = 1;
    void loadItems();
}

function mergeApprovedVerification(
    current: TaxonomyVerification,
    next: TaxonomyVerification,
): TaxonomyVerification {
    return {
        ...current,
        ...next,
        series_resolution: next.series_resolution ?? current.series_resolution,
        product: {
            ...current.product,
            ...next.product,
        },
    };
}

function shiftSummaryCount(
    status: TaxonomyVerification['status'],
    delta: number,
    confidence: number,
): void {
    if (status === 'proposed') {
        summary.value.proposed = Math.max(0, summary.value.proposed + delta);
        if (confidence <= 75) {
            summary.value.low_confidence = Math.max(0, summary.value.low_confidence + delta);
        }
        return;
    }
    if (status === 'verified') {
        summary.value.verified = Math.max(0, summary.value.verified + delta);
        return;
    }
    summary.value.overridden = Math.max(0, summary.value.overridden + delta);
}

function applyApprovalLocally(current: TaxonomyVerification, next: TaxonomyVerification): void {
    const merged = mergeApprovedVerification(current, next);
    if (current.status !== merged.status) {
        shiftSummaryCount(current.status, -1, current.overall_confidence);
        shiftSummaryCount(merged.status, 1, current.overall_confidence);
    }
    const statusFilter = reviewFilters.value.status;
    if (statusFilter === '' || merged.status === statusFilter) {
        items.value = items.value.map((row) => (row.id === current.id ? merged : row));
        return;
    }
    items.value = items.value.filter((row) => row.id !== current.id);
    totalMatching.value = Math.max(0, totalMatching.value - 1);
    selectedIds.value = selectedIds.value.filter((id) => id !== current.id);
}

async function approve(
    item: TaxonomyVerification,
    values: TaxonomyValues | null,
    notes: string | null,
): Promise<void> {
    busyId.value = item.id;
    error.value = null;
    try {
        const response = await api.patch<{ data: TaxonomyVerification }>(
            `/api/v1/products/taxonomy/verifications/${item.id}/approve`,
            {
                values: values ?? {},
                operator: 'local-operator',
                notes,
            },
        );
        applyApprovalLocally(item, response.data.data);
        notice.value = values
            ? `Saved override for ${item.product.sku}.`
            : `Approved ${item.product.sku}.`;
    } catch {
        error.value = `Unable to approve ${item.product.sku}.`;
    } finally {
        busyId.value = null;
    }
}

async function confirmResearchSelected(fields: TaxonomyResearchField[]): Promise<void> {
    researchSelectedOpen.value = false;
    researchSelectedBusy.value = true;
    error.value = null;
    try {
        const response = await api.post<{
            data: { researched: number; skipped: number; failed: number };
        }>('/api/v1/products/taxonomy/verifications/research', {
            confirm: true,
            verification_ids: selectedIds.value,
            fields,
        });
        const result = response.data.data;
        const fieldLabel =
            fields.length === 1
                ? fields[0]
                : fields.length === 11
                  ? 'all fields'
                  : `${fields.length} fields`;
        notice.value = `Researched ${result.researched} row(s) (${fieldLabel}). Skipped ${result.skipped}. Failed ${result.failed}. Review proposed values before approving.`;
        selectedIds.value = [];
        await Promise.all([loadSummary(), loadItems()]);
    } catch {
        error.value = 'Unable to research selected rows.';
    } finally {
        researchSelectedBusy.value = false;
    }
}

function openSeriesDecision(item: TaxonomyVerification): void {
    seriesDialogItem.value = item;
    seriesDialogOpen.value = true;
}

async function saveSeriesDecision(
    item: TaxonomyVerification,
    series: string | null,
    notes: string | null,
): Promise<void> {
    busyId.value = item.id;
    error.value = null;
    try {
        const response = await api.patch<{ data: TaxonomyVerification }>(
            `/api/v1/products/taxonomy/verifications/${item.id}/approve`,
            {
                values: { series },
                operator: 'local-operator',
                notes,
            },
        );
        applyApprovalLocally(item, response.data.data);
        notice.value = `Saved series for ${item.product.sku}.`;
        seriesDialogOpen.value = false;
        seriesDialogItem.value = null;
    } catch {
        error.value = `Unable to save series for ${item.product.sku}.`;
    } finally {
        busyId.value = null;
    }
}

async function confirmBulkApprove(): Promise<void> {
    confirmBulkOpen.value = false;
    bulkBusy.value = true;
    error.value = null;
    try {
        const response = await api.post<{
            data: { approved: number; skipped: number; failed: number };
        }>('/api/v1/products/taxonomy/verifications/bulk-approve', {
            ...verificationParams(false),
            confirm: true,
            operator: 'local-operator',
            minimum_confidence: 90,
            exclude_test_skus: true,
            require_kit_manufacturer: true,
        });
        const result = response.data.data;
        notice.value = `Approved ${result.approved} proposals. Skipped ${result.skipped}. Failed ${result.failed}.`;
        await Promise.all([loadSummary(), loadItems()]);
    } catch {
        error.value = 'Unable to bulk-approve matching proposals.';
    } finally {
        bulkBusy.value = false;
    }
}

async function confirmBulkUpdate(
    values: Partial<TaxonomyValues>,
    notes: string | null,
): Promise<void> {
    bulkUpdateBusy.value = true;
    error.value = null;
    try {
        const response = await api.post<{
            data: { updated: number; skipped: number; failed: number };
        }>('/api/v1/products/taxonomy/verifications/bulk-update', {
            confirm: true,
            operator: 'local-operator',
            notes,
            verification_ids: selectedIds.value,
            values,
        });
        const result = response.data.data;
        notice.value = `Updated ${result.updated} row(s). Skipped ${result.skipped}. Failed ${result.failed}.`;
        bulkUpdateOpen.value = false;
        selectedIds.value = [];
        await Promise.all([loadSummary(), loadItems()]);
    } catch {
        error.value = 'Unable to bulk-update selected proposals.';
    } finally {
        bulkUpdateBusy.value = false;
    }
}

async function exportConfirmationList(): Promise<void> {
    exportBusy.value = true;
    error.value = null;
    try {
        const response = await api.get<Blob>('/api/v1/products/taxonomy/export', {
            params: verificationParams(false),
            responseType: 'blob',
        });
        const url = URL.createObjectURL(response.data);
        const link = document.createElement('a');
        link.href = url;
        link.download = 'taxonomy-confirmation.csv';
        link.click();
        URL.revokeObjectURL(url);
        notice.value = 'Downloaded the confirmation list.';
    } catch {
        error.value = 'Unable to export the confirmation list.';
    } finally {
        exportBusy.value = false;
    }
}

onMounted(() => {
    void load();
});
</script>

<template>
    <div class="space-y-6">
        <header class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <p class="text-sm font-semibold uppercase tracking-wide text-sky-700">Products</p>
                <h1 class="text-3xl font-bold text-slate-950">Taxonomy review</h1>
                <p class="mt-1 max-w-3xl text-sm text-slate-600">
                    Verify evidence-backed canonical fields before Shopify receives additive
                    taxonomy metafields. Click a <strong>Series</strong> value to compare ERP,
                    Plamod, rules, wiki, and Bandai sources, then save your decision. Select any row
                    (including verified) for bulk updates or to re-run taxonomy research on only
                    those SKUs.
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                <button
                    data-testid="taxonomy-export"
                    type="button"
                    class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-900 hover:bg-slate-50 disabled:opacity-50"
                    :disabled="loading || exportBusy"
                    @click="exportConfirmationList"
                >
                    Export confirmation list
                </button>
                <button
                    data-testid="taxonomy-bulk-update"
                    type="button"
                    class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-900 hover:bg-slate-50 disabled:opacity-50"
                    :disabled="loading || bulkUpdateBusy || selectedIds.length === 0"
                    @click="bulkUpdateOpen = true"
                >
                    Bulk update{{ selectedIds.length > 0 ? ` (${selectedIds.length})` : '' }}
                </button>
                <button
                    data-testid="taxonomy-bulk-approve"
                    type="button"
                    class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-900 hover:bg-slate-50 disabled:opacity-50"
                    :disabled="loading || bulkBusy"
                    @click="confirmBulkOpen = true"
                >
                    Approve high-confidence
                </button>
                <button
                    data-testid="taxonomy-research-selected"
                    type="button"
                    class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-900 hover:bg-slate-50 disabled:opacity-50"
                    :disabled="loading || researchSelectedBusy || selectedIds.length === 0"
                    @click="researchSelectedOpen = true"
                >
                    Research selected{{ selectedIds.length > 0 ? ` (${selectedIds.length})` : '' }}
                </button>
            </div>
        </header>

        <div
            v-if="notice"
            class="rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800"
        >
            {{ notice }}
        </div>
        <div
            v-if="error"
            class="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800"
        >
            {{ error }}
        </div>

        <section class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
            <article
                v-for="card in summaryCards"
                :key="card.label"
                class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm"
            >
                <p class="text-lg font-bold text-slate-950">{{ card.value }} {{ card.label }}</p>
            </article>
        </section>

        <TaxonomyReviewFilters
            v-model="reviewFilters"
            :options="filterOptions"
            @apply="applyFilters"
        />

        <p
            v-if="!loading && summary.total > 0"
            class="text-sm text-slate-600"
            data-testid="taxonomy-result-count"
        >
            Showing page {{ page }} of {{ lastPage }} — <strong>{{ totalMatching }}</strong> row(s)
            match the active filters (latest research run has {{ summary.total }} total).
        </p>

        <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
            <div v-if="loading" class="p-8 text-center text-sm text-slate-500">
                Loading taxonomy…
            </div>
            <div
                v-else-if="items.length === 0"
                class="space-y-3 p-8 text-center text-sm text-slate-600"
            >
                <p>No taxonomy records match the <strong>active</strong> filters.</p>
                <p class="mx-auto max-w-xl text-slate-700">
                    Loaded status filter:
                    <strong>{{ reviewFilters.status === '' ? 'All' : reviewFilters.status }}</strong
                    >. Summary cards count the whole latest run ({{ summary.total }}), not only what
                    is on screen.
                </p>
            </div>
            <TaxonomyVerificationTable
                v-else
                :items="items"
                :busy-id="busyId"
                :selected-ids="selectedIds"
                @approve="approve"
                @series-decide="openSeriesDecision"
                @update:selected-ids="selectedIds = $event"
            />
        </section>

        <TaxonomyBulkUpdateDialog
            :open="bulkUpdateOpen"
            :selected-count="selectedIds.length"
            :busy="bulkUpdateBusy"
            :options="filterOptions"
            @confirm="confirmBulkUpdate"
            @cancel="bulkUpdateOpen = false"
        />

        <TaxonomySeriesDecisionDialog
            :open="seriesDialogOpen"
            :item="seriesDialogItem"
            :series-options="filterOptions.series"
            :busy="busyId !== null"
            @confirm="saveSeriesDecision"
            @cancel="
                seriesDialogOpen = false;
                seriesDialogItem = null;
            "
        />

        <ConfirmDialog
            :open="confirmBulkOpen"
            title="Approve high-confidence proposals?"
            message="This applies matching proposed values to ERP products: model kits at 90%+ confidence (with manufacturer), workshop supplies/paints/tools at 88%+ (with manufacturer or product line). Test SKUs and incomplete kits are skipped."
            confirm-text="Approve matching"
            variant="primary"
            :busy="bulkBusy"
            @confirm="confirmBulkApprove"
            @cancel="confirmBulkOpen = false"
        />

        <TaxonomyResearchSelectedDialog
            :open="researchSelectedOpen"
            :selected-count="selectedIds.length"
            :busy="researchSelectedBusy"
            @confirm="confirmResearchSelected"
            @cancel="researchSelectedOpen = false"
        />

        <footer class="flex items-center justify-between text-sm text-slate-600">
            <button
                type="button"
                class="rounded border border-slate-300 px-3 py-1.5 disabled:opacity-40"
                :disabled="page <= 1"
                @click="
                    page--;
                    loadItems();
                "
            >
                Previous
            </button>
            <span>Page {{ page }} of {{ lastPage }}</span>
            <button
                type="button"
                class="rounded border border-slate-300 px-3 py-1.5 disabled:opacity-40"
                :disabled="page >= lastPage"
                @click="
                    page++;
                    loadItems();
                "
            >
                Next
            </button>
        </footer>
    </div>
</template>
