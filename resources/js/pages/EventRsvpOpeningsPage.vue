<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { RouterLink } from 'vue-router';
import ConfirmDialog from '../components/ui/ConfirmDialog.vue';
import SortableColumnHeader from '../components/ui/SortableColumnHeader.vue';
import { useClientTableSort } from '../composables/useClientTableSort';
import { api, extractApiError } from '../lib/api';
import {
    bookingModeLabel,
    eventRsvpTimezoneLabel,
    formatEventRsvpDate,
    openingHoursLabel,
} from '../lib/eventRsvp';
import type { EventRsvpOpening } from '../types/eventRsvp';

type OpeningSortKey =
    | 'title'
    | 'event_date'
    | 'starts_at'
    | 'booking_mode'
    | 'accept_new_bookings'
    | 'changes_locked'
    | 'confirmed_reservations_count';

const rows = ref<EventRsvpOpening[]>([]);
const openingSort = useClientTableSort<OpeningSortKey>('event_date', 'asc');
const loading = ref(false);
const errorMessage = ref<string | null>(null);
const deleteTarget = ref<EventRsvpOpening | null>(null);
const deleting = ref(false);
const timezone = ref('America/Toronto');

const sortedRows = computed(() =>
    openingSort.sortItems(rows.value, (row, column) => {
        switch (column) {
            case 'title':
                return row.title;
            case 'event_date':
                return row.event_date;
            case 'starts_at':
                return row.starts_at;
            case 'booking_mode':
                return bookingModeLabel(row.booking_mode);
            case 'accept_new_bookings':
                return row.accept_new_bookings;
            case 'changes_locked':
                return row.changes_locked;
            case 'confirmed_reservations_count':
                return row.confirmed_reservations_count;
            default:
                return row.event_date;
        }
    }),
);

async function load(): Promise<void> {
    loading.value = true;
    errorMessage.value = null;
    try {
        const { data } = await api.get<{ data: EventRsvpOpening[] }>('/api/v1/event-rsvp/openings');
        rows.value = data.data ?? [];
        if (rows.value[0]?.timezone) {
            timezone.value = rows.value[0].timezone;
        }
    } catch (err) {
        errorMessage.value = extractApiError(err);
    } finally {
        loading.value = false;
    }
}

async function confirmDelete(): Promise<void> {
    if (!deleteTarget.value) {
        return;
    }
    deleting.value = true;
    errorMessage.value = null;
    try {
        await api.delete(`/api/v1/event-rsvp/openings/${deleteTarget.value.id}`);
        deleteTarget.value = null;
        await load();
    } catch (err) {
        errorMessage.value = extractApiError(err);
    } finally {
        deleting.value = false;
    }
}

onMounted(() => {
    void load();
});
</script>

