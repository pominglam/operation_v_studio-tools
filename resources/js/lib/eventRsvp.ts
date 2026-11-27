import type { EventRsvpBookingMode, EventRsvpOpening } from '../types/eventRsvp';

const TZ = 'America/Toronto';

export function eventRsvpTimezoneLabel(timezone: string): string {
    if (timezone === 'America/Toronto') {
        return 'Montreal (Eastern — America/Toronto)';
    }

    return timezone;
}

export function bookingModeLabel(mode: EventRsvpBookingMode): string {
    switch (mode) {
        case 'draft':
            return 'Draft';
        case 'beta':
            return 'Beta';
        case 'public':
            return 'Public';
        case 'closed':
            return 'Closed';
        default:
            return mode;
    }
}

export function formatEventRsvpDate(isoDate: string): string {
    const [y, m, d] = isoDate.split('-').map(Number);
    const dt = new Date(Date.UTC(y, m - 1, d, 12, 0, 0));

    return new Intl.DateTimeFormat('en-CA', {
        weekday: 'short',
        year: 'numeric',
        month: 'short',
        day: 'numeric',
        timeZone: TZ,
    }).format(dt);
}

export function formatEventRsvpTimeRange(startsAt: string, endsAt: string): string {
    const start = new Date(startsAt);
    const end = new Date(endsAt);
    const fmt: Intl.DateTimeFormatOptions = {
        hour: 'numeric',
        minute: '2-digit',
        timeZone: TZ,
    };

    return `${start.toLocaleString('en-CA', fmt)} – ${end.toLocaleString('en-CA', fmt)}`;
}

export function formatEventRsvpDateTime(iso: string | null): string {
    if (!iso) {
        return '—';
    }

    return new Date(iso).toLocaleString('en-CA', {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone: TZ,
    });
}

/** Split API ISO into HTML date + time (24h) in Montreal wall clock. */
export function splitMontrealDateTime(iso: string): { date: string; time: string } {
    const parts = new Intl.DateTimeFormat('en-CA', {
        timeZone: TZ,
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
        hour12: false,
    }).formatToParts(new Date(iso));

    const pick = (type: Intl.DateTimeFormatPartTypes): string =>
        parts.find((p) => p.type === type)?.value ?? '';

    const year = pick('year');
    const month = pick('month');
    const day = pick('day');
    let hour = pick('hour');
    if (hour === '24') {
        hour = '00';
    }

    return {
        date: `${year}-${month}-${day}`,
        time: `${hour}:${pick('minute')}`,
    };
}

/** Optional integer from a form field (string or number from v-model). */
export function parseOptionalFormInt(raw: string | number | null | undefined): number | null {
    if (raw === null || raw === undefined) {
        return null;
    }
    if (typeof raw === 'number') {
        return Number.isFinite(raw) ? Math.trunc(raw) : null;
    }
    const trimmed = raw.trim();
    if (trimmed === '') {
        return null;
    }
    const n = Number.parseInt(trimmed, 10);
    return Number.isFinite(n) ? n : null;
}

/** HH:mm in Montreal from an API ISO timestamp. */
export function montrealTimeFromIso(iso: string): string {
    return new Date(iso).toLocaleTimeString('en-CA', {
        hour: '2-digit',
        minute: '2-digit',
        hour12: false,
        timeZone: TZ,
    });
}

/** Build ISO8601 with Montreal offset for API (e.g. 2026-12-06 + 12:00). */
export function montrealDateTimeToIso(eventDate: string, time24: string): string {
    const [y, m, d] = eventDate.split('-').map(Number);
    const [hh, mm] = time24.split(':').map(Number);
    const probe = new Date(Date.UTC(y, m - 1, d, hh, mm, 0));
    const offsetParts = new Intl.DateTimeFormat('en-CA', {
        timeZone: TZ,
        timeZoneName: 'longOffset',
    })
        .formatToParts(probe)
        .find((p) => p.type === 'timeZoneName')?.value;

    let offset = '-05:00';
    if (offsetParts?.includes('GMT')) {
        const match = offsetParts.match(/GMT([+-]\d{1,2})(?::?(\d{2}))?/);
        if (match) {
            const sign = match[1].startsWith('-') ? '-' : '+';
            const oh = String(Math.abs(Number.parseInt(match[1], 10))).padStart(2, '0');
            const om = match[2] ?? '00';
            offset = `${sign}${oh}:${om}`;
        }
    }

    return `${eventDate}T${time24.padStart(5, '0')}:00${offset}`;
}

export function openingHoursLabel(opening: EventRsvpOpening): string {
    return formatEventRsvpTimeRange(opening.starts_at, opening.ends_at);
}

export function reservationStatusLabel(status: string): string {
    switch (status) {
        case 'confirmed':
            return 'Confirmed';
        case 'cancelled':
            return 'Cancelled';
        case 'staff_cancelled':
            return 'Staff cancelled';
        default:
            return status;
    }
}

export function isReservationActive(status: string): boolean {
    return status === 'confirmed';
}
