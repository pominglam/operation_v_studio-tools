Table space waitlist request

Opening: {{ $entry->opening->title }} ({{ $entry->opening->event_date->format('Y-m-d') }})
Customer: {{ $entry->customer_display_name ?: $entry->customer_email }}
Email: {{ $entry->customer_email }}
Party size: {{ $entry->party_size }}
Preferred start: {{ $entry->preferred_starts_at?->timezone('America/Toronto')->format('Y-m-d g:i A T') ?: '—' }}
Preferred end: {{ $entry->preferred_ends_at?->timezone('America/Toronto')->format('Y-m-d g:i A T') ?: '—' }}
Notes: {{ $entry->customer_notes ?: '—' }}

Review in the ERP Event RSVP admin.
