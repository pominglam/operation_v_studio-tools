<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import ConfirmDialog from '../components/ui/ConfirmDialog.vue';
import { api, extractApiError } from '../lib/api';
import {
    eventRsvpTimezoneLabel,
    montrealDateTimeToIso,
    parseOptionalFormInt,
    splitMontrealDateTime,
} from '../lib/eventRsvp';
import type { EventRsvpBookingMode, EventRsvpOpening, EventRsvpSettings } from '../types/eventRsvp';

const route = useRoute();
const router = useRouter();

const openingId = computed(() => {
    const id = route.params.id;
    return typeof id === 'string' ? id : null;
});

const isEdit = computed(() => openingId.value !== null && route.name === 'event-rsvp-opening-edit');

const loading = ref(false);
const saving = ref(false);
const errorMessage = ref<string | null>(null);
const confirmDeleteOpen = ref(false);
const deleting = ref(false);

const timezone = ref('America/Toronto');
const title = ref('');
const eventDate = ref('');
const startTime = ref('12:00');
const endTime = ref('21:00');
const staffNotes = ref('');

const useGlobalDefaults = ref(true);
const seatCapacity = ref<number | ''>('');
const walkInSeats = ref<number | ''>('');
const holdBuffer = ref<number | ''>('');
const maxParty = ref<number | ''>('');
const maxDuration = ref('');
const maxReservationsPerCustomer = ref('');

const bookingMode = ref<EventRsvpBookingMode>('draft');
const acceptNewBookings = ref(true);
const changesLocked = ref(false);

const globalDefaults = ref<EventRsvpSettings | null>(null);

const capacityDisabled = computed(() => useGlobalDefaults.value && globalDefaults.value !== null);

const pageTitle = computed(() =>
    isEdit.value ? `Edit: ${title.value || 'Opening'}` : 'New opening',
);

function clearCapacityFields(): void {
    seatCapacity.value = '';
    holdBuffer.value = '';
    maxParty.value = '';
    maxDuration.value = '';
    maxReservationsPerCustomer.value = '';
}

function fillCapacityFromDefaults(settings: EventRsvpSettings): void {
    seatCapacity.value = settings.default_seat_capacity;
    holdBuffer.value = settings.default_hold_buffer_minutes;
    maxParty.value = settings.default_max_party_size;
    maxDuration.value =
        settings.default_max_duration_minutes === null
            ? ''
            : String(settings.default_max_duration_minutes);
    maxReservationsPerCustomer.value =
        settings.default_max_reservations_per_customer === null
            ? ''
            : String(settings.default_max_reservations_per_customer);
}

function applyGlobalDefaults(settings: EventRsvpSettings): void {
    globalDefaults.value = settings;
    timezone.value = settings.timezone;
    if (useGlobalDefaults.value && !isEdit.value) {
        clearCapacityFields();
    }
}

function applyOpening(row: EventRsvpOpening): void {
    title.value = row.title;
    eventDate.value = row.event_date;
    const start = splitMontrealDateTime(row.starts_at);
    const end = splitMontrealDateTime(row.ends_at);
    startTime.value = start.time;
    endTime.value = end.time;
    staffNotes.value = row.staff_notes ?? '';
    seatCapacity.value = row.seat_capacity;
    walkInSeats.value = row.walk_in_seats === null ? '' : row.walk_in_seats;
    holdBuffer.value = row.hold_buffer_minutes;
    maxParty.value = row.max_party_size;
    maxDuration.value = row.max_duration_minutes === null ? '' : String(row.max_duration_minutes);
    maxReservationsPerCustomer.value =
        row.max_reservations_per_customer === null ? '' : String(row.max_reservations_per_customer);
    bookingMode.value = row.booking_mode;
    acceptNewBookings.value = row.accept_new_bookings;
    changesLocked.value = row.changes_locked;
    timezone.value = row.timezone;
    useGlobalDefaults.value = false;
}

function buildPayload() {
    const date = eventDate.value;
    const seats = seatCapacity.value === '' ? 0 : seatCapacity.value;
    const hold = holdBuffer.value === '' ? 0 : holdBuffer.value;
    const party = maxParty.value === '' ? 0 : maxParty.value;
    return {
        title: title.value.trim(),
        event_date: date,
        starts_at: montrealDateTimeToIso(date, startTime.value),
        ends_at: montrealDateTimeToIso(date, endTime.value),
        seat_capacity: seats,
        walk_in_seats: parseOptionalFormInt(walkInSeats.value),
        hold_buffer_minutes: hold,
        max_party_size: party,
        max_duration_minutes: parseOptionalFormInt(maxDuration.value),
        max_reservations_per_customer: parseOptionalFormInt(maxReservationsPerCustomer.value),
        booking_mode: bookingMode.value,
        accept_new_bookings: acceptNewBookings.value,
        staff_notes: staffNotes.value.trim() === '' ? null : staffNotes.value.trim(),
    };
}

