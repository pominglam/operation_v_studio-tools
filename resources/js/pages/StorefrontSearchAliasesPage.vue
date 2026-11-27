<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import ConfirmDialog from '../components/ui/ConfirmDialog.vue';
import { api, extractApiError } from '../lib/api';

type AliasRow = {
    id: number;
    alias: string;
    canonical_query: string;
    destination_type: string | null;
    destination_value: string | null;
    destination_path: string | null;
    enabled: boolean;
    notes: string | null;
    updated_at: string | null;
};

type PublicationState = {
    status: 'published' | 'changes_not_published' | 'publication_failed';
    current_payload_hash: string | null;
    published_payload_hash: string | null;
    published_at: string | null;
    last_publish_error: string | null;
};

type PreviewResult = {
    original: string;
    normalized: string;
    matched_alias: string | null;
    matched_canonical: string | null;
    exact_destination: string | null;
};

const rows = ref<AliasRow[]>([]);
const publication = ref<PublicationState | null>(null);
const loading = ref(false);
const publishing = ref(false);
const saving = ref(false);
const errorMessage = ref<string | null>(null);
const successMessage = ref<string | null>(null);
const confirmDelete = ref<AliasRow | null>(null);

const showForm = ref(false);
const editing = ref<AliasRow | null>(null);
const formAlias = ref('');
const formCanonical = ref('');
const formEnabled = ref(true);
const formNotes = ref('');
const formExactIntentMode = ref<'search' | 'collection'>('search');
const formDestinationHandle = ref('');

const previewQuery = ref('snaa');
const previewResult = ref<PreviewResult | null>(null);
const previewLoading = ref(false);

const publicationLabel = computed(() => {
    const status = publication.value?.status;
    if (status === 'published') {
        return 'Published';
    }
    if (status === 'publication_failed') {
        return 'Publication failed';
    }
    return 'Changes not published';
});

function resetForm(): void {
    formAlias.value = '';
    formCanonical.value = '';
    formEnabled.value = true;
    formNotes.value = '';
    formExactIntentMode.value = 'search';
    formDestinationHandle.value = '';
    editing.value = null;
}

function openCreate(): void {
    resetForm();
    showForm.value = true;
}

function openEdit(row: AliasRow): void {
    editing.value = row;
    formAlias.value = row.alias;
    formCanonical.value = row.canonical_query;
    formEnabled.value = row.enabled;
    formNotes.value = row.notes ?? '';
    if (row.destination_type === 'collection' && row.destination_value) {
        formExactIntentMode.value = 'collection';
        formDestinationHandle.value = row.destination_value;
    } else {
        formExactIntentMode.value = 'search';
        formDestinationHandle.value = '';
    }
    showForm.value = true;
}

const formDestinationPath = computed(() => {
    const handle = formDestinationHandle.value.trim();
    if (formExactIntentMode.value !== 'collection' || handle === '') {
        return null;
    }
    return `/collections/${handle}`;
});

const formPreviewExamples = computed(() => {
    const alias = formAlias.value.trim() || 'alias';
    const canonical = formCanonical.value.trim() || 'Canonical';
    const path = formDestinationPath.value;
    if (!path) {
        return [];
    }
    return [
        { query: alias, path },
        { query: canonical, path },
        { query: alias.charAt(0).toUpperCase() + alias.slice(1).toLowerCase(), path },
        { query: `${alias} blade king`, path: '(normal Shopify search)' },
    ];
});

async function fetchRows(): Promise<void> {
    loading.value = true;
    errorMessage.value = null;
    try {
        const res = await api.get<{ data: AliasRow[]; publication: PublicationState }>(
            '/api/v1/storefront/search-aliases',
        );
        rows.value = res.data.data ?? [];
        publication.value = res.data.publication ?? null;
    } catch (err) {
        errorMessage.value = extractApiError(err);
    } finally {
        loading.value = false;
    }
}

