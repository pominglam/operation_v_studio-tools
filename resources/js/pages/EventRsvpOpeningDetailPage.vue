<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { RouterLink, useRoute } from 'vue-router';
import EventRsvpApproveWaitlistDialog from '../components/eventRsvp/EventRsvpApproveWaitlistDialog.vue';
import EventRsvpEditReservationDialog from '../components/eventRsvp/EventRsvpEditReservationDialog.vue';
import EventRsvpDayCalendar from '../components/eventRsvp/EventRsvpDayCalendar.vue';
import ConfirmDialog from '../components/ui/ConfirmDialog.vue';
import SortableColumnHeader from '../components/ui/SortableColumnHeader.vue';
import { useClientTableSort } from '../composables/useClientTableSort';
import { api, extractApiError } from '../lib/api';
import {
    bookingModeLabel,
    eventRsvpTimezoneLabel,
    formatEventRsvpDate,
    formatEventRsvpDateTime,
    formatEventRsvpTimeRange,
    isReservationActive,
    openingHoursLabel,
    reservationStatusLabel,
} from '../lib/eventRsvp';
import type {
    EventRsvpOpening,
    EventRsvpReservation,
    EventRsvpWaitlistEntry,
} from '../types/eventRsvp';

type ReservationSortKey =
    | 'created_at'
    | 'event_date'
    | 'starts_at'
    | 'party_size'
    | 'customer_display_name'
    | 'customer_email'
    | 'staff_notes'
    | 'status';

type WaitlistSortKey =
    'party_size' | 'customer_display_name' | 'customer_email' | 'preferred_starts_at' | 'status';

const route = useRoute();
const reservationSort = useClientTableSort<ReservationSortKey>('starts_at', 'asc');
const waitlistSort = useClientTableSort<WaitlistSortKey>('preferred_starts_at', 'asc');
const openingId = computed(() => String(route.params.id ?? ''));

const tab = ref<'reservations' | 'waitlist'>('reservations');
const reservationsView = ref<'list' | 'day'>('day');
const opening = ref<EventRsvpOpening | null>(null);
const reservations = ref<EventRsvpReservation[]>([]);
const waitlist = ref<EventRsvpWaitlistEntry[]>([]);
const loading = ref(false);
const errorMessage = ref<string | null>(null);
const successMessage = ref<string | null>(null);

/** Default All so cancelled bookings stay visible as a backend trace (not only Confirmed). */
const reservationFilter = ref<'all' | 'confirmed' | 'cancelled'>('all');
const waitlistPendingOnly = ref(true);

const cancelTarget = ref<EventRsvpReservation | null>(null);
const cancelling = ref(false);
const editTarget = ref<EventRsvpReservation | null>(null);
const editOpen = ref(false);
const rejectTarget = ref<EventRsvpWaitlistEntry | null>(null);
const rejecting = ref(false);
const approveTarget = ref<EventRsvpWaitlistEntry | null>(null);
const approveOpen = ref(false);

const filteredReservations = computed(() => {
    const rows = reservations.value;
    if (reservationFilter.value === 'all') {
        return rows;
    }
    if (reservationFilter.value === 'confirmed') {
        return rows.filter((r) => isReservationActive(r.status));
    }
    return rows.filter((r) => !isReservationActive(r.status));
});

function reservationEventDate(row: EventRsvpReservation): string {
    return row.event_date ?? row.starts_at.slice(0, 10);
}

const sortedFilteredReservations = computed(() =>
    reservationSort.sortItems(filteredReservations.value, (row, column) => {
        switch (column) {
            case 'created_at':
                return row.created_at ?? '';
            case 'event_date':
                return reservationEventDate(row);
            case 'starts_at':
                return row.starts_at;
            case 'party_size':
                return row.party_size;
            case 'customer_display_name':
                return row.customer_display_name ?? '';
            case 'customer_email':
                return row.customer_email ?? '';
            case 'staff_notes':
                return row.staff_notes ?? '';
            case 'status':
                return reservationStatusLabel(row.status);
            default:
                return row.starts_at;
        }
    }),
);

