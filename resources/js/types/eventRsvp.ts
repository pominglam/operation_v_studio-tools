export type EventRsvpBookingMode = 'draft' | 'beta' | 'public' | 'closed';

export type EventRsvpSettings = {
    default_seat_capacity: number;
    default_hold_buffer_minutes: number;
    default_max_party_size: number;
    default_max_duration_minutes: number | null;
    default_max_reservations_per_customer: number | null;
    storefront_page_slug: string;
    waitlist_admin_emails: string[];
    timezone: string;
};

export type EventRsvpOpening = {
    id: string;
    store_event_id: number | null;
    title: string;
    event_date: string;
    starts_at: string;
    ends_at: string;
    seat_capacity: number;
    walk_in_seats: number | null;
    hold_buffer_minutes: number;
    max_party_size: number;
    max_duration_minutes: number | null;
    max_reservations_per_customer: number | null;
    booking_mode: EventRsvpBookingMode;
    accept_new_bookings: boolean;
    staff_notes: string | null;
    changes_locked: boolean;
    confirmed_reservations_count: number;
    confirmed_seats_reserved: number;
    timezone: string;
};

export type EventRsvpOpeningWrite = {
    store_event_id?: number | null;
    title: string;
    event_date: string;
    starts_at: string;
    ends_at: string;
    seat_capacity: number;
    walk_in_seats?: number | null;
    hold_buffer_minutes: number;
    max_party_size: number;
    max_duration_minutes?: number | null;
    max_reservations_per_customer?: number | null;
    booking_mode: EventRsvpBookingMode;
    accept_new_bookings: boolean;
    staff_notes?: string | null;
};

export type EventRsvpReservationStatus = 'confirmed' | 'cancelled' | 'staff_cancelled';

export type EventRsvpReservation = {
    id: string;
    opening_id: string | null;
    opening_title: string | null;
    event_date: string | null;
    shopify_customer_gid: string;
    customer_email: string | null;
    customer_display_name: string | null;
    party_size: number;
    starts_at: string;
    ends_at: string;
    status: EventRsvpReservationStatus;
    staff_notes: string | null;
    created_at: string | null;
    cancelled_at: string | null;
    timezone: string;
};

export type EventRsvpWaitlistStatus = 'pending' | 'approved' | 'rejected';

export type EventRsvpWaitlistEntry = {
    id: string;
    opening_id: string | null;
    customer_email: string;
    customer_display_name: string | null;
    party_size: number;
    preferred_starts_at: string | null;
    preferred_ends_at: string | null;
    customer_notes: string | null;
    status: EventRsvpWaitlistStatus;
    approved_reservation_id: string | null;
    reviewed_at: string | null;
    reviewed_by: string | null;
};
