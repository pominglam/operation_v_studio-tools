<script setup lang="ts">
import { computed, ref } from 'vue';
import { formatEventRsvpTimeRange } from '../../lib/eventRsvp';
import { buildDayCalendarModel } from '../../lib/eventRsvpDayCalendar';
import type { EventRsvpOpening, EventRsvpReservation } from '../../types/eventRsvp';

const props = defineProps<{
    opening: EventRsvpOpening;
    reservations: EventRsvpReservation[];
}>();

const emit = defineEmits<{
    cancel: [reservation: EventRsvpReservation];
    edit: [reservation: EventRsvpReservation];
}>();

const selectedKeys = ref<string[]>([]);

const model = computed(() => buildDayCalendarModel(props.opening, props.reservations));

const legend = computed(() =>
    model.value.blocks.map((block) => ({
        key: block.key,
        label: block.label,
        colorIndex: block.colorIndex,
        partySize: block.partySize,
        startsAt: block.startsAt,
        endsAt: block.endsAt,
        reservationId: block.reservationId,
    })),
);

const filtering = computed(() => selectedKeys.value.length > 0);

const rowHeightPx = 40;

function isSelected(key: string): boolean {
    return selectedKeys.value.includes(key);
}

function togglePerson(key: string): void {
    if (isSelected(key)) {
        selectedKeys.value = selectedKeys.value.filter((k) => k !== key);
        return;
    }
    selectedKeys.value = [...selectedKeys.value, key];
}

function clearSelection(): void {
    selectedKeys.value = [];
}

function blockStyle(block: (typeof model.value.blocks)[number]): Record<string, string> {
    const laneCount = Math.max(1, model.value.laneCount);
    const widthPct = 100 / laneCount;
    return {
        top: `${block.startRow * rowHeightPx + 2}px`,
        height: `${block.rowSpan * rowHeightPx - 4}px`,
        left: `calc(${block.lane * widthPct}% + 4px)`,
        width: `calc(${widthPct}% - 8px)`,
    };
}

function walkTone(walkIn: number, capacity: number): string {
    const held = props.opening.walk_in_seats ?? 0;
    const pool = held + capacity;
    if (walkIn <= 0) {
        return 'text-rose-700';
    }
    if (walkIn <= Math.max(1, Math.floor(pool * 0.25))) {
        return 'text-amber-700';
    }

    return 'text-emerald-700';
}

function reservationForId(id: string): EventRsvpReservation | undefined {
    return props.reservations.find((row) => row.id === id);
}

function requestCancel(reservationId: string): void {
    const row = reservationForId(reservationId);
    if (row) {
        emit('cancel', row);
    }
}

function requestEdit(reservationId: string): void {
    const row = reservationForId(reservationId);
    if (row) {
        emit('edit', row);
    }
}

function seatsLabel(partySize: number): string {
    return partySize === 1 ? '1 seat' : `${partySize} seats`;
}
</script>

