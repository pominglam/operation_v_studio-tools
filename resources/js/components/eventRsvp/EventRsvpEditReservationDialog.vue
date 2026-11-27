<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { api, extractApiError } from '../../lib/api';
import { montrealDateTimeToIso, montrealTimeFromIso } from '../../lib/eventRsvp';
import type { EventRsvpOpening, EventRsvpReservation } from '../../types/eventRsvp';

const props = defineProps<{
    open: boolean;
    reservation: EventRsvpReservation | null;
    opening: EventRsvpOpening | null;
}>();

const emit = defineEmits<{
    (e: 'close'): void;
    (e: 'saved'): void;
}>();

const partySize = ref(1);
const startTime = ref('12:00');
const endTime = ref('14:00');
const displayName = ref('');
const email = ref('');
const staffNotes = ref('');
const busy = ref(false);
const errorMessage = ref<string | null>(null);

const eventDate = computed(() => {
    if (props.reservation?.event_date) {
        return props.reservation.event_date;
    }
    if (props.opening?.event_date) {
        return props.opening.event_date;
    }
    return props.reservation?.starts_at.slice(0, 10) ?? '';
});

const partyMax = computed(() => props.opening?.max_party_size ?? 8);

const summary = computed(() => {
    if (!props.reservation) {
        return '';
    }
    const name =
        props.reservation.customer_display_name ??
        props.reservation.customer_email ??
        'Guest';
    return `${name} · reserved ${props.reservation.party_size} seat${props.reservation.party_size === 1 ? '' : 's'}`;
});

watch(
    () => props.open,
    (isOpen) => {
        if (!isOpen || !props.reservation) {
            return;
        }
        errorMessage.value = null;
        partySize.value = props.reservation.party_size;
        startTime.value = montrealTimeFromIso(props.reservation.starts_at);
        endTime.value = montrealTimeFromIso(props.reservation.ends_at);
        displayName.value = props.reservation.customer_display_name ?? '';
        email.value = props.reservation.customer_email ?? '';
        staffNotes.value = props.reservation.staff_notes ?? '';
    },
);

async function save(): Promise<void> {
    if (!props.reservation || !eventDate.value) {
        return;
    }
    busy.value = true;
    errorMessage.value = null;
    try {
        await api.patch(`/api/v1/event-rsvp/reservations/${props.reservation.id}`, {
            party_size: partySize.value,
            starts_at: montrealDateTimeToIso(eventDate.value, startTime.value),
            ends_at: montrealDateTimeToIso(eventDate.value, endTime.value),
            customer_display_name: displayName.value.trim() || null,
            customer_email: email.value.trim() || null,
            staff_notes: staffNotes.value.trim() || null,
        });
        emit('saved');
        emit('close');
    } catch (err) {
        errorMessage.value = extractApiError(err);
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <Teleport to="body">
        <div
            v-if="open && reservation"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4"
            role="dialog"
            aria-modal="true"
            aria-labelledby="event-rsvp-edit-reservation-title"
            @click.self="emit('close')"
        >
            <div class="w-full max-w-md rounded-lg bg-white p-4 shadow-xl">
                <h2
                    id="event-rsvp-edit-reservation-title"
                    class="text-sm font-semibold text-slate-900"
                >
                    Edit reservation
                </h2>
                <p class="mt-1 text-sm text-slate-600">{{ summary }}</p>
                <p class="mt-1 text-xs text-slate-500">Event date: {{ eventDate }}</p>

                <p v-if="errorMessage" class="mt-2 text-sm text-red-700">{{ errorMessage }}</p>

                <div class="mt-4 grid gap-3">
                    <label class="flex flex-col gap-1 text-sm">
                        <span class="text-slate-600">Party size</span>
                        <input
                            v-model.number="partySize"
                            type="number"
                            min="1"
                            :max="partyMax"
                            class="rounded-md border border-slate-200 px-2 py-1"
                        />
                    </label>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label class="flex flex-col gap-1 text-sm">
                            <span class="text-slate-600">Start time</span>
                            <input
                                v-model="startTime"
                                type="time"
                                step="1800"
                                class="rounded-md border border-slate-200 px-2 py-1"
                            />
                        </label>
                        <label class="flex flex-col gap-1 text-sm">
                            <span class="text-slate-600">End time</span>
                            <input
                                v-model="endTime"
                                type="time"
                                step="1800"
                                class="rounded-md border border-slate-200 px-2 py-1"
                            />
                        </label>
                    </div>
                    <label class="flex flex-col gap-1 text-sm">
                        <span class="text-slate-600">Reservation for</span>
                        <input
                            v-model="displayName"
                            type="text"
                            maxlength="120"
                            class="rounded-md border border-slate-200 px-2 py-1"
                        />
                    </label>
                    <label class="flex flex-col gap-1 text-sm">
                        <span class="text-slate-600">Email</span>
                        <input
                            v-model="email"
                            type="email"
                            maxlength="255"
                            class="rounded-md border border-slate-200 px-2 py-1"
                        />
                    </label>
                    <label class="flex flex-col gap-1 text-sm">
                        <span class="text-slate-600">Note</span>
                        <textarea
                            v-model="staffNotes"
                            rows="3"
                            maxlength="2000"
                            placeholder="Staff-only note (not shown to the customer)"
                            class="rounded-md border border-slate-200 px-2 py-1"
                        />
                    </label>
                </div>
                <p class="mt-2 text-xs text-slate-500">
                    Times use the opening event date (Montreal). Capacity rules still apply; the
                    customer is not emailed automatically.
                </p>

                <div class="mt-4 flex justify-end gap-2">
                    <button
                        type="button"
                        class="rounded-md border border-slate-200 px-3 py-2 text-sm"
                        :disabled="busy"
                        @click="emit('close')"
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        class="rounded-md bg-slate-900 px-3 py-2 text-sm font-medium text-white disabled:opacity-50"
                        :disabled="busy"
                        @click="save"
                    >
                        {{ busy ? 'Saving…' : 'Save changes' }}
                    </button>
                </div>
            </div>
        </div>
    </Teleport>
</template>