async function saveForm(): Promise<void> {
    if (saving.value) {
        return;
    }
    saving.value = true;
    errorMessage.value = null;
    successMessage.value = null;
    const body = {
        alias: formAlias.value,
        canonical_query: formCanonical.value,
        destination_type:
            formExactIntentMode.value === 'collection' ? 'collection' : null,
        destination_value:
            formExactIntentMode.value === 'collection'
                ? formDestinationHandle.value.trim()
                : null,
        enabled: formEnabled.value,
        notes: formNotes.value.trim() === '' ? null : formNotes.value.trim(),
    };
    try {
        if (editing.value) {
            const res = await api.put<{ data: AliasRow }>(
                `/api/v1/storefront/search-aliases/${editing.value.id}`,
                body,
            );
            rows.value = rows.value.map((row) =>
                row.id === editing.value?.id ? res.data.data : row,
            );
            successMessage.value = 'Alias updated. Publish to push changes to the storefront.';
        } else {
            const res = await api.post<{ data: AliasRow }>(
                '/api/v1/storefront/search-aliases',
                body,
            );
            rows.value = [...rows.value, res.data.data].sort((a, b) =>
                a.alias.localeCompare(b.alias),
            );
            successMessage.value = 'Alias added. Publish to push changes to the storefront.';
        }
        showForm.value = false;
        resetForm();
        await fetchRows();
    } catch (err) {
        errorMessage.value = extractApiError(err);
    } finally {
        saving.value = false;
    }
}

async function toggleEnabled(row: AliasRow): Promise<void> {
    try {
        const res = await api.put<{ data: AliasRow }>(
            `/api/v1/storefront/search-aliases/${row.id}`,
            {
                alias: row.alias,
                canonical_query: row.canonical_query,
                destination_type: row.destination_type,
                destination_value: row.destination_value,
                enabled: !row.enabled,
                notes: row.notes,
            },
        );
        rows.value = rows.value.map((item) => (item.id === row.id ? res.data.data : item));
        await fetchRows();
    } catch (err) {
        errorMessage.value = extractApiError(err);
    }
}

async function deleteRow(row: AliasRow): Promise<void> {
    try {
        await api.delete(`/api/v1/storefront/search-aliases/${row.id}`);
        rows.value = rows.value.filter((item) => item.id !== row.id);
        successMessage.value = 'Alias deleted. Publish to update the storefront asset.';
        await fetchRows();
    } catch (err) {
        errorMessage.value = extractApiError(err);
    } finally {
        confirmDelete.value = null;
    }
}

async function publishAliases(): Promise<void> {
    if (publishing.value) {
        return;
    }
    publishing.value = true;
    errorMessage.value = null;
    successMessage.value = null;
    try {
        const res = await api.post<{ publication: PublicationState; payload: Record<string, string> }>(
            '/api/v1/storefront/search-aliases/publish',
        );
        publication.value = res.data.publication;
        successMessage.value = 'Published search aliases to the Shopify theme.';
    } catch (err) {
        errorMessage.value = extractApiError(err);
        await fetchRows();
    } finally {
        publishing.value = false;
    }
}

async function runPreview(): Promise<void> {
    previewLoading.value = true;
    try {
        const res = await api.post<{ data: PreviewResult }>(
            '/api/v1/storefront/search-aliases/preview',
            { query: previewQuery.value },
        );
        previewResult.value = res.data.data;
    } catch (err) {
        errorMessage.value = extractApiError(err);
    } finally {
        previewLoading.value = false;
    }
}

onMounted(() => {
    void fetchRows();
    void runPreview();
});
</script>