const filteredWaitlist = computed(() => {
    if (!waitlistPendingOnly.value) {
        return waitlist.value;
    }
    return waitlist.value.filter((w) => w.status === 'pending');
});

const sortedFilteredWaitlist = computed(() =>
    waitlistSort.sortItems(filteredWaitlist.value, (row, column) => {
        switch (column) {
            case 'party_size':
                return row.party_size;
            case 'customer_display_name':
                return row.customer_display_name ?? '';
            case 'customer_email':
                return row.customer_email;
            case 'preferred_starts_at':
                return row.preferred_starts_at ?? '';
            case 'status':
                return row.status;
            default:
                return row.customer_email;
        }
    }),
);

const pendingWaitlistCount = computed(
    () => waitlist.value.filter((w) => w.status === 'pending').length,
);

async function loadOpening(): Promise<void> {
    const { data } = await api.get<{ data: EventRsvpOpening }>(
        `/api/v1/event-rsvp/openings/${openingId.value}`,
    );
    opening.value = data.data;
}

async function loadReservations(): Promise<void> {
    const { data } = await api.get<{ data: EventRsvpReservation[] }>(
        `/api/v1/event-rsvp/openings/${openingId.value}/reservations`,
    );
    reservations.value = data.data ?? [];
}

async function loadWaitlist(): Promise<void> {
    const { data } = await api.get<{ data: EventRsvpWaitlistEntry[] }>(
        `/api/v1/event-rsvp/openings/${openingId.value}/waitlist`,
    );
    waitlist.value = data.data ?? [];
}

async function loadAll(): Promise<void> {
    loading.value = true;
    errorMessage.value = null;
    try {
        await loadOpening();
        await Promise.all([loadReservations(), loadWaitlist()]);
    } catch (err) {
        errorMessage.value = extractApiError(err);
    } finally {
        loading.value = false;
    }
}

function openEditReservation(row: EventRsvpReservation): void {
    editTarget.value = row;
    editOpen.value = true;
}

async function onReservationEdited(): Promise<void> {
    successMessage.value = 'Reservation updated.';
    await loadReservations();
}

async function staffCancelReservation(): Promise<void> {
    if (!cancelTarget.value) {
        return;
    }
    cancelling.value = true;
    errorMessage.value = null;
    successMessage.value = null;
    try {
        await api.post(`/api/v1/event-rsvp/reservations/${cancelTarget.value.id}/staff-cancel`);
        cancelTarget.value = null;
        successMessage.value = 'Reservation cancelled.';
        // Keep cancelled rows in view (status = Cancelled / Staff cancelled).
        if (reservationFilter.value === 'confirmed') {
            reservationFilter.value = 'all';
        }
        await loadReservations();
    } catch (err) {
        errorMessage.value = extractApiError(err);
    } finally {
        cancelling.value = false;
    }
}

async function rejectWaitlist(): Promise<void> {
    if (!rejectTarget.value) {
        return;
    }
    rejecting.value = true;
    errorMessage.value = null;
    try {
        await api.post(`/api/v1/event-rsvp/waitlist/${rejectTarget.value.id}/reject`);
        rejectTarget.value = null;
        successMessage.value = 'Waitlist entry rejected.';
        await loadWaitlist();
    } catch (err) {
        errorMessage.value = extractApiError(err);
    } finally {
        rejecting.value = false;
    }
}

function openApprove(entry: EventRsvpWaitlistEntry): void {
    approveTarget.value = entry;
    approveOpen.value = true;
}

async function onApprovedWaitlist(): Promise<void> {
    successMessage.value = 'Waitlist approved; customer emailed.';
    await Promise.all([loadReservations(), loadWaitlist()]);
}

onMounted(() => {
    void loadAll();
});
</script>

