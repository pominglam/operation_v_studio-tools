<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { RouterLink } from 'vue-router';
import { api } from '../lib/api';
import { useClientTableSort } from '../composables/useClientTableSort';
import {
    buildTaxonomyCensusProductsUrl,
    parseTaxonomyCensusReportResponse,
    TAXONOMY_CENSUS_DIMENSION_LABELS,
    TAXONOMY_CENSUS_DIMENSIONS,
    type TaxonomyCensusDimension,
    type TaxonomyCensusReport,
    type TaxonomyCensusValueRow,
    type TaxonomyValueSortKey,
} from '../lib/taxonomyCensusReport';

type PanelId =
    | 'overview'
    | 'values'
    | 'manufacturers'
    | 'franchises'
    | 'hierarchy'
    | 'facets'
    | 'quality'
    | 'decisions';

const loading = ref(false);
const error = ref<string | null>(null);
const report = ref<TaxonomyCensusReport | null>(null);
const activePanel = ref<PanelId>('overview');
const valueDimension = ref<TaxonomyCensusDimension>('manufacturer');

const panels: Array<{ id: PanelId; label: string }> = [
    { id: 'overview', label: 'Overview' },
    { id: 'values', label: 'Value counts' },
    { id: 'manufacturers', label: 'Manufacturers' },
    { id: 'franchises', label: 'Franchises' },
    { id: 'hierarchy', label: 'Hierarchy' },
    { id: 'facets', label: 'Workshop facets' },
    { id: 'quality', label: 'Quality flags' },
    { id: 'decisions', label: 'Decision dataset' },
];

const valueRows = computed<TaxonomyCensusValueRow[]>(
    () => report.value?.by_field[valueDimension.value] ?? [],
);

const valueSort = useClientTableSort<TaxonomyValueSortKey>('published', 'desc');

const sortedValueRows = computed(() => valueSort.sortedRows(valueRows.value, compareValueRows));

function compareValueRows(a: TaxonomyCensusValueRow, b: TaxonomyCensusValueRow, column: TaxonomyValueSortKey): number {
    switch (column) {
        case 'value':
            return a.value.localeCompare(b.value);
        case 'total':
            return a.total - b.total;
        case 'active':
            return a.active - b.active;
        case 'published':
            return a.published - b.published;
        case 'in_stock':
            return a.in_stock - b.in_stock;
        case 'preorder':
            return a.preorder - b.preorder;
        case 'pct_published':
            return a.pct_published - b.pct_published;
        default:
            return 0;
    }
}

const decisionRows = computed(() => report.value?.frontend_decision_dataset ?? []);

type DecisionSortKey = 'dimension' | 'value' | 'published' | 'in_stock' | 'depth_note';

const decisionSort = useClientTableSort<DecisionSortKey>('published', 'desc');

const sortedDecisionRows = computed(() =>
    decisionSort.sortedRows(decisionRows.value, (a, b, column) => {
        switch (column) {
            case 'dimension':
                return a.dimension.localeCompare(b.dimension);
            case 'value':
                return a.value.localeCompare(b.value);
            case 'published':
                return a.published - b.published;
            case 'in_stock':
                return a.in_stock - b.in_stock;
            case 'depth_note':
                return a.depth_note.localeCompare(b.depth_note);
            default:
                return 0;
        }
    }),
);

function sortMark(column: string, active: string, dir: 'asc' | 'desc'): string {
    if (column !== active) {
        return '';
    }

    return dir === 'asc' ? ' ↑' : ' ↓';
}

async function load(): Promise<void> {
    loading.value = true;
    error.value = null;
    try {
        const res = await api.get('/api/v1/reports/taxonomy-census');
        report.value = parseTaxonomyCensusReportResponse(res.data);
        if (!report.value) {
            error.value = 'Unexpected report shape from API.';
        }
    } catch {
        error.value = 'Unable to load taxonomy census.';
    } finally {
        loading.value = false;
    }
}

onMounted(() => {
    void load();
});

const generatedLabel = computed(() => {
    if (!report.value?.generated_at) {
        return '';
    }

    const d = new Date(report.value.generated_at);

    return d.toLocaleString();
});

const bucketOrder = ['50+', '25-49', '10-24', '5-9', '1-4', '0 published'];

function facetDimensions(): string[] {
    return Object.keys(report.value?.workshop_facets ?? {}).sort();
}
</script>

