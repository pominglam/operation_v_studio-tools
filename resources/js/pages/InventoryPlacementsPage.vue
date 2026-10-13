<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { RouterLink, useRouter } from 'vue-router';
import ConfirmDialog from '../components/ui/ConfirmDialog.vue';
import { api } from '../lib/api';
import { formatLocalDate } from '../lib/datetime';

const router = useRouter();

type PlacementRow = {
    id: string;
    place: string;
    placed_at: string | null;
    notes: string | null;
    status: string;
    closed_at: string | null;
    created_at: string | null;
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
const rows = ref<PlacementRow[]>([]);
const meta = ref<Paginated<PlacementRow>['meta'] | null>(null);

const place = ref('');
const placedAtLocal = ref('');
const notes = ref('');
const creating = ref(false);
const createError = ref<string | null>(null);

const pendingDelete = ref<PlacementRow | null>(null);
const deletingId = ref<string | null>(null);

const deleteConfirmMessage = computed(() => {
    const row = pendingDelete.value;
    if (!row) return '';

    return `Delete hold event “${row.place}” (${row.counts.units} units still out)? Hold will be reduced for those units. This cannot be undone.`;
});

function defaultPlacedAtLocal(): string {
    const now = new Date();
    const pad = (n: number): string => String(n).padStart(2, '0');

    return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`;
}

async function load(): Promise<void> {
    loading.value = true;
    error.value = null;
    try {
        const res = await api.get<Paginated<PlacementRow>>('/api/v1/inventory-placements', {
            params: { per_page: 50 },
        });
        rows.value = res.data.data;
        meta.value = res.data.meta;
    } catch {
        error.value = 'Failed to load hold events.';
    } finally {
        loading.value = false;
    }
}

async function createPlacement(): Promise<void> {
    createError.value = null;
    const trimmedPlace = place.value.trim();
    if (trimmedPlace === '') {
        createError.value = 'Place is required.';
        return;
    }
    if (placedAtLocal.value.trim() === '') {
        createError.value = 'When is required.';
        return;
    }

    creating.value = true;
    try {
        const res = await api.post<{ data: PlacementRow }>(
            '/api/v1/inventory-placements',
            {
                place: trimmedPlace,
                placed_at: placedAtLocal.value.trim(),
                notes: notes.value.trim() === '' ? null : notes.value.trim(),
            },
            { validateStatus: () => true },
        );
        if (res.status !== 201) {
            const msg = (res.data as { message?: string })?.message;
            throw new Error(msg ?? `Create failed (HTTP ${res.status}).`);
        }
        place.value = '';
        notes.value = '';
        placedAtLocal.value = defaultPlacedAtLocal();
        await router.push(`/inventory-placements/${res.data.data.id}`);
    } catch (e: unknown) {
        createError.value = e instanceof Error ? e.message : 'Failed to create hold event.';
    } finally {
        creating.value = false;
    }
}

function requestDelete(row: PlacementRow): void {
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
        const res = await api.delete(`/api/v1/inventory-placements/${row.id}`, {
            validateStatus: () => true,
        });
        if (res.status !== 200) {
            const msg = (res.data as { message?: string })?.message;
            throw new Error(msg ?? `Delete failed (HTTP ${res.status}).`);
        }
        await load();
    } catch (e: unknown) {
        error.value = e instanceof Error ? e.message : 'Failed to delete hold event.';
    } finally {
        deletingId.value = null;
        pendingDelete.value = null;
    }
}

onMounted(() => {
    placedAtLocal.value = defaultPlacedAtLocal();
    void load();
});
</script>

<template>
    <div class="space-y-6">
        <div>
            <h1 class="text-xl font-semibold text-slate-900">Hold events</h1>
            <p class="mt-1 text-sm text-slate-600">
                Hold kits at a place (cafe, event) without changing Available. Apply a drop-off
                scan, then a return scan later. Sync Shopify pulls then pushes sellable (available −
                hold).
            </p>
        </div>

        <section class="rounded-lg border border-slate-200 bg-white p-4 shadow-sm">
            <h2 class="text-sm font-semibold text-slate-900">Create a hold event</h2>
            <div class="mt-3 grid gap-3 md:grid-cols-3">
                <div>
                    <label class="text-xs font-medium text-slate-700">Place</label>
                    <input
                        v-model="place"
                        type="text"
                        class="mt-1 block w-full rounded-md border border-slate-200 px-3 py-2 text-sm"
                        placeholder="e.g. Cafe"
                        data-testid="inventory-placement-place"
                    />
                </div>
                <div>
                    <label class="text-xs font-medium text-slate-700">When</label>
                    <input
                        v-model="placedAtLocal"
                        type="date"
                        class="mt-1 block w-full rounded-md border border-slate-200 px-3 py-2 text-sm"
                        data-testid="inventory-placement-placed-at"
                    />
                </div>
                <div>
                    <label class="text-xs font-medium text-slate-700">Note (optional)</label>
                    <input
                        v-model="notes"
                        type="text"
                        class="mt-1 block w-full rounded-md border border-slate-200 px-3 py-2 text-sm"
                        placeholder="Optional"
                        data-testid="inventory-placement-notes"
                    />
                </div>
            </div>
            <div class="mt-3 flex items-center gap-3">
                <button
                    type="button"
                    class="rounded-md bg-slate-900 px-3 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    :disabled="creating"
                    data-testid="inventory-placement-create"
                    @click="createPlacement"
                >
                    {{ creating ? 'Creating…' : 'Create hold event' }}
                </button>
                <p v-if="createError" class="text-sm text-red-600">{{ createError }}</p>
            </div>
        </section>

        <p v-if="error" class="text-sm text-red-600">{{ error }}</p>
        <p v-if="loading" class="text-sm text-slate-500">Loading…</p>

        <div
            class="max-h-[70vh] overflow-auto rounded-lg border border-slate-200 bg-white shadow-sm"
            data-testid="inventory-placements-table-scroll"
        >
            <table class="min-w-full text-left text-sm" data-testid="inventory-placements-table">
                <thead
                    class="sticky top-0 z-20 bg-white text-slate-600 shadow-sm"
                    data-testid="inventory-placements-table-header"
                >
                    <tr>
                        <th class="px-3 py-2">Place</th>
                        <th class="px-3 py-2">When</th>
                        <th class="px-3 py-2">Status</th>
                        <th class="px-3 py-2 text-right">Lines</th>
                        <th class="px-3 py-2 text-right">Units</th>
                        <th class="px-3 py-2">Note</th>
                        <th class="px-3 py-2 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-if="!loading && rows.length === 0">
                        <td colspan="7" class="px-3 py-6 text-center text-slate-500">
                            No hold events yet.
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
                                :to="`/inventory-placements/${row.id}`"
                            >
                                {{ row.place }}
                            </RouterLink>
                        </td>
                        <td class="px-3 py-2 text-slate-700">
                            {{ row.placed_at ? formatLocalDate(row.placed_at) : '—' }}
                        </td>
                        <td class="px-3 py-2">
                            <span
                                class="rounded-full px-2 py-0.5 text-xs font-medium"
                                :class="
                                    row.status === 'open'
                                        ? 'bg-emerald-100 text-emerald-800'
                                        : 'bg-slate-100 text-slate-700'
                                "
                            >
                                {{ row.status }}
                            </span>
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
            title="Delete hold event?"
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
