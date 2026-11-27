@php
    /** @var \App\Models\EventRsvpReservation $reservation */
    $opening = $reservation->opening;
    $actionLabel = match ($action) {
        'cancelled' => 'Cancelled (customer)',
        'staff_cancelled' => 'Cancelled (staff)',
        default => 'Created',
    };
    $forName = $reservation->customer_display_name ?: ($reservation->customer_email ?: '—');
@endphp
Table reservation alert: {{ $actionLabel }}

Opening: {{ $opening?->title ?? '—' }} ({{ $opening?->event_date?->format('Y-m-d') ?? '—' }})
Reservation for: {{ $forName }}
Email: {{ $reservation->customer_email ?: '—' }}
Party size: {{ $reservation->party_size }}
Starts: {{ $reservation->starts_at?->timezone('America/Toronto')->format('Y-m-d g:i A T') ?: '—' }}
Ends: {{ $reservation->ends_at?->timezone('America/Toronto')->format('Y-m-d g:i A T') ?: '—' }}
Status: {{ $reservation->status }}
UUID: {{ $reservation->uuid }}

Review in the ERP Event RSVP admin.
