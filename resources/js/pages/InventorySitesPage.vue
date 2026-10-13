<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { RouterLink, useRouter } from 'vue-router';
import ConfirmDialog from '../components/ui/ConfirmDialog.vue';
import { api } from '../lib/api';

const router = useRouter();

type SiteRow = {
    id: string;
    name: string;
    notes: string | null;
    counts: { lines: number; units: number };
};

type Paginated<T> = {
    data: T[];
    meta: {
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
    };
};

const loading = ref(false);
const error = ref<string | null>(null);
const rows = ref<SiteRow[]>([]);
const meta = ref<Paginated<SiteRow>['meta'] | null>(null);

const name = ref('');
const notes = ref('');
const creating = ref(false);
const createError = ref<string | null>(null);

const pendingDelete = ref<SiteRow | null>(null);
const deletingId = ref<string | null>(null);

const deleteConfirmMessage = computed(() => {
    const row = pendingDelete.value;
    if (!row) return '';

    return `Delete site “${row.name}” (${row.counts.units} units still there)? Hold will be reduced for those units. This cannot be undone.`;
});

async function load(): Promise<void> {
    loading.value = true;
    error.value = null;
    try {
        const res = await api.get<Paginated<SiteRow>>('/api/v1/inventory-sites', {
            params: { per_page: 50 },
        });
        rows.value = res.data.data;
        meta.value = res.data.meta;
    } catch {
        error.value = 'Failed to load sites.';
    } finally {
        loading.value = false;
    }
}

async function createSite(): Promise<void> {
    createError.value = null;
    const trimmedName = name.value.trim();
    if (trimmedName === '') {
        createError.value = 'Name is required.';
        return;
    }

    creating.value = true;
    try {
        const res = await api.post<{ data: SiteRow }>(
            '/api/v1/inventory-sites',
            {
                name: trimmedName,
                notes: notes.value.trim() === '' ? null : notes.value.trim(),
            },
            { validateStatus: () => true },
        );
        if (res.status !== 201) {
            const msg = (res.data as { message?: string })?.message;
            throw new Error(msg ?? `Create failed (HTTP ${res.status}).`);
        }
        name.value = '';
        notes.value = '';
        await router.push(`/inventory-sites/${res.data.data.id}`);
    } catch (e: unknown) {
        createError.value = e instanceof Error ? e.message : 'Failed to create site.';
    } finally {
        creating.value = false;
    }
}

function requestDelete(row: SiteRow): void {
    pendingDelete.value = row;
}

function cancelDelete(): void {
    if (deletingId.value !== null) return;
    pendingDelete.value = null;
}

async function confirmDelete(): Promise<void> {
    const row = pendingDelete.value;
    if (!row) return;
    deletingId.value = row.id;
    error.value = null;
    try {
        const res = await api.delete(`/api/v1/inventory-sites/${row.id}`, {
            validateStatus: () => true,
        });
        if (res.status !== 204 && res.status !== 200) {
            const msg = (res.data as { message?: string })?.message;
            throw new Error(msg ?? `Delete failed (HTTP ${res.status}).`);
        }
        await load();
    } catch (e: unknown) {
        error.value = e instanceof Error ? e.message : 'Failed to delete site.';
    } finally {
        deletingId.value = null;
        pendingDelete.value = null;
    }
}

onMounted(() => {
    void load();
});
</script>

<template>
    <div class="space-y-6">
        <div>
            <h1 class="text-xl font-semibold text-slate-900">Sites</h1>
            <p class="mt-1 text-sm text-slate-600">
                Track kits at places that are not a short walk from the floor (cafe, show, other
                building). Drop-off and return scans update qty at the site. Shopify sellable is
                available − site qty − additional hold.
            </p>
        </div>

        <section class="rounded-lg border border-slate-200 bg-white p-4 shadow-sm">
            <h2 class="text-sm font-semibold text-slate-900">Create a site</h2>
            <div class="mt-3 grid gap-3 md:grid-cols-2">
                <div>
                    <label class="text-xs font-medium text-slate-700">Name</label>
                    <input
                        v-model="name"
                        type="text"
                        class="mt-1 block w-full rounded-md border border-slate-200 px-3 py-2 text-sm"
                        placeholder="e.g. Kaizen Mange Cafe"
                        data-testid="inventory-site-name"
                    />
                </div>
                <div>
                    <label class="text-xs font-medium text-slate-700">Note (optional)</label>
                    <input
                        v-model="notes"
                        type="text"
                        class="mt-1 block w-full rounded-md border border-slate-200 px-3 py-2 text-sm"
                        placeholder="Optional"
                        data-testid="inventory-site-notes"
                    />
                </div>
            </div>
            <div class="mt-3 flex items-center gap-3">
                <button
                    type="button"
                    class="rounded-md bg-slate-900 px-3 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    :disabled="creating"
                    data-testid="inventory-site-create"
                    @click="createSite"
                >
                    {{ creating ? 'Creating…' : 'Create site' }}
                </button>
                <p v-if="createError" class="text-sm text-red-600">{{ createError }}</p>
            </div>
        </section>

        <p v-if="error" class="text-sm text-red-600">{{ error }}</p>
        <p v-if="loading" class="text-sm text-slate-500">Loading…</p>

        <div
            class="max-h-[70vh] overflow-auto rounded-lg border border-slate-200 bg-white shadow-sm"
            data-testid="inventory-sites-table-scroll"
        >
            <table class="min-w-full text-left text-sm" data-testid="inventory-sites-table">
                <thead
                    class="sticky top-0 z-20 bg-white text-slate-600 shadow-sm"
                    data-testid="inventory-sites-table-header"
                >
                    <tr>
                        <th class="px-3 py-2">Site</th>
                        <th class="px-3 py-2 text-right">Products</th>
                        <th class="px-3 py-2 text-right">Units there</th>
                        <th class="px-3 py-2">Note</th>
                        <th class="px-3 py-2 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-if="!loading && rows.length === 0">
                        <td colspan="5" class="px-3 py-6 text-center text-slate-500">
                            No sites yet.
                        </td>
                    </tr>
                    <tr
                        v-for="row in rows"
                        :key="row.id"
                        class="border-t border-slate-200 hover:bg-slate-50"
                    >
                        <td class="px-3 py-2">
                            <RouterLink
                                class="font-medium text-slate-900 underline underline-offset-2"
                                :to="`/inventory-sites/${row.id}`"
                            >
                                {{ row.name }}
                            </RouterLink>
                        </td>
                        <td class="px-3 py-2 text-right tabular-nums">{{ row.counts.lines }}</td>
                        <td class="px-3 py-2 text-right tabular-nums">{{ row.counts.units }}</td>
                        <td class="px-3 py-2 text-slate-600">{{ row.notes ?? '' }}</td>
                        <td class="px-3 py-2 text-right">
                            <button
                                type="button"
                                class="text-sm text-red-700 hover:underline disabled:opacity-50"
                                :disabled="deletingId === row.id"
                                @click="requestDelete(row)"
                            >
                                Delete
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p v-if="meta" class="text-xs text-slate-500">
            Showing page {{ meta.current_page }} of {{ meta.last_page }} ({{ meta.total }} total)
        </p>

        <ConfirmDialog
            :open="pendingDelete !== null"
            title="Delete site?"
            :message="deleteConfirmMessage"
            confirm-text="Delete"
            cancel-text="Cancel"
            variant="danger"
            :busy="deletingId !== null"
            @cancel="cancelDelete"
            @confirm="confirmDelete"
        />
    </div>
</template>
