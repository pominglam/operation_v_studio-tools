Your table space reservation is confirmed.

Opening: {{ $reservation->opening->title }} ({{ $reservation->opening->event_date->format('Y-m-d') }})
Party size: {{ $reservation->party_size }}
Arrive around: {{ $reservation->starts_at->timezone('America/Toronto')->format('g:i A T') }}
Planned end: {{ $reservation->ends_at->timezone('America/Toronto')->format('g:i A T') }}

All times are Montreal time. Table numbers are assigned on site the day of the event.