<template>
    <section class="space-y-4">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight text-slate-900">
                    Table space RSVP — Openings
                </h1>
                <p class="mt-1 text-sm text-slate-600">
                    Create bookable table space days for the storefront.
                    <RouterLink class="underline" to="/event-rsvp/defaults">Defaults</RouterLink>
                </p>
                <p class="mt-1 text-xs text-slate-500">
                    All times: {{ eventRsvpTimezoneLabel(timezone) }}
                </p>
            </div>
            <RouterLink
                to="/event-rsvp/openings/new"
                class="inline-flex h-9 items-center rounded-md bg-slate-900 px-3 text-sm font-medium text-white hover:bg-slate-800"
            >
                New opening
            </RouterLink>
        </div>

        <p v-if="errorMessage" class="text-sm text-red-700">{{ errorMessage }}</p>

        <div class="hidden overflow-x-auto rounded-lg border border-slate-200 bg-white md:block">
            <table class="min-w-full text-left text-sm">
                <thead class="border-b border-slate-200 bg-slate-50">
                    <tr>
                        <SortableColumnHeader
                            label="Title"
                            :indicator="openingSort.sortIndicator('title')"
                            :active="openingSort.sortBy.value === 'title'"
                            @sort="openingSort.toggleSort('title')"
                        />
                        <SortableColumnHeader
                            label="Date"
                            :indicator="openingSort.sortIndicator('event_date')"
                            :active="openingSort.sortBy.value === 'event_date'"
                            @sort="openingSort.toggleSort('event_date')"
                        />
                        <SortableColumnHeader
                            label="Hours"
                            :indicator="openingSort.sortIndicator('starts_at')"
                            :active="openingSort.sortBy.value === 'starts_at'"
                            @sort="openingSort.toggleSort('starts_at')"
                        />
                        <SortableColumnHeader
                            label="Mode"
                            :indicator="openingSort.sortIndicator('booking_mode')"
                            :active="openingSort.sortBy.value === 'booking_mode'"
                            @sort="openingSort.toggleSort('booking_mode')"
                        />
                        <SortableColumnHeader
                            label="Accepting"
                            :indicator="openingSort.sortIndicator('accept_new_bookings')"
                            :active="openingSort.sortBy.value === 'accept_new_bookings'"
                            @sort="openingSort.toggleSort('accept_new_bookings')"
                        />
                        <SortableColumnHeader
                            label="Reservations"
                            :indicator="openingSort.sortIndicator('confirmed_reservations_count')"
                            :active="openingSort.sortBy.value === 'confirmed_reservations_count'"
                            @sort="openingSort.toggleSort('confirmed_reservations_count')"
                        />
                        <SortableColumnHeader
                            label="Customer lock"
                            :indicator="openingSort.sortIndicator('changes_locked')"
                            :active="openingSort.sortBy.value === 'changes_locked'"
                            @sort="openingSort.toggleSort('changes_locked')"
                        />
                        <th class="px-3 py-2" aria-label="Actions" />
                    </tr>
                </thead>
                <tbody>
                    <tr v-if="loading">
                        <td colspan="8" class="px-3 py-4 text-slate-500">Loading…</td>
                    </tr>
                    <tr v-else-if="sortedRows.length === 0">
                        <td colspan="8" class="px-3 py-4 text-slate-500">No openings yet.</td>
                    </tr>
                    <tr
                        v-for="row in sortedRows"
                        v-else
                        :key="row.id"
                        class="border-t border-slate-100 hover:bg-slate-50"
                    >
                        <td class="px-3 py-2">
                            <RouterLink
                                class="font-medium text-slate-900 underline"
                                :to="`/event-rsvp/openings/${row.id}`"
                            >
                                {{ row.title }}
                            </RouterLink>
                        </td>
                        <td class="px-3 py-2 text-slate-700">
                            {{ formatEventRsvpDate(row.event_date) }}
                        </td>
                        <td class="px-3 py-2 text-slate-700">{{ openingHoursLabel(row) }}</td>
                        <td class="px-3 py-2">
                            <span
                                class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-800"
                            >
                                {{ bookingModeLabel(row.booking_mode) }}
                            </span>
                        </td>
                        <td class="px-3 py-2">
                            {{ row.accept_new_bookings ? 'On' : 'Off' }}
                        </td>
                        <td class="px-3 py-2 text-slate-700 tabular-nums">
                            {{ row.confirmed_reservations_count ?? 0 }} ({{
                                row.confirmed_seats_reserved ?? 0
                            }})
                        </td>
                        <td class="px-3 py-2">
                            <span
                                v-if="row.changes_locked"
                                class="rounded-full bg-amber-50 px-2 py-0.5 text-xs text-amber-900"
                            >
                                Locked
                            </span>
                            <span v-else class="text-slate-400">—</span>
                        </td>
                        <td class="px-3 py-2 text-right">
                            <RouterLink
                                class="mr-2 text-slate-600 underline"
                                :to="`/event-rsvp/openings/${row.id}/edit`"
                            >
                                Edit
                            </RouterLink>
                            <button
                                type="button"
                                class="text-rose-600 underline"
                                @click="deleteTarget = row"
                            >
                                Delete
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="space-y-3 md:hidden">
            <p v-if="loading" class="text-sm text-slate-500">Loading…</p>
            <p v-else-if="sortedRows.length === 0" class="text-sm text-slate-500">
                No openings yet.
            </p>
            <article
                v-for="row in sortedRows"
                v-else
                :key="row.id"
                class="rounded-lg border border-slate-200 bg-white p-3 shadow-sm"
            >
                <RouterLink
                    class="text-base font-semibold text-slate-900 underline"
                    :to="`/event-rsvp/openings/${row.id}`"
                >
                    {{ row.title }}
                </RouterLink>
                <p class="mt-1 text-sm text-slate-600">{{ formatEventRsvpDate(row.event_date) }}</p>
                <p class="text-sm text-slate-600">{{ openingHoursLabel(row) }}</p>
                <p class="mt-1 text-sm text-slate-700 tabular-nums">
                    {{ row.confirmed_reservations_count ?? 0 }} ({{
                        row.confirmed_seats_reserved ?? 0
                    }})
                    reservation{{ (row.confirmed_reservations_count ?? 0) === 1 ? '' : 's' }}
                </p>
                <div class="mt-2 flex flex-wrap gap-2 text-xs">
                    <span class="rounded-full bg-slate-100 px-2 py-0.5">{{
                        bookingModeLabel(row.booking_mode)
                    }}</span>
                    <span class="rounded-full bg-slate-100 px-2 py-0.5">
                        {{ row.accept_new_bookings ? 'Accepting' : 'Not accepting' }}
                    </span>
                    <span
                        v-if="row.changes_locked"
                        class="rounded-full bg-amber-50 px-2 py-0.5 text-amber-900"
                    >
                        Customer lock
                    </span>
                </div>
                <div class="mt-3 flex gap-3 text-sm">
                    <RouterLink class="underline" :to="`/event-rsvp/openings/${row.id}/edit`"
                        >Edit</RouterLink
                    >
                    <button
                        type="button"
                        class="text-rose-600 underline"
                        @click="deleteTarget = row"
                    >
                        Delete
                    </button>
                </div>
            </article>
        </div>

        <ConfirmDialog
            :open="deleteTarget !== null"
            title="Delete opening"
            :message="
                deleteTarget
                    ? `Delete “${deleteTarget.title}” and all reservations for this opening?`
                    : ''
            "
            confirm-text="Delete"
            variant="danger"
            :busy="deleting"
            @confirm="confirmDelete"
            @cancel="deleteTarget = null"
        />
    </section>
</template>
