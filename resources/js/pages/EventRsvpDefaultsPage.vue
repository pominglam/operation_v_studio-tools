<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { RouterLink } from 'vue-router';
import { api, extractApiError } from '../lib/api';
import { eventRsvpTimezoneLabel } from '../lib/eventRsvp';
import type { EventRsvpSettings } from '../types/eventRsvp';

const loading = ref(false);
const saving = ref(false);
const errorMessage = ref<string | null>(null);
const successMessage = ref<string | null>(null);

const seatCapacity = ref(40);
const holdBuffer = ref(15);
const maxParty = ref(4);
const maxDuration = ref('');
const maxReservationsPerCustomer = ref('');
const pageSlug = ref('reserve-your-seats');
const waitlistEmailsText = ref('');
const timezone = ref('America/Toronto');

function applySettings(row: EventRsvpSettings): void {
    seatCapacity.value = row.default_seat_capacity;
    holdBuffer.value = row.default_hold_buffer_minutes;
    maxParty.value = row.default_max_party_size;
    maxDuration.value =
        row.default_max_duration_minutes === null ? '' : String(row.default_max_duration_minutes);
    maxReservationsPerCustomer.value =
        row.default_max_reservations_per_customer === null
            ? ''
            : String(row.default_max_reservations_per_customer);
    pageSlug.value = row.storefront_page_slug;
    waitlistEmailsText.value = (row.waitlist_admin_emails ?? []).join(', ');
    timezone.value = row.timezone;
}

async function load(): Promise<void> {
    loading.value = true;
    errorMessage.value = null;
    try {
        const { data } = await api.get<{ data: EventRsvpSettings }>('/api/v1/event-rsvp/settings');
        applySettings(data.data);
    } catch (err) {
        errorMessage.value = extractApiError(err);
    } finally {
        loading.value = false;
    }
}

function parseOptionalInt(raw: string): number | null {
    const trimmed = raw.trim();
    if (trimmed === '') {
        return null;
    }
    const n = Number.parseInt(trimmed, 10);
    return Number.isFinite(n) ? n : null;
}

async function save(): Promise<void> {
    saving.value = true;
    errorMessage.value = null;
    successMessage.value = null;
    const emails = waitlistEmailsText.value
        .split(/[,;\n]+/)
        .map((e) => e.trim())
        .filter((e) => e !== '');

    try {
        const { data } = await api.put<{ data: EventRsvpSettings }>('/api/v1/event-rsvp/settings', {
            default_seat_capacity: seatCapacity.value,
            default_hold_buffer_minutes: holdBuffer.value,
            default_max_party_size: maxParty.value,
            default_max_duration_minutes: parseOptionalInt(maxDuration.value),
            default_max_reservations_per_customer: parseOptionalInt(
                maxReservationsPerCustomer.value,
            ),
            storefront_page_slug: pageSlug.value.trim(),
            waitlist_admin_emails: emails,
        });
        applySettings(data.data);
        successMessage.value = 'Defaults saved.';
    } catch (err) {
        errorMessage.value = extractApiError(err);
    } finally {
        saving.value = false;
    }
}

onMounted(() => {
    void load();
});
</script>

<template>
    <section class="mx-auto max-w-2xl space-y-4">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight text-slate-900">
                    Table space RSVP — Defaults
                </h1>
                <p class="mt-1 text-sm text-slate-600">
                    New openings prefill from these values.
                    <RouterLink class="underline" to="/event-rsvp/openings">Openings</RouterLink>
                </p>
                <p class="mt-1 text-xs text-slate-500">
                    All times: {{ eventRsvpTimezoneLabel(timezone) }}
                </p>
            </div>
            <button
                type="button"
                class="h-9 rounded-md bg-slate-900 px-3 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                :disabled="loading || saving"
                @click="save"
            >
                {{ saving ? 'Saving…' : 'Save' }}
            </button>
        </div>

        <p v-if="errorMessage" class="text-sm text-red-700">{{ errorMessage }}</p>
        <p v-if="successMessage" class="text-sm text-emerald-700">{{ successMessage }}</p>

        <div
            class="space-y-4 rounded-lg border border-slate-200 bg-white p-4 shadow-sm"
            :class="{ 'opacity-60': loading }"
        >
            <h2 class="text-sm font-semibold text-slate-900">Capacity & rules</h2>
            <div class="grid gap-3 sm:grid-cols-2">
                <label class="flex flex-col gap-1 text-sm">
                    <span class="text-slate-600">Concurrent table space seats (default)</span>
                    <input
                        v-model.number="seatCapacity"
                        type="number"
                        min="1"
                        max="500"
                        class="rounded-md border border-slate-200 px-2 py-1"
                    />
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    <span class="text-slate-600">Hold buffer after end (minutes)</span>
                    <input
                        v-model.number="holdBuffer"
                        type="number"
                        min="0"
                        max="120"
                        class="rounded-md border border-slate-200 px-2 py-1"
                    />
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    <span class="text-slate-600">Max party size (default)</span>
                    <input
                        v-model.number="maxParty"
                        type="number"
                        min="1"
                        max="20"
                        class="rounded-md border border-slate-200 px-2 py-1"
                    />
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    <span class="text-slate-600">Max duration (minutes)</span>
                    <input
                        v-model="maxDuration"
                        type="number"
                        min="30"
                        placeholder="Empty = no limit"
                        class="rounded-md border border-slate-200 px-2 py-1"
                    />
                </label>
                <label class="flex flex-col gap-1 text-sm sm:col-span-2">
                    <span class="text-slate-600">Max reservations per customer</span>
                    <input
                        v-model="maxReservationsPerCustomer"
                        type="number"
                        min="1"
                        placeholder="Empty = unlimited"
                        class="rounded-md border border-slate-200 px-2 py-1"
                    />
                </label>
            </div>
        </div>

        <div class="space-y-4 rounded-lg border border-slate-200 bg-white p-4 shadow-sm">
            <h2 class="text-sm font-semibold text-slate-900">Storefront & waitlist</h2>
            <label class="flex flex-col gap-1 text-sm">
                <span class="text-slate-600">Storefront page slug</span>
                <input
                    v-model="pageSlug"
                    type="text"
                    class="rounded-md border border-slate-200 px-2 py-1"
                />
            </label>
            <label class="flex flex-col gap-1 text-sm">
                <span class="text-slate-600">Waitlist notify emails</span>
                <textarea
                    v-model="waitlistEmailsText"
                    rows="2"
                    class="rounded-md border border-slate-200 px-2 py-1"
                    placeholder="you@example.com, ops@…"
                />
                <span class="text-xs text-slate-500"
                    >Comma-separated; emailed when a customer joins the waitlist.</span
                >
            </label>
        </div>
    </section>
</template>
