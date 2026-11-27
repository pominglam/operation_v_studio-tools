New Plamod Future Arrivals batch(es) detected.

@php
    /** @var \Illuminate\Support\Collection<int, \App\Models\PlamodFutureArrivalBatch> $batches */
    $ordered = $batches->sortByDesc(fn ($b) => $b->is_bandai_hobby)->values();
@endphp
@foreach($ordered as $batch)
@if($batch->is_bandai_hobby)
*** BANDAI HOBBY ***
@endif
Batch: {{ $batch->name }}
@if($batch->arrival_date)
Date: {{ $batch->arrival_date->toDateString() }}
@endif
@if($batch->product_count !== null)
Products: {{ $batch->product_count }}
@endif
@if($batch->offer_id)
Offer id: {{ $batch->offer_id }}
@endif
@if($batch->source_url)
URL: {{ $batch->source_url }}
@else
URL: https://plamod.com/retailer/arrivals?tab=futurearrivals
@endif

@endforeach
An in-stock refresh was queued (or skipped if one was already running) so /restocking/plamod can pick up orderable SKUs.

You get this email once per batch (offer id, or name + date). Same notification list as Plamod stock watch alerts in Maintenance.