<template>
    <div
        class="overflow-hidden rounded-lg border border-slate-200 bg-white"
        :class="{ 'is-filtering': filtering }"
    >
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 bg-slate-50 px-3 py-2">
            <p class="text-xs text-slate-600">
                Confirmed reservations · {{ opening.seat_capacity }} seats · 30-minute blocks
            </p>
            <button
                v-if="filtering"
                type="button"
                class="text-xs text-slate-600 underline"
                @click="clearSelection"
            >
                Clear legend filter
            </button>
        </div>

        <div class="grid lg:grid-cols-[minmax(0,1fr)_15rem]">
            <div class="min-w-0 overflow-x-auto border-b border-slate-200 lg:border-b-0 lg:border-r">
                <div
                    class="grid min-w-[36rem]"
                    style="grid-template-columns: 4.5rem 5.5rem minmax(16rem, 1fr)"
                >
                    <div
                        class="sticky top-0 z-[1] border-b border-slate-200 bg-slate-50 px-2 py-2 text-[11px] font-medium text-slate-500"
                    >
                        Time
                    </div>
                    <div
                        class="sticky top-0 z-[1] border-b border-slate-200 bg-slate-50 px-2 py-2 text-[11px] font-medium text-slate-500"
                    >
                        Seats
                    </div>
                    <div
                        class="sticky top-0 z-[1] border-b border-slate-200 bg-slate-50 px-2 py-2 text-[11px] font-medium text-slate-500"
                    >
                        Reservations
                    </div>

                    <div>
                        <div
                            v-for="slot in model.slots"
                            :key="`t-${slot.index}`"
                            class="flex items-center border-b border-slate-100 px-2 text-[11px] text-slate-500"
                            :style="{ height: `${rowHeightPx}px` }"
                        >
                            {{ slot.label }}
                        </div>
                    </div>

                    <div>
                        <div
                            v-for="slot in model.slots"
                            :key="`c-${slot.index}`"
                            class="flex flex-col justify-center border-b border-slate-100 px-2 font-mono text-[11px] tabular-nums text-slate-700"
                            :style="{ height: `${rowHeightPx}px` }"
                        >
                            <span>{{ slot.taken }} / {{ slot.capacity }}</span>
                            <span class="text-[10px]" :class="walkTone(slot.walkIn, slot.capacity)">
                                Walk in {{ slot.walkIn }}
                            </span>
                        </div>
                    </div>

                    <div
                        class="relative border-l border-slate-100"
                        :style="{ height: `${model.slots.length * rowHeightPx}px` }"
                    >
                        <div
                            v-for="slot in model.slots"
                            :key="`g-${slot.index}`"
                            class="absolute inset-x-0 border-b border-slate-100"
                            :style="{ top: `${slot.index * rowHeightPx}px`, height: `${rowHeightPx}px` }"
                        />
                        <div
                            v-for="block in model.blocks"
                            :key="block.reservationId"
                            class="ovs-day-block absolute z-[1] overflow-hidden rounded-md border px-2 py-1 text-xs font-medium shadow-[inset_3px_0_0_var(--swatch)]"
                            :class="[
                                `ovs-day-color-${block.colorIndex}`,
                                filtering && !isSelected(block.key) ? 'opacity-20 grayscale' : '',
                                filtering && isSelected(block.key) ? 'z-[2]' : '',
                            ]"
                            :style="blockStyle(block)"
                        >
                            <div class="flex items-start justify-between gap-1">
                                <div class="min-w-0 flex-1">
                                    <div class="truncate">
                                        {{ block.label }} ({{ seatsLabel(block.partySize) }})
                                    </div>
                                    <div class="truncate text-[10px] font-normal text-slate-600">
                                        {{ formatEventRsvpTimeRange(block.startsAt, block.endsAt) }}
                                    </div>
                                    <div
                                        v-if="block.staffNotes"
                                        class="mt-0.5 line-clamp-2 text-[10px] font-normal text-slate-700"
                                        :title="block.staffNotes"
                                    >
                                        {{ block.staffNotes }}
                                    </div>
                                </div>
                                <div class="flex shrink-0 gap-0.5">
                                    <button
                                        type="button"
                                        class="rounded p-0.5 text-slate-500 transition hover:bg-white/80 hover:text-slate-900"
                                        :aria-label="`Edit reservation for ${block.label}`"
                                        title="Edit reservation"
                                        @click.stop="requestEdit(block.reservationId)"
                                    >
                                        <svg
                                            class="h-3.5 w-3.5"
                                            viewBox="0 0 24 24"
                                            fill="none"
                                            stroke="currentColor"
                                            stroke-width="2"
                                            aria-hidden="true"
                                        >
                                            <path
                                                stroke-linecap="round"
                                                stroke-linejoin="round"
                                                d="M16.862 4.487 19.5 7.125M7.5 17.25h3l9.193-9.193a1.125 1.125 0 0 0 0-1.591l-2.121-2.121a1.125 1.125 0 0 0-1.591 0L7.5 14.659v2.591Z"
                                            />
                                        </svg>
                                    </button>
                                    <button
                                        type="button"
                                        class="rounded p-0.5 text-slate-500 transition hover:bg-white/80 hover:text-rose-700"
                                        :aria-label="`Cancel reservation for ${block.label}`"
                                        title="Cancel reservation"
                                        @click.stop="requestCancel(block.reservationId)"
                                    >
                                    <svg
                                        class="h-3.5 w-3.5"
                                        viewBox="0 0 24 24"
                                        fill="none"
                                        stroke="currentColor"
                                        stroke-width="2"
                                        aria-hidden="true"
                                    >
                                        <path
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                            d="M3 6h18M8 6V4h8v2m-9 0v14a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2V6M10 11v6M14 11v6"
                                        />
                                    </svg>
                                    </button>
                                </div>
                            </div>
                        </div>
                        <p
                            v-if="model.blocks.length === 0"
                            class="absolute inset-0 flex items-center justify-center text-sm text-slate-500"
                        >
                            No confirmed reservations.
                        </p>
                    </div>
                </div>
            </div>

            <aside class="bg-slate-50 p-3">
                <h3 class="text-[11px] font-medium tracking-wide text-slate-500 uppercase">
                    Legend · by start time
                </h3>
                <ul v-if="legend.length > 0" class="mt-2 space-y-1">
                    <li v-for="person in legend" :key="person.reservationId">
                        <button
                            type="button"
                            class="grid w-full grid-cols-[0.75rem_minmax(0,1fr)_auto] items-start gap-x-2 rounded-md border px-2 py-1.5 text-left text-xs"
                            :class="
                                isSelected(person.key)
                                    ? 'border-slate-300 bg-white'
                                    : filtering
                                      ? 'border-transparent opacity-40'
                                      : 'border-transparent hover:bg-white/80'
                            "
                            :aria-pressed="isSelected(person.key)"
                            @click="togglePerson(person.key)"
                        >
                            <span
                                class="mt-0.5 h-3 w-3 rounded-sm"
                                :class="`ovs-day-swatch-${person.colorIndex}`"
                            />
                            <span class="min-w-0">
                                <span class="block truncate font-medium text-slate-900">
                                    {{ person.label }} ({{ seatsLabel(person.partySize) }})
                                </span>
                                <span class="block text-[11px] text-slate-500">
                                    {{ formatEventRsvpTimeRange(person.startsAt, person.endsAt) }}
                                </span>
                                <span
                                    v-if="person.staffNotes"
                                    class="mt-0.5 block line-clamp-2 text-[11px] text-slate-600"
                                    :title="person.staffNotes"
                                >
                                    {{ person.staffNotes }}
                                </span>
                            </span>
                        </button>
                    </li>
                </ul>
                <p v-else class="mt-2 text-xs text-slate-500">No confirmed reservations.</p>
                <p class="mt-3 border-t border-slate-200 pt-2 text-[11px] text-slate-500">
                    Walk in = walk-in seats held
                    <template v-if="opening.walk_in_seats !== null">
                        ({{ opening.walk_in_seats }})
                    </template>
                    + unused online seats (incl. hold buffer).
                </p>
            </aside>
        </div>
    </div>