async function load(): Promise<void> {
    loading.value = true;
    errorMessage.value = null;
    try {
        const settingsRes = await api.get<{ data: EventRsvpSettings }>(
            '/api/v1/event-rsvp/settings',
        );
        applyGlobalDefaults(settingsRes.data.data);

        if (isEdit.value && openingId.value) {
            const { data } = await api.get<{ data: EventRsvpOpening }>(
                `/api/v1/event-rsvp/openings/${openingId.value}`,
            );
            applyOpening(data.data);
        }
    } catch (err) {
        errorMessage.value = extractApiError(err);
    } finally {
        loading.value = false;
    }
}

async function save(): Promise<void> {
    if (useGlobalDefaults.value && globalDefaults.value) {
        fillCapacityFromDefaults(globalDefaults.value);
    }
    saving.value = true;
    errorMessage.value = null;
    let payload: ReturnType<typeof buildPayload>;
    try {
        payload = buildPayload();
    } catch (err) {
        errorMessage.value = err instanceof Error ? err.message : String(err);
        saving.value = false;
        return;
    }

    try {
        if (isEdit.value && openingId.value) {
            await api.patch(`/api/v1/event-rsvp/openings/${openingId.value}`, payload);
        } else {
            const { data } = await api.post<{ data: EventRsvpOpening }>(
                '/api/v1/event-rsvp/openings',
                payload,
            );
            saving.value = false;
            await router.push(`/event-rsvp/openings/${data.data.id}`);
            return;
        }
    } catch (err) {
        errorMessage.value = extractApiError(err);
        saving.value = false;
        return;
    }

    saving.value = false;
    if (isEdit.value && openingId.value) {
        await router.push(`/event-rsvp/openings/${openingId.value}`);
    }
}

async function deleteOpening(): Promise<void> {
    if (!openingId.value) {
        return;
    }
    deleting.value = true;
    errorMessage.value = null;
    try {
        await api.delete(`/api/v1/event-rsvp/openings/${openingId.value}`);
        await router.push('/event-rsvp/openings');
    } catch (err) {
        errorMessage.value = extractApiError(err);
    } finally {
        deleting.value = false;
        confirmDeleteOpen.value = false;
    }
}

function onUseGlobalChange(): void {
    if (!globalDefaults.value) {
        return;
    }
    if (useGlobalDefaults.value) {
        if (isEdit.value) {
            fillCapacityFromDefaults(globalDefaults.value);
        } else {
            clearCapacityFields();
        }
        return;
    }
    if (!isEdit.value) {
        fillCapacityFromDefaults(globalDefaults.value);
    }
}

onMounted(() => {
    void load();
});
</script>

