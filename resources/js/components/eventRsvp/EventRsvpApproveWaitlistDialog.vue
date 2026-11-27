<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { api, extractApiError } from '../../lib/api';
import { formatEventRsvpDateTime, montrealDateTimeToIso } from '../../lib/eventRsvp';
import type { EventRsvpWaitlistEntry } from '../../types/eventRsvp';

const props = defineProps<{
    open: boolean;
    entry: EventRsvpWaitlistEntry | null;
    eventDate: string;
}>();

const emit = defineEmits<{
    (e: 'close'): void;
    (e: 'approved'): void;
}>();

const startTime = ref('12:00');
const endTime = ref('14:00');
const busy = ref(false);
const errorMessage = ref<string | null>(null);

const summary = computed(() => {
    if (!props.entry) {
        return '';
    }
    const name = props.entry.customer_display_name ?? props.entry.customer_email;
    return `${name} · party of ${props.entry.party_size}`;
});

watch(
    () => props.open,
    (isOpen) => {
        if (!isOpen || !props.entry) {
            return;
        }
        errorMessage.value = null;
        if (props.entry.preferred_starts_at) {
            const d = new Date(props.entry.preferred_starts_at);
            startTime.value = d.toLocaleTimeString('en-CA', {
                hour: '2-digit',
                minute: '2-digit',
                hour12: false,
                timeZone: 'America/Toronto',
            });
        }
        if (props.entry.preferred_ends_at) {
            const d = new Date(props.entry.preferred_ends_at);
            endTime.value = d.toLocaleTimeString('en-CA', {
                hour: '2-digit',
                minute: '2-digit',
                hour12: false,
                timeZone: 'America/Toronto',
            });
        } else if (props.entry.preferred_starts_at) {
            endTime.value = startTime.value;
        }
    },
);

async function approve(): Promise<void> {
    if (!props.entry) {
        return;
    }
    busy.value = true;
    errorMessage.value = null;
    try {
        await api.post(`/api/v1/event-rsvp/waitlist/${props.entry.id}/approve`, {
            starts_at: montrealDateTimeToIso(props.eventDate, startTime.value),
            ends_at: montrealDateTimeToIso(props.eventDate, endTime.value),
        });
        emit('approved');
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
            v-if="open && entry"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4"
            role="dialog"
            aria-modal="true"
            @click.self="emit('close')"
        >
            <div class="w-full max-w-md rounded-lg bg-white p-4 shadow-xl">
                <h2 class="text-sm font-semibold text-slate-900">Approve waitlist</h2>
                <p class="mt-1 text-sm text-slate-600">{{ summary }}</p>
                <p class="mt-1 text-xs text-slate-500">{{ entry.customer_email }}</p>
                <p v-if="entry.customer_notes" class="mt-2 text-sm text-slate-700">
                    Notes: {{ entry.customer_notes }}
                </p>
                <p class="mt-1 text-xs text-slate-500">
                    Preferred:
                    {{
                        entry.preferred_starts_at
                            ? formatEventRsvpDateTime(entry.preferred_starts_at)
                            : '—'
                    }}
                    <template v-if="entry.preferred_ends_at">
                        – {{ formatEventRsvpDateTime(entry.preferred_ends_at) }}
                    </template>
                </p>

                <p v-if="errorMessage" class="mt-2 text-sm text-red-700">{{ errorMessage }}</p>

                <div class="mt-4 grid gap-3 sm:grid-cols-2">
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
                <p class="mt-2 text-xs text-slate-500">Times use the opening’s event date (Montreal).</p>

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
                        @click="approve"
                    >
                        {{ busy ? 'Working…' : 'Approve & email customer' }}
                    </button>
                </div>
            </div>
        </div>
    </Teleport>
</template>