</template>

<style scoped>
.ovs-day-color-0,
.ovs-day-swatch-0 {
    --swatch: #2563eb;
}
.ovs-day-color-1,
.ovs-day-swatch-1 {
    --swatch: #db2777;
}
.ovs-day-color-2,
.ovs-day-swatch-2 {
    --swatch: #059669;
}
.ovs-day-color-3,
.ovs-day-swatch-3 {
    --swatch: #d97706;
}
.ovs-day-color-4,
.ovs-day-swatch-4 {
    --swatch: #7c3aed;
}
.ovs-day-color-5,
.ovs-day-swatch-5 {
    --swatch: #0891b2;
}
.ovs-day-color-6,
.ovs-day-swatch-6 {
    --swatch: #ea580c;
}
.ovs-day-color-7,
.ovs-day-swatch-7 {
    --swatch: #4f46e5;
}

.ovs-day-block {
    border-color: color-mix(in srgb, var(--swatch) 55%, #94a3b8);
    background: color-mix(in srgb, var(--swatch) 16%, white);
}

.ovs-day-swatch-0,
.ovs-day-swatch-1,
.ovs-day-swatch-2,
.ovs-day-swatch-3,
.ovs-day-swatch-4,
.ovs-day-swatch-5,
.ovs-day-swatch-6,
.ovs-day-swatch-7 {
    background: var(--swatch);
}
</style>