<template>
    <section class="space-y-6" data-testid="taxonomy-census-report">
        <header class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 class="text-lg font-semibold text-slate-900">Canonical taxonomy census</h2>
                <p class="mt-1 max-w-3xl text-sm text-slate-600">
                    Read-only counts on canonical fields only. Excludes vendor, main_type, legacy type,
                    and legacy brand. Published catalogue is the primary sort key.
                </p>
                <p v-if="generatedLabel" class="mt-1 text-xs text-slate-500">
                    Generated {{ generatedLabel }}
                </p>
            </div>
            <button
                type="button"
                class="rounded-md bg-slate-900 px-3 py-2 text-sm font-semibold text-white hover:bg-slate-800 disabled:opacity-50"
                :disabled="loading"
                data-testid="taxonomy-census-refresh"
                @click="load"
            >
                Refresh
            </button>
        </header>

        <p v-if="error" class="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800">
            {{ error }}
        </p>

        <div v-if="loading && !report" class="text-sm text-slate-600">
            Loading census… This report scans the full catalogue and can take about a minute.
        </div>

        <template v-if="report">
            <nav class="flex flex-wrap gap-1 border-b border-slate-200 pb-2">
                <button
                    v-for="panel in panels"
                    :key="panel.id"
                    type="button"
                    class="rounded-md px-3 py-1.5 text-sm font-medium"
                    :class="
                        activePanel === panel.id
                            ? 'bg-slate-900 text-white'
                            : 'bg-slate-100 text-slate-700 hover:bg-slate-200'
                    "
                    @click="activePanel = panel.id"
                >
                    {{ panel.label }}
                </button>
            </nav>

            <div v-if="activePanel === 'overview'" class="space-y-6">
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                    <div class="rounded-lg border border-slate-200 bg-white p-4">
                        <div class="text-xs font-medium uppercase text-slate-500">Total</div>
                        <div class="mt-1 text-2xl font-semibold text-slate-900">
                            {{ report.catalogue.total }}
                        </div>
                    </div>
                    <div class="rounded-lg border border-slate-200 bg-white p-4">
                        <div class="text-xs font-medium uppercase text-slate-500">Active</div>
                        <div class="mt-1 text-2xl font-semibold text-slate-900">
                            {{ report.catalogue.active }}
                        </div>
                    </div>
                    <div class="rounded-lg border border-slate-200 bg-white p-4">
                        <div class="text-xs font-medium uppercase text-slate-500">Published</div>
                        <div class="mt-1 text-2xl font-semibold text-slate-900">
                            {{ report.catalogue.published }}
                        </div>
                    </div>
                    <div class="rounded-lg border border-slate-200 bg-white p-4">
                        <div class="text-xs font-medium uppercase text-slate-500">Pub. in stock</div>
                        <div class="mt-1 text-2xl font-semibold text-slate-900">
                            {{ report.catalogue.published_in_stock }}
                        </div>
                    </div>
                    <div class="rounded-lg border border-slate-200 bg-white p-4">
                        <div class="text-xs font-medium uppercase text-slate-500">Pub. preorder</div>
                        <div class="mt-1 text-2xl font-semibold text-slate-900">
                            {{ report.catalogue.published_preorder }}
                        </div>
                    </div>
                </div>

                <details class="rounded-lg border border-slate-200 bg-slate-50 px-4 py-3 text-sm">
                    <summary class="cursor-pointer font-medium text-slate-800">Count definitions</summary>
                    <ul class="mt-2 list-disc space-y-1 pl-5 text-slate-600">
                        <li v-for="(text, key) in report.definitions" :key="key">
                            <span class="font-medium text-slate-800">{{ key }}</span
                            >: {{ text }}
                        </li>
                    </ul>
                </details>

                <div class="overflow-x-auto rounded-lg border border-slate-200">
                    <table class="min-w-full text-sm" data-testid="taxonomy-census-coverage-table">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase text-slate-600">
                            <tr>
                                <th class="px-3 py-2">Dimension</th>
                                <th class="px-3 py-2 text-right">Distinct</th>
                                <th class="px-3 py-2 text-right">Published filled</th>
                                <th class="px-3 py-2 text-right">Missing</th>
                                <th class="px-3 py-2 text-right">Coverage %</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="dim in TAXONOMY_CENSUS_DIMENSIONS"
                                :key="dim"
                                class="border-t border-slate-100"
                            >
                                <td class="px-3 py-2 font-medium text-slate-900">
                                    {{ TAXONOMY_CENSUS_DIMENSION_LABELS[dim] }}
                                </td>
                                <td class="px-3 py-2 text-right tabular-nums">
                                    {{ report.coverage[dim].distinct_values }}
                                </td>
                                <td class="px-3 py-2 text-right tabular-nums">
                                    {{ report.coverage[dim].published_classified }}
                                </td>
                                <td class="px-3 py-2 text-right tabular-nums">
                                    {{ report.coverage[dim].published_missing }}
                                </td>
                                <td class="px-3 py-2 text-right tabular-nums">
                                    {{ report.coverage[dim].coverage_pct }}%
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="overflow-x-auto rounded-lg border border-slate-200">
                    <table class="min-w-full text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase text-slate-600">
                            <tr>
                                <th class="px-3 py-2">Dimension</th>
                                <th
                                    v-for="bucket in bucketOrder"
                                    :key="bucket"
                                    class="px-3 py-2 text-right"
                                >
                                    {{ bucket }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="dim in TAXONOMY_CENSUS_DIMENSIONS"
                                :key="`dist-${dim}`"
                                class="border-t border-slate-100"
                            >
                                <td class="px-3 py-2 font-medium text-slate-900">
                                    {{ TAXONOMY_CENSUS_DIMENSION_LABELS[dim] }}
                                </td>
                                <td
                                    v-for="bucket in bucketOrder"
                                    :key="`${dim}-${bucket}`"
                                    class="px-3 py-2 text-right tabular-nums"
                                >
                                    {{ report.distribution[dim][bucket] ?? 0 }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div v-else-if="activePanel === 'values'" class="space-y-4">
                <label class="block text-sm font-medium text-slate-700">
                    Dimension
                    <select
                        v-model="valueDimension"
                        class="mt-1 block w-full max-w-xs rounded-md border border-slate-200 bg-white px-3 py-2 text-sm"
                        data-testid="taxonomy-census-dimension-select"
                    >
                        <option v-for="dim in TAXONOMY_CENSUS_DIMENSIONS" :key="dim" :value="dim">
                            {{ TAXONOMY_CENSUS_DIMENSION_LABELS[dim] }}
                        </option>
                    </select>
                </label>

                <div class="overflow-x-auto rounded-lg border border-slate-200">
                    <table class="min-w-full text-sm" data-testid="taxonomy-census-values-table">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase text-slate-600">
                            <tr>
                                <th class="px-3 py-2">
                                    <button type="button" class="hover:text-slate-900" @click="valueSort.toggleSort('value')">
                                        Value{{ sortMark('value', valueSort.sortBy.value ?? '', valueSort.sortDir.value) }}
                                    </button>
                                </th>
                                <th class="px-3 py-2 text-right">
                                    <button
                                        type="button"
                                        class="hover:text-slate-900"
                                        @click="valueSort.toggleSort('total')"
                                    >
                                        Total{{ sortMark('total', valueSort.sortBy.value ?? '', valueSort.sortDir.value) }}
                                    </button>
                                </th>
                                <th class="px-3 py-2 text-right">
                                    <button
                                        type="button"
                                        class="hover:text-slate-900"
                                        @click="valueSort.toggleSort('active')"
                                    >
                                        Active{{ sortMark('active', valueSort.sortBy.value ?? '', valueSort.sortDir.value) }}
                                    </button>
                                </th>
                                <th class="px-3 py-2 text-right">
                                    <button
                                        type="button"
                                        class="hover:text-slate-900"
                                        @click="valueSort.toggleSort('published')"
                                    >
                                        Published{{ sortMark('published', valueSort.sortBy.value ?? '', valueSort.sortDir.value) }}
                                    </button>
                                </th>
                                <th class="px-3 py-2 text-right">
                                    <button
                                        type="button"
                                        class="hover:text-slate-900"
                                        @click="valueSort.toggleSort('in_stock')"
                                    >
                                        In stock{{ sortMark('in_stock', valueSort.sortBy.value ?? '', valueSort.sortDir.value) }}
                                    </button>
                                </th>
                                <th class="px-3 py-2 text-right">
                                    <button
                                        type="button"
                                        class="hover:text-slate-900"
                                        @click="valueSort.toggleSort('preorder')"
                                    >
                                        Preorder{{ sortMark('preorder', valueSort.sortBy.value ?? '', valueSort.sortDir.value) }}
                                    </button>
                                </th>
                                <th class="px-3 py-2 text-right">
                                    <button
                                        type="button"
                                        class="hover:text-slate-900"
                                        @click="valueSort.toggleSort('pct_published')"
                                    >
                                        % Pub{{ sortMark('pct_published', valueSort.sortBy.value ?? '', valueSort.sortDir.value) }}
                                    </button>
                                </th>
                                <th class="px-3 py-2">Products</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="row in sortedValueRows"
                                :key="`${valueDimension}-${row.value}`"
                                class="border-t border-slate-100 hover:bg-slate-50"
                            >
                                <td class="px-3 py-2 font-medium text-slate-900">{{ row.value }}</td>
                                <td class="px-3 py-2 text-right tabular-nums">{{ row.total }}</td>
                                <td class="px-3 py-2 text-right tabular-nums">{{ row.active }}</td>
                                <td class="px-3 py-2 text-right tabular-nums">{{ row.published }}</td>
                                <td class="px-3 py-2 text-right tabular-nums">{{ row.in_stock }}</td>
                                <td class="px-3 py-2 text-right tabular-nums">{{ row.preorder }}</td>
                                <td class="px-3 py-2 text-right tabular-nums">{{ row.pct_published }}</td>
                                <td class="px-3 py-2">
                                    <RouterLink
                                        v-if="row.published > 0"
                                        class="text-sm font-medium text-blue-700 hover:underline"
                                        :to="buildTaxonomyCensusProductsUrl(valueDimension, row.value)"
                                        target="_blank"
                                    >
                                        View
                                    </RouterLink>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div v-else-if="activePanel === 'manufacturers'" class="overflow-x-auto rounded-lg border border-slate-200">
                <table class="min-w-full text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase text-slate-600">
                        <tr>
                            <th class="px-3 py-2">Manufacturer</th>
                            <th class="px-3 py-2 text-right">Published</th>
                            <th class="px-3 py-2 text-right">In stock</th>
                            <th class="px-3 py-2 text-right">Preorder</th>
                            <th class="px-3 py-2">Departments</th>
                            <th class="px-3 py-2">Product lines</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in report.manufacturer_detail"
                            :key="row.manufacturer"
                            class="border-t border-slate-100 align-top"
                        >
                            <td class="px-3 py-2 font-medium text-slate-900">{{ row.manufacturer }}</td>
                            <td class="px-3 py-2 text-right tabular-nums">{{ row.published }}</td>
                            <td class="px-3 py-2 text-right tabular-nums">{{ row.in_stock }}</td>
                            <td class="px-3 py-2 text-right tabular-nums">{{ row.preorder }}</td>
                            <td class="px-3 py-2 text-xs text-slate-700">{{ row.departments.join('; ') }}</td>
                            <td class="px-3 py-2 text-xs text-slate-700">{{ row.product_lines.join('; ') }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div
                v-else-if="activePanel === 'franchises'"
                class="overflow-x-auto rounded-lg border border-slate-200"
            >
                <table class="min-w-full text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase text-slate-600">
                        <tr>
                            <th class="px-3 py-2">Franchise</th>
                            <th class="px-3 py-2 text-right">Published</th>
                            <th class="px-3 py-2 text-right">In stock</th>
                            <th class="px-3 py-2">Manufacturers</th>
                            <th class="px-3 py-2">Product lines</th>
                            <th class="px-3 py-2">Departments</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in report.franchise_detail"
                            :key="row.franchise"
                            class="border-t border-slate-100 align-top"
                        >
                            <td class="px-3 py-2 font-medium text-slate-900">{{ row.franchise }}</td>
                            <td class="px-3 py-2 text-right tabular-nums">{{ row.published }}</td>
                            <td class="px-3 py-2 text-right tabular-nums">{{ row.in_stock }}</td>
                            <td class="px-3 py-2 text-xs text-slate-700">{{ row.manufacturers }}</td>
                            <td class="px-3 py-2 text-xs text-slate-700">{{ row.product_lines }}</td>
                            <td class="px-3 py-2 text-xs text-slate-700">{{ row.departments }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div
                v-else-if="activePanel === 'hierarchy'"
                class="overflow-x-auto rounded-lg border border-slate-200"
            >
                <table class="min-w-full text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase text-slate-600">
                        <tr>
                            <th class="px-3 py-2">Relation</th>
                            <th class="px-3 py-2">Parent</th>
                            <th class="px-3 py-2">Child</th>
                            <th class="px-3 py-2 text-right">Published</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="(row, idx) in report.hierarchy"
                            :key="`${row.relation}-${idx}`"
                            class="border-t border-slate-100"
                        >
                            <td class="px-3 py-2 text-slate-700">{{ row.relation }}</td>
                            <td class="px-3 py-2 font-medium text-slate-900">{{ row.parent }}</td>
                            <td class="px-3 py-2 text-slate-900">{{ row.child }}</td>
                            <td class="px-3 py-2 text-right tabular-nums">{{ row.published }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div v-else-if="activePanel === 'facets'" class="space-y-6">
                <p class="text-sm text-slate-600">
                    Counts are published products with non-empty workshop_facets JSON (per facet key).
                </p>
                <div
                    v-for="dim in facetDimensions()"
                    :key="dim"
                    class="overflow-x-auto rounded-lg border border-slate-200"
                >
                    <h3 class="border-b border-slate-200 bg-slate-50 px-3 py-2 text-sm font-semibold text-slate-900">
                        {{ dim }}
                    </h3>
                    <table class="min-w-full text-sm">
                        <thead class="text-left text-xs font-semibold uppercase text-slate-600">
                            <tr>
                                <th class="px-3 py-2">Value</th>
                                <th class="px-3 py-2 text-right">Published SKUs</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="(count, val) in report.workshop_facets[dim]"
                                :key="`${dim}-${val}`"
                                class="border-t border-slate-100"
                            >
                                <td class="px-3 py-2 text-slate-900">{{ val }}</td>
                                <td class="px-3 py-2 text-right tabular-nums">{{ count }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div v-else-if="activePanel === 'quality'" class="space-y-3">
                <p v-if="report.quality_flags.length === 0" class="text-sm text-slate-600">
                    No automated case/spelling variant flags on published values.
                </p>
                <div
                    v-for="(flag, idx) in report.quality_flags"
                    :key="idx"
                    class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-950"
                >
                    <div class="font-medium">{{ flag.type }} · {{ flag.field }}</div>
                    <ul v-if="flag.detail" class="mt-1 list-disc pl-5">
                        <li v-for="d in flag.detail" :key="d.label">{{ d.label }} ({{ d.count }})</li>
                    </ul>
                </div>
            </div>

            <div v-else-if="activePanel === 'decisions'" class="overflow-x-auto rounded-lg border border-slate-200">
                <table class="min-w-full text-sm" data-testid="taxonomy-census-decision-table">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase text-slate-600">
                        <tr>
                            <th class="px-3 py-2">
                                <button
                                    type="button"
                                    class="hover:text-slate-900"
                                    @click="decisionSort.toggleSort('dimension')"
                                >
                                    Dimension{{ sortMark('dimension', decisionSort.sortBy.value ?? '', decisionSort.sortDir.value) }}
                                </button>
                            </th>
                            <th class="px-3 py-2">
                                <button type="button" class="hover:text-slate-900" @click="decisionSort.toggleSort('value')">
                                    Value{{ sortMark('value', decisionSort.sortBy.value ?? '', decisionSort.sortDir.value) }}
                                </button>
                            </th>
                            <th class="px-3 py-2 text-right">
                                <button
                                    type="button"
                                    class="hover:text-slate-900"
                                    @click="decisionSort.toggleSort('published')"
                                >
                                    Published{{ sortMark('published', decisionSort.sortBy.value ?? '', decisionSort.sortDir.value) }}
                                </button>
                            </th>
                            <th class="px-3 py-2 text-right">
                                <button
                                    type="button"
                                    class="hover:text-slate-900"
                                    @click="decisionSort.toggleSort('in_stock')"
                                >
                                    In stock{{ sortMark('in_stock', decisionSort.sortBy.value ?? '', decisionSort.sortDir.value) }}
                                </button>
                            </th>
                            <th class="px-3 py-2">
                                <button
                                    type="button"
                                    class="hover:text-slate-900"
                                    @click="decisionSort.toggleSort('depth_note')"
                                >
                                    Depth{{ sortMark('depth_note', decisionSort.sortBy.value ?? '', decisionSort.sortDir.value) }}
                                </button>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="(row, idx) in sortedDecisionRows"
                            :key="`${row.dimension}-${row.value}-${idx}`"
                            class="border-t border-slate-100"
                        >
                            <td class="px-3 py-2 text-slate-700">{{ row.dimension }}</td>
                            <td class="px-3 py-2 font-medium text-slate-900">{{ row.value }}</td>
                            <td class="px-3 py-2 text-right tabular-nums">{{ row.published }}</td>
                            <td class="px-3 py-2 text-right tabular-nums">{{ row.in_stock }}</td>
                            <td class="px-3 py-2 text-slate-600">{{ row.depth_note }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </template>
    </section>
</template>