<template>
    <div class="space-y-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold text-slate-900">Search aliases</h1>
                <p class="mt-1 max-w-2xl text-sm text-slate-600">
                    Exact whole-query storefront search normalization. Aliases publish to a small
                    Shopify theme asset; the storefront normalizer is fail-open.
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                <button
                    type="button"
                    class="rounded-md bg-slate-900 px-3 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    @click="openCreate"
                >
                    Add alias
                </button>
                <button
                    type="button"
                    class="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-900 hover:bg-slate-50 disabled:opacity-50"
                    :disabled="publishing"
                    @click="publishAliases"
                >
                    {{ publishing ? 'Publishing…' : 'Publish' }}
                </button>
            </div>
        </div>

        <div
            v-if="publication"
            class="rounded-md border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-800"
        >
            <span class="font-medium">Publication:</span> {{ publicationLabel }}
            <span v-if="publication.published_at" class="text-slate-600">
                · Last published {{ publication.published_at }}
            </span>
            <p v-if="publication.last_publish_error" class="mt-1 text-rose-700">
                {{ publication.last_publish_error }}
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
            <h2 class="text-sm font-semibold text-slate-900">Preview / test</h2>
            <div class="mt-2 flex flex-wrap items-end gap-2">
                <label class="block text-sm text-slate-700">
                    Query
                    <input
                        v-model="previewQuery"
                        type="text"
                        class="mt-1 block w-64 rounded-md border border-slate-300 px-2 py-1.5 text-sm"
                    />
                </label>
                <button
                    type="button"
                    class="rounded-md border border-slate-300 px-3 py-1.5 text-sm hover:bg-slate-50"
                    :disabled="previewLoading"
                    @click="runPreview"
                >
                    Test
                </button>
            </div>
            <div v-if="previewResult" class="mt-3 space-y-1 font-mono text-sm text-slate-800">
                <p>Original: {{ previewResult.original }}</p>
                <p>Normalized: {{ previewResult.normalized }}</p>
                <p>
                    Matched alias:
                    {{
                        previewResult.matched_alias
                            ? `${previewResult.matched_alias} → ${previewResult.matched_canonical}`
                            : 'NONE'
                    }}
                </p>
                <p>
                    Exact destination:
                    {{ previewResult.exact_destination ?? 'NONE' }}
                </p>
            </div>
        </div>

        <div v-if="loading" class="text-sm text-slate-600">Loading…</div>
        <div v-else class="overflow-x-auto rounded-lg border border-slate-200">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-slate-600">
                    <tr>
                        <th class="px-3 py-2 font-medium">Alias</th>
                        <th class="px-3 py-2 font-medium">Canonical query</th>
                        <th class="px-3 py-2 font-medium">Exact destination</th>
                        <th class="px-3 py-2 font-medium">Enabled</th>
                        <th class="px-3 py-2 font-medium">Notes</th>
                        <th class="px-3 py-2 font-medium">Updated</th>
                        <th class="px-3 py-2 font-medium">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white">
                    <tr v-for="row in rows" :key="row.id">
                        <td class="px-3 py-2 font-mono">{{ row.alias }}</td>
                        <td class="px-3 py-2 font-mono">{{ row.canonical_query }}</td>
                        <td class="px-3 py-2 font-mono text-slate-700">
                            {{ row.destination_path ?? '—' }}
                        </td>
                        <td class="px-3 py-2">
                            <button
                                type="button"
                                class="rounded border px-2 py-0.5 text-xs"
                                :class="
                                    row.enabled
                                        ? 'border-emerald-300 bg-emerald-50 text-emerald-800'
                                        : 'border-slate-300 bg-slate-50 text-slate-600'
                                "
                                @click="toggleEnabled(row)"
                            >
                                {{ row.enabled ? 'Enabled' : 'Disabled' }}
                            </button>
                        </td>
                        <td class="max-w-xs truncate px-3 py-2 text-slate-600">
                            {{ row.notes || '—' }}
                        </td>
                        <td class="px-3 py-2 text-slate-600">{{ row.updated_at || '—' }}</td>
                        <td class="px-3 py-2">
                            <button
                                type="button"
                                class="mr-2 text-slate-900 underline"
                                @click="openEdit(row)"
                            >
                                Edit
                            </button>
                            <button
                                type="button"
                                class="text-rose-700 underline"
                                @click="confirmDelete = row"
                            >
                                Delete
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div
            v-if="showForm"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4"
            role="dialog"
            aria-modal="true"
        >
            <div class="w-full max-w-md rounded-lg bg-white p-4 shadow-lg">
                <h2 class="text-lg font-semibold text-slate-900">
                    {{ editing ? 'Edit alias' : 'Add alias' }}
                </h2>
                <div class="mt-3 space-y-3">
                    <label class="block text-sm">
                        Alias
                        <input
                            v-model="formAlias"
                            type="text"
                            class="mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5"
                        />
                    </label>
                    <label class="block text-sm">
                        Canonical query
                        <input
                            v-model="formCanonical"
                            type="text"
                            class="mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5"
                        />
                    </label>
                    <label class="flex items-center gap-2 text-sm">
                        <input v-model="formEnabled" type="checkbox" />
                        Enabled
                    </label>
                    <fieldset class="space-y-2 text-sm">
                        <legend class="font-medium text-slate-900">Exact-intent behavior</legend>
                        <label class="flex items-center gap-2">
                            <input v-model="formExactIntentMode" type="radio" value="search" />
                            Normal search
                        </label>
                        <label class="flex items-center gap-2">
                            <input v-model="formExactIntentMode" type="radio" value="collection" />
                            Route exact standalone query to collection
                        </label>
                        <label
                            v-if="formExactIntentMode === 'collection'"
                            class="block pt-1"
                        >
                            Collection handle
                            <input
                                v-model="formDestinationHandle"
                                type="text"
                                placeholder="snaa"
                                class="mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5 font-mono"
                            />
                        </label>
                        <p
                            v-if="formDestinationPath"
                            class="rounded-md border border-slate-200 bg-slate-50 px-2 py-1.5 font-mono text-xs text-slate-800"
                        >
                            Resolved destination: {{ formDestinationPath }}
                        </p>
                        <ul
                            v-if="formPreviewExamples.length"
                            class="list-inside list-disc text-xs text-slate-700"
                        >
                            <li v-for="(example, index) in formPreviewExamples" :key="index">
                                {{ example.query }} → {{ example.path }}
                            </li>
                        </ul>
                        <p
                            v-if="formExactIntentMode === 'collection'"
                            class="text-xs text-amber-800"
                        >
                            Exact routed searches will no longer appear as normal Shopify Search
                            &amp; Discovery search-result visits.
                        </p>
                    </fieldset>
                    <label class="block text-sm">
                        Notes
                        <textarea
                            v-model="formNotes"
                            rows="2"
                            class="mt-1 w-full rounded-md border border-slate-300 px-2 py-1.5"
                        />
                    </label>
                </div>
                <div class="mt-4 flex justify-end gap-2">
                    <button
                        type="button"
                        class="rounded-md border px-3 py-2 text-sm"
                        @click="
                            showForm = false;
                            resetForm();
                        "
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        class="rounded-md bg-slate-900 px-3 py-2 text-sm text-white disabled:opacity-50"
                        :disabled="
                            saving ||
                            formAlias.trim() === '' ||
                            formCanonical.trim() === '' ||
                            (formExactIntentMode === 'collection' &&
                                formDestinationHandle.trim() === '')
                        "
                        @click="saveForm"
                    >
                        {{ saving ? 'Saving…' : 'Save' }}
                    </button>
                </div>
            </div>
        </div>

        <ConfirmDialog
            v-if="confirmDelete"
            title="Delete search alias?"
            :message="`Remove alias “${confirmDelete.alias}”? Publish afterward to update the storefront.`"
            confirm-label="Delete"
            @cancel="confirmDelete = null"
            @confirm="deleteRow(confirmDelete)"
        />
    </div>
</template>