<template>
    <section class="mx-auto max-w-2xl space-y-4">
        <div>
            <RouterLink class="text-sm text-slate-600 underline" to="/event-rsvp/openings">
                ← Back to openings
            </RouterLink>
            <h1 class="mt-2 text-2xl font-semibold tracking-tight text-slate-900">
                {{ pageTitle }}
            </h1>
            <p class="mt-1 text-xs text-slate-500">
                All times: {{ eventRsvpTimezoneLabel(timezone) }}
            </p>
        </div>

        <p
            v-if="changesLocked"
            class="rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900"
        >
            Customer online changes are locked for this event date (midnight Montreal). Staff can
            still manage reservations and waitlist on the opening page.
        </p>

        <p v-if="errorMessage" class="text-sm text-red-700">{{ errorMessage }}</p>

        <form class="space-y-4" @submit.prevent="save">
            <div
                class="space-y-3 rounded-lg border border-slate-200 bg-white p-4 shadow-sm"
                :class="{ 'opacity-60': loading }"
            >
                <h2 class="text-sm font-semibold text-slate-900">Event</h2>
                <label class="flex flex-col gap-1 text-sm">
                    <span class="text-slate-600">Event name</span>
                    <input
                        v-model="title"
                        required
                        maxlength="255"
                        class="rounded-md border border-slate-200 px-2 py-1"
                    />
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    <span class="text-slate-600">Event date</span>
                    <input
                        v-model="eventDate"
                        type="date"
                        required
                        class="rounded-md border border-slate-200 px-2 py-1"
                    />
                </label>
                <div class="grid gap-3 sm:grid-cols-2">
                    <label class="flex flex-col gap-1 text-sm">
                        <span class="text-slate-600">Start time</span>
                        <input
                            v-model="startTime"
                            type="time"
                            required
                            class="rounded-md border border-slate-200 px-2 py-1"
                        />
                    </label>
                    <label class="flex flex-col gap-1 text-sm">
                        <span class="text-slate-600">End time</span>
                        <input
                            v-model="endTime"
                            type="time"
                            required
                            class="rounded-md border border-slate-200 px-2 py-1"
                        />
                    </label>
                </div>
                <label class="flex flex-col gap-1 text-sm">
                    <span class="text-slate-600">Staff notes</span>
                    <textarea
                        v-model="staffNotes"
                        rows="2"
                        class="rounded-md border border-slate-200 px-2 py-1"
                    />
                </label>
            </div>

            <div class="space-y-3 rounded-lg border border-slate-200 bg-white p-4 shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-sm font-semibold text-slate-900">Capacity</h2>
                    <label class="flex items-center gap-2 text-sm text-slate-700">
                        <input
                            v-model="useGlobalDefaults"
                            type="checkbox"
                            @change="onUseGlobalChange"
                        />
                        Use global defaults
                    </label>
                </div>
                <div class="grid gap-3 sm:grid-cols-2">
                    <label class="flex flex-col gap-1 text-sm">
                        <span class="text-slate-600">Concurrent table space seats</span>
                        <input
                            v-model.number="seatCapacity"
                            type="number"
                            min="1"
                            max="500"
                            :disabled="capacityDisabled"
                            class="rounded-md border border-slate-200 px-2 py-1 disabled:bg-slate-50"
                        />
                    </label>
                    <label class="flex flex-col gap-1 text-sm">
                        <span class="text-slate-600">Walk-in seats</span>
                        <input
                            v-model.number="walkInSeats"
                            type="number"
                            min="0"
                            max="500"
                            placeholder="Empty = not set"
                            class="rounded-md border border-slate-200 px-2 py-1"
                        />
                        <span class="text-xs text-slate-500">
                            Internal headcount only. Online booking ignores this field.
                        </span>
                    </label>
                    <label class="flex flex-col gap-1 text-sm">
                        <span class="text-slate-600">Hold buffer (minutes)</span>
                        <input
                            v-model.number="holdBuffer"
                            type="number"
                            min="0"
                            max="120"
                            :disabled="capacityDisabled"
                            class="rounded-md border border-slate-200 px-2 py-1 disabled:bg-slate-50"
                        />
                    </label>
                    <label class="flex flex-col gap-1 text-sm">
                        <span class="text-slate-600">Max party size</span>
                        <input
                            v-model.number="maxParty"
                            type="number"
                            min="1"
                            max="20"
                            :disabled="capacityDisabled"
                            class="rounded-md border border-slate-200 px-2 py-1 disabled:bg-slate-50"
                        />
                    </label>
                    <label class="flex flex-col gap-1 text-sm">
                        <span class="text-slate-600">Max duration (minutes)</span>
                        <input
                            v-model="maxDuration"
                            type="number"
                            min="30"
                            placeholder="Empty = no limit"
                            :disabled="capacityDisabled"
                            class="rounded-md border border-slate-200 px-2 py-1 disabled:bg-slate-50"
                        />
                    </label>
                    <label class="flex flex-col gap-1 text-sm sm:col-span-2">
                        <span class="text-slate-600">Max reservations per customer</span>
                        <input
                            v-model="maxReservationsPerCustomer"
                            type="number"
                            min="1"
                            placeholder="Empty = unlimited"
                            :disabled="capacityDisabled"
                            class="rounded-md border border-slate-200 px-2 py-1 disabled:bg-slate-50"
                        />
                    </label>
                </div>
            </div>

            <div class="space-y-3 rounded-lg border border-slate-200 bg-white p-4 shadow-sm">
                <h2 class="text-sm font-semibold text-slate-900">Booking</h2>
                <fieldset class="space-y-2 text-sm">
                    <legend class="text-slate-600">Booking mode</legend>
                    <label class="mr-4 inline-flex items-center gap-2">
                        <input v-model="bookingMode" type="radio" value="draft" />
                        Draft
                    </label>
                    <label class="mr-4 inline-flex items-center gap-2">
                        <input v-model="bookingMode" type="radio" value="beta" />
                        Beta
                    </label>
                    <label class="mr-4 inline-flex items-center gap-2">
                        <input v-model="bookingMode" type="radio" value="public" />
                        Public
                    </label>
                    <label class="inline-flex items-center gap-2">
                        <input v-model="bookingMode" type="radio" value="closed" />
                        Closed
                    </label>
                </fieldset>
                <label class="flex items-center gap-2 text-sm text-slate-700">
                    <input v-model="acceptNewBookings" type="checkbox" />
                    Accept new bookings
                </label>
                <p class="text-xs text-slate-500">
                    Turn off to stop new signups while keeping existing reservations.
                </p>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-2">
                <button
                    v-if="isEdit"
                    type="button"
                    class="text-sm text-rose-600 underline"
                    @click="confirmDeleteOpen = true"
                >
                    Delete opening
                </button>
                <div class="ml-auto flex gap-2">
                    <RouterLink
                        class="inline-flex h-9 items-center rounded-md border border-slate-200 px-3 text-sm"
                        :to="
                            isEdit && openingId
                                ? `/event-rsvp/openings/${openingId}`
                                : '/event-rsvp/openings'
                        "
                    >
                        Cancel
                    </RouterLink>
                    <button
                        type="submit"
                        class="h-9 rounded-md bg-slate-900 px-3 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                        :disabled="loading || saving"
                    >
                        {{ saving ? 'Saving…' : 'Save' }}
                    </button>
                </div>
            </div>
        </form>

        <ConfirmDialog
            :open="confirmDeleteOpen"
            title="Delete opening"
            message="Delete this opening and all reservations?"
            confirm-text="Delete"
            variant="danger"
            :busy="deleting"
            @confirm="deleteOpening"
            @cancel="confirmDeleteOpen = false"
        />
    </section>
</template>
