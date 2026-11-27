import { isReservationActive, splitMontrealDateTime } from './eventRsvp';
import type { EventRsvpOpening, EventRsvpReservation } from '../types/eventRsvp';

export const EVENT_RSVP_BLOCK_MINUTES = 30;

export type DayCalendarPerson = {
    key: string;
    label: string;
    colorIndex: number;
    startsAt: string;
    endsAt: string;
    partySize: number;
    reservationId: string;
    staffNotes: string | null;
};

export type DayCalendarBlock = DayCalendarPerson & {
    lane: number;
    startRow: number;
    rowSpan: number;
};

export type DayCalendarSlot = {
    index: number;
    label: string;
    taken: number;
    capacity: number;
    walkIn: number;
};

const COLOR_COUNT = 8;

export function reservationPersonKey(row: EventRsvpReservation): string {
    const name = row.customer_display_name?.trim();
    if (name) {
        return `name:${name.toLowerCase()}`;
    }
    const email = row.customer_email?.trim();
    if (email) {
        return `email:${email.toLowerCase()}`;
    }

    return `gid:${row.shopify_customer_gid || row.id}`;
}

export function reservationPersonLabel(row: EventRsvpReservation): string {
    return row.customer_display_name?.trim() || row.customer_email?.trim() || 'Guest';
}

export function colorIndexForKey(key: string): number {
    let hash = 0;
    for (let i = 0; i < key.length; i += 1) {
        hash = (hash * 31 + key.charCodeAt(i)) >>> 0;
    }

    return hash % COLOR_COUNT;
}

function montrealMinutesOfDay(iso: string): number {
    const { time } = splitMontrealDateTime(iso);
    const [hourRaw, minuteRaw] = time.split(':');
    let hour = Number.parseInt(hourRaw ?? '0', 10);
    const minute = Number.parseInt(minuteRaw ?? '0', 10);
    if (hour === 24) {
        hour = 0;
    }

    return hour * 60 + minute;
}

function floorToBlockMinutes(totalMinutes: number): number {
    return Math.floor(totalMinutes / EVENT_RSVP_BLOCK_MINUTES) * EVENT_RSVP_BLOCK_MINUTES;
}

function ceilToBlockMinutes(totalMinutes: number): number {
    const floored = floorToBlockMinutes(totalMinutes);
    if (floored === totalMinutes) {
        return floored;
    }

    return floored + EVENT_RSVP_BLOCK_MINUTES;
}

function formatAxisLabel(totalMinutes: number): string {
    const normalized = ((totalMinutes % (24 * 60)) + 24 * 60) % (24 * 60);
    const hour24 = Math.floor(normalized / 60);
    const minute = normalized % 60;
    const period = hour24 >= 12 ? 'p.m.' : 'a.m.';
    const hour12 = hour24 % 12 === 0 ? 12 : hour24 % 12;
    if (minute === 0) {
        return `${hour12}:00 ${period}`;
    }

    return `${hour12}:${String(minute).padStart(2, '0')} ${period}`;
}

/** Door Walk in = held walk-in seats + unused online capacity (floored at 0). */
export function walkInForSlot(opening: EventRsvpOpening, taken: number): number {
    const held = opening.walk_in_seats ?? 0;

    return Math.max(0, held + opening.seat_capacity - taken);
}

export function buildDaySlots(opening: EventRsvpOpening): DayCalendarSlot[] {
    const openStart = floorToBlockMinutes(montrealMinutesOfDay(opening.starts_at));
    const openEnd = ceilToBlockMinutes(montrealMinutesOfDay(opening.ends_at));
    const slots: DayCalendarSlot[] = [];
    let index = 0;
    for (let m = openStart; m < openEnd; m += EVENT_RSVP_BLOCK_MINUTES) {
        slots.push({
            index,
            label: formatAxisLabel(m),
            taken: 0,
            capacity: opening.seat_capacity,
            walkIn: walkInForSlot(opening, 0),
        });
        index += 1;
    }

    return slots;
}