<template>
    <section class="space-y-4">
        <div>
            <RouterLink class="text-sm text-slate-600 underline" to="/event-rsvp/openings">
                ← Openings
            </RouterLink>
            <div v-if="opening" class="mt-2 flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight text-slate-900">
                        {{ opening.title }}
                    </h1>
                    <p class="mt-1 text-sm text-slate-600">
                        {{ formatEventRsvpDate(opening.event_date) }} ·
                        {{ openingHoursLabel(opening) }} ·
                        {{ bookingModeLabel(opening.booking_mode) }} ·
                        {{ opening.accept_new_bookings ? 'Accepting bookings' : 'Not accepting' }} ·
                        {{ opening.seat_capacity }} online seats<span
                            v-if="opening.walk_in_seats !== null"
                        >
                            · {{ opening.walk_in_seats }} walk-in held</span
                        >
                    </p>
                    <p class="mt-1 text-xs text-slate-500">
                        All times: {{ eventRsvpTimezoneLabel(opening.timezone) }}
                    </p>
                    <p v-if="opening.changes_locked" class="mt-2 text-sm text-amber-800">
                        Customer online changes locked for this date.
                    </p>
                </div>
                <RouterLink
                    class="inline-flex h-9 items-center rounded-md border border-slate-200 px-3 text-sm font-medium text-slate-900 hover:bg-slate-50"
                    :to="`/event-rsvp/openings/${opening.id}/edit`"
                >
                    Edit opening
                </RouterLink>
            </div>
            <p v-else-if="loading" class="mt-2 text-sm text-slate-500">Loading…</p>
        </div>

        <p v-if="errorMessage" class="text-sm text-red-700">{{ errorMessage }}</p>
        <p v-if="successMessage" class="text-sm text-emerald-700">{{ successMessage }}</p>

        <div class="flex gap-2 border-b border-slate-200 text-sm">
            <button
                type="button"
                class="border-b-2 px-3 py-2 font-medium"
                :class="
                    tab === 'reservations'
                        ? 'border-slate-900 text-slate-900'
                        : 'border-transparent text-slate-500'
                "
                @click="tab = 'reservations'"
            >
                Reservations ({{ reservations.length }})
            </button>
            <button
                type="button"
                class="border-b-2 px-3 py-2 font-medium"
                :class="
                    tab === 'waitlist'
                        ? 'border-slate-900 text-slate-900'
                        : 'border-transparent text-slate-500'
                "
                @click="tab = 'waitlist'"
            >
                Waitlist ({{ pendingWaitlistCount }} pending)
            </button>
        </div>

        <div v-show="tab === 'reservations'" class="space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div
                    class="inline-flex rounded-md border border-slate-200 bg-white p-0.5 text-sm"
                    role="group"
                    aria-label="Reservations view"
                >
                    <button
                        type="button"
                        class="rounded px-3 py-1.5 font-medium"
                        :class="
                            reservationsView === 'day'
                                ? 'bg-slate-900 text-white'
                                : 'text-slate-600 hover:bg-slate-50'
                        "
                        @click="reservationsView = 'day'"
                    >
                        Day
                    </button>
                    <button
                        type="button"
                        class="rounded px-3 py-1.5 font-medium"
                        :class="
                            reservationsView === 'list'
                                ? 'bg-slate-900 text-white'
                                : 'text-slate-600 hover:bg-slate-50'
                        "
                        @click="reservationsView = 'list'"
                    >
                        List
                    </button>
                </div>

                <label
                    v-if="reservationsView === 'list'"
                    class="flex flex-wrap items-center gap-2 text-sm"
                >
                    <span class="text-slate-600">Show</span>
                    <select
                        v-model="reservationFilter"
                        class="rounded-md border border-slate-200 px-2 py-1"
                    >
                        <option value="all">All (incl. cancelled)</option>
                        <option value="confirmed">Confirmed only</option>
                        <option value="cancelled">Cancelled only</option>
                    </select>
                </label>
            </div>

            <EventRsvpDayCalendar
                v-if="opening && reservationsView === 'day'"
                :opening="opening"
                :reservations="reservations"
                @cancel="cancelTarget = $event"
                @edit="openEditReservation"
            />

            <div
                v-show="reservationsView === 'list'"
                class="hidden overflow-x-auto rounded-lg border border-slate-200 bg-white md:block"
            >
                <table class="min-w-full text-left text-sm">
                    <thead class="border-b border-slate-200 bg-slate-50">
                        <tr>
                            <SortableColumnHeader
                                label="Reserved on"
                                :indicator="reservationSort.sortIndicator('created_at')"
                                :active="reservationSort.sortBy.value === 'created_at'"
                                @sort="reservationSort.toggleSort('created_at')"
                            />
                            <SortableColumnHeader
                                label="Date"
                                :indicator="reservationSort.sortIndicator('event_date')"
                                :active="reservationSort.sortBy.value === 'event_date'"
                                @sort="reservationSort.toggleSort('event_date')"
                            />
                            <SortableColumnHeader
                                label="Timeslot"
                                :indicator="reservationSort.sortIndicator('starts_at')"
                                :active="reservationSort.sortBy.value === 'starts_at'"
                                @sort="reservationSort.toggleSort('starts_at')"
                            />
                            <SortableColumnHeader
                                label="Party"
                                :indicator="reservationSort.sortIndicator('party_size')"
                                :active="reservationSort.sortBy.value === 'party_size'"
                                @sort="reservationSort.toggleSort('party_size')"
                            />
                            <SortableColumnHeader
                                label="Reservation for"
                                :indicator="reservationSort.sortIndicator('customer_display_name')"
                                :active="reservationSort.sortBy.value === 'customer_display_name'"
                                @sort="reservationSort.toggleSort('customer_display_name')"
                            />
                            <SortableColumnHeader
                                label="Email"
                                :indicator="reservationSort.sortIndicator('customer_email')"
                                :active="reservationSort.sortBy.value === 'customer_email'"
                                @sort="reservationSort.toggleSort('customer_email')"
                            />
                            <SortableColumnHeader
                                label="Note"
                                :indicator="reservationSort.sortIndicator('staff_notes')"
                                :active="reservationSort.sortBy.value === 'staff_notes'"
                                @sort="reservationSort.toggleSort('staff_notes')"
                            />
                            <SortableColumnHeader
                                label="Status"
                                :indicator="reservationSort.sortIndicator('status')"
                                :active="reservationSort.sortBy.value === 'status'"
                                @sort="reservationSort.toggleSort('status')"
                            />
                            <th class="px-3 py-2" aria-label="Actions" />
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-if="sortedFilteredReservations.length === 0">
                            <td colspan="9" class="px-3 py-4 text-slate-500">No reservations.</td>
                        </tr>
                        <tr
                            v-for="row in sortedFilteredReservations"
                            v-else
                            :key="row.id"
                            class="border-t border-slate-100"
                            :class="
                                isReservationActive(row.status) ? '' : 'bg-slate-50 text-slate-500'
                            "
                        >
                            <td class="px-3 py-2 whitespace-nowrap text-xs text-slate-600">
                                {{ formatEventRsvpDateTime(row.created_at) }}
                            </td>
                            <td class="px-3 py-2 whitespace-nowrap">
                                {{ formatEventRsvpDate(reservationEventDate(row)) }}
                            </td>
                            <td class="px-3 py-2 whitespace-nowrap">
                                {{ formatEventRsvpTimeRange(row.starts_at, row.ends_at) }}
                            </td>
                            <td class="px-3 py-2">{{ row.party_size }}</td>
                            <td class="px-3 py-2">{{ row.customer_display_name ?? '—' }}</td>
                            <td class="px-3 py-2">{{ row.customer_email ?? '—' }}</td>
                            <td class="max-w-[14rem] px-3 py-2 text-xs text-slate-700">
                                <span v-if="row.staff_notes" class="line-clamp-2" :title="row.staff_notes">
                                    {{ row.staff_notes }}
                                </span>
                                <span v-else class="text-slate-400">—</span>
                            </td>
                            <td class="px-3 py-2">
                                <span
                                    class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium"
                                    :class="
                                        isReservationActive(row.status)
                                            ? 'bg-emerald-50 text-emerald-800'
                                            : 'bg-slate-200 text-slate-700'
                                    "
                                >
                                    {{ reservationStatusLabel(row.status) }}
                                </span>
                                <span
                                    v-if="row.cancelled_at && !isReservationActive(row.status)"
                                    class="mt-1 block text-xs text-slate-500"
                                >
                                    {{ formatEventRsvpDateTime(row.cancelled_at) }}
                                </span>
                            </td>
                            <td class="px-3 py-2 text-right whitespace-nowrap">
                                <template v-if="isReservationActive(row.status)">
                                    <button
                                        type="button"
                                        class="mr-3 text-slate-900 underline"
                                        @click="openEditReservation(row)"
                                    >
                                        Edit
                                    </button>
                                    <button
                                        type="button"
                                        class="text-rose-600 underline"
                                        @click="cancelTarget = row"
                                    >
                                        Cancel reservation
                                    </button>
                                </template>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div v-show="reservationsView === 'list'" class="space-y-3 md:hidden">
                <article
                    v-for="row in sortedFilteredReservations"
                    :key="row.id"
                    class="rounded-lg border border-slate-200 p-3"
                    :class="
                        isReservationActive(row.status) ? 'bg-white' : 'bg-slate-50 text-slate-500'
                    "
                >
                    <p
                        class="text-sm font-medium"
                        :class="
                            isReservationActive(row.status) ? 'text-slate-900' : 'text-slate-600'
                        "
                    >
                        {{ row.customer_display_name ?? row.customer_email ?? 'Guest' }}
                    </p>
                    <p class="text-xs text-slate-500">
                        Reserved on {{ formatEventRsvpDateTime(row.created_at) }}
                    </p>
                    <p class="text-sm">Party of {{ row.party_size }}</p>
                    <p class="text-xs">{{ formatEventRsvpDate(reservationEventDate(row)) }}</p>
                    <p class="text-xs">
                        {{ formatEventRsvpTimeRange(row.starts_at, row.ends_at) }}
                    </p>
                    <p v-if="row.staff_notes" class="mt-1 text-xs text-slate-700">
                        Note: {{ row.staff_notes }}
                    </p>
                    <p class="mt-1 text-xs font-medium">
                        {{ reservationStatusLabel(row.status) }}
                        <span v-if="row.cancelled_at && !isReservationActive(row.status)">
                            · {{ formatEventRsvpDateTime(row.cancelled_at) }}
                        </span>
                    </p>
                    <div
                        v-if="isReservationActive(row.status)"
                        class="mt-2 flex flex-wrap gap-3 text-sm"
                    >
                        <button
                            type="button"
                            class="text-slate-900 underline"
                            @click="openEditReservation(row)"
                        >
                            Edit
                        </button>
                        <button
                            type="button"
                            class="text-rose-600 underline"
                            @click="cancelTarget = row"
                        >
                            Cancel reservation
                        </button>
                    </div>
                </article>
            </div>
        </div>

        <div v-show="tab === 'waitlist'" class="space-y-3">
            <label class="flex items-center gap-2 text-sm text-slate-700">
                <input v-model="waitlistPendingOnly" type="checkbox" />
                Pending only
            </label>

            <div
                class="hidden overflow-x-auto rounded-lg border border-slate-200 bg-white md:block"
            >
                <table class="min-w-full text-left text-sm">
                    <thead class="border-b border-slate-200 bg-slate-50">
                        <tr>
                            <SortableColumnHeader
                                label="Party"
                                :indicator="waitlistSort.sortIndicator('party_size')"
                                :active="waitlistSort.sortBy.value === 'party_size'"
                                @sort="waitlistSort.toggleSort('party_size')"
                            />
                            <SortableColumnHeader
                                label="Reservation for"
                                :indicator="waitlistSort.sortIndicator('customer_display_name')"
                                :active="waitlistSort.sortBy.value === 'customer_display_name'"
                                @sort="waitlistSort.toggleSort('customer_display_name')"
                            />
                            <SortableColumnHeader
                                label="Email"
                                :indicator="waitlistSort.sortIndicator('customer_email')"
                                :active="waitlistSort.sortBy.value === 'customer_email'"
                                @sort="waitlistSort.toggleSort('customer_email')"
                            />
                            <SortableColumnHeader
                                label="Preferred"
                                :indicator="waitlistSort.sortIndicator('preferred_starts_at')"
                                :active="waitlistSort.sortBy.value === 'preferred_starts_at'"
                                @sort="waitlistSort.toggleSort('preferred_starts_at')"
                            />
                            <SortableColumnHeader
                                label="Status"
                                :indicator="waitlistSort.sortIndicator('status')"
                                :active="waitlistSort.sortBy.value === 'status'"
                                @sort="waitlistSort.toggleSort('status')"
                            />
                            <th class="px-3 py-2" aria-label="Actions" />
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-if="sortedFilteredWaitlist.length === 0">
                            <td colspan="6" class="px-3 py-4 text-slate-500">
                                No waitlist entries.
                            </td>
                        </tr>
                        <tr
                            v-for="row in sortedFilteredWaitlist"
                            v-else
                            :key="row.id"
                            class="border-t border-slate-100"
                        >
                            <td class="px-3 py-2">{{ row.party_size }}</td>
                            <td class="px-3 py-2">{{ row.customer_display_name ?? '—' }}</td>
                            <td class="px-3 py-2">{{ row.customer_email }}</td>
                            <td class="px-3 py-2 text-xs">
                                {{
                                    row.preferred_starts_at
                                        ? formatEventRsvpDateTime(row.preferred_starts_at)
                                        : '—'
                                }}
                            </td>
                            <td class="px-3 py-2 capitalize">{{ row.status }}</td>
                            <td class="px-3 py-2 text-right whitespace-nowrap">
                                <template v-if="row.status === 'pending'">
                                    <button
                                        type="button"
                                        class="mr-2 text-slate-900 underline"
                                        @click="openApprove(row)"
                                    >
                                        Approve
                                    </button>
                                    <button
                                        type="button"
                                        class="text-rose-600 underline"
                                        @click="rejectTarget = row"
                                    >
                                        Reject
                                    </button>
                                </template>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="space-y-3 md:hidden">
                <article
                    v-for="row in sortedFilteredWaitlist"
                    :key="row.id"
                    class="rounded-lg border border-slate-200 bg-white p-3"
                >
                    <p class="font-medium text-slate-900">
                        {{ row.customer_display_name ?? row.customer_email }}
                    </p>
                    <p class="text-sm text-slate-600">Party of {{ row.party_size }}</p>
                    <p class="text-xs capitalize text-slate-500">{{ row.status }}</p>
                    <div v-if="row.status === 'pending'" class="mt-2 flex gap-3 text-sm">
                        <button type="button" class="underline" @click="openApprove(row)">
                            Approve
                        </button>
                        <button
                            type="button"
                            class="text-rose-600 underline"
                            @click="rejectTarget = row"
                        >
                            Reject
                        </button>
                    </div>
                </article>
            </div>
        </div>

        <ConfirmDialog
            :open="cancelTarget !== null"
            title="Cancel reservation"
            :message="
                cancelTarget
                    ? `Cancel reservation for ${cancelTarget.customer_display_name ?? cancelTarget.customer_email ?? 'this customer'}? The customer is not emailed automatically.`
                    : ''
            "
            confirm-text="Cancel reservation"
            variant="danger"
            :busy="cancelling"
            @confirm="staffCancelReservation"
            @cancel="cancelTarget = null"
        />

        <ConfirmDialog
            :open="rejectTarget !== null"
            title="Reject waitlist"
            :message="
                rejectTarget ? `Reject waitlist request from ${rejectTarget.customer_email}?` : ''
            "
            confirm-text="Reject"
            variant="danger"
            :busy="rejecting"
            @confirm="rejectWaitlist"
            @cancel="rejectTarget = null"
        />

        <EventRsvpEditReservationDialog
            :open="editOpen"
            :reservation="editTarget"
            :opening="opening"
            @close="
                editOpen = false;
                editTarget = null;
            "
            @saved="onReservationEdited"
        />

        <EventRsvpApproveWaitlistDialog
            :open="approveOpen"
            :entry="approveTarget"
            :event-date="opening?.event_date ?? ''"
            @close="
                approveOpen = false;
                approveTarget = null;
            "
            @approved="onApprovedWaitlist"
        />
    </section>
</template>