function rowRangeForMinutes(
    openStartMinutes: number,
    rangeStartMinutes: number,
    rangeEndMinutes: number,
    slotCount: number,
): { startRow: number; rowSpan: number } | null {
    const start = floorToBlockMinutes(rangeStartMinutes);
    const end = ceilToBlockMinutes(rangeEndMinutes);
    if (end <= start || slotCount === 0) {
        return null;
    }

    const startRow = Math.max(0, Math.floor((start - openStartMinutes) / EVENT_RSVP_BLOCK_MINUTES));
    const endRow = Math.min(
        slotCount,
        Math.ceil((end - openStartMinutes) / EVENT_RSVP_BLOCK_MINUTES),
    );
    const rowSpan = endRow - startRow;
    if (rowSpan <= 0) {
        return null;
    }

    return { startRow, rowSpan };
}

function assignLanes(items: Array<{ startRow: number; rowSpan: number; id: string }>): Map<string, number> {
    const sorted = [...items].sort((a, b) => {
        if (a.startRow !== b.startRow) {
            return a.startRow - b.startRow;
        }

        return b.rowSpan - a.rowSpan;
    });
    const laneEnds: number[] = [];
    const lanes = new Map<string, number>();

    for (const item of sorted) {
        const endRow = item.startRow + item.rowSpan;
        let lane = laneEnds.findIndex((busyUntil) => busyUntil <= item.startRow);
        if (lane === -1) {
            lane = laneEnds.length;
            laneEnds.push(endRow);
        } else {
            laneEnds[lane] = endRow;
        }
        lanes.set(item.id, lane);
    }

    return lanes;
}

export function buildDayCalendarModel(
    opening: EventRsvpOpening,
    reservations: EventRsvpReservation[],
): { slots: DayCalendarSlot[]; blocks: DayCalendarBlock[]; laneCount: number } {
    const slots = buildDaySlots(opening);
    const openStart = floorToBlockMinutes(montrealMinutesOfDay(opening.starts_at));
    const confirmed = reservations
        .filter((row) => isReservationActive(row.status))
        .slice()
        .sort((a, b) => a.starts_at.localeCompare(b.starts_at));

    const draft: Array<{
        person: DayCalendarPerson;
        startRow: number;
        rowSpan: number;
    }> = [];

    for (const row of confirmed) {
        const startMinutes = montrealMinutesOfDay(row.starts_at);
        const endMinutes = montrealMinutesOfDay(row.ends_at);
        const visual = rowRangeForMinutes(openStart, startMinutes, endMinutes, slots.length);
        if (!visual) {
            continue;
        }
        const key = reservationPersonKey(row);
        draft.push({
            person: {
                key,
                label: reservationPersonLabel(row),
                colorIndex: colorIndexForKey(key),
                startsAt: row.starts_at,
                endsAt: row.ends_at,
                partySize: row.party_size,
                reservationId: row.id,
                staffNotes: row.staff_notes?.trim() ? row.staff_notes.trim() : null,
            },
            startRow: visual.startRow,
            rowSpan: visual.rowSpan,
        });

        const capacityRange = rowRangeForMinutes(
            openStart,
            startMinutes,
            endMinutes + opening.hold_buffer_minutes,
            slots.length,
        );
        if (!capacityRange) {
            continue;
        }
        for (let i = 0; i < capacityRange.rowSpan; i += 1) {
            const slot = slots[capacityRange.startRow + i];
            if (!slot) {
                continue;
            }
            slot.taken += row.party_size;
            slot.walkIn = walkInForSlot(opening, slot.taken);
        }
    }

    const laneMap = assignLanes(
        draft.map((item) => ({
            id: item.person.reservationId,
            startRow: item.startRow,
            rowSpan: item.rowSpan,
        })),
    );

    const blocks: DayCalendarBlock[] = draft.map((item) => ({
        ...item.person,
        lane: laneMap.get(item.person.reservationId) ?? 0,
        startRow: item.startRow,
        rowSpan: item.rowSpan,
    }));

    const laneCount = blocks.reduce((max, block) => Math.max(max, block.lane + 1), 1);

    return { slots, blocks, laneCount };
}
