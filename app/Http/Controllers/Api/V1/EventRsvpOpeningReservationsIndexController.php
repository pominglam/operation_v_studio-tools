<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\DAL\EventRsvp\EventRsvpOpeningRepository;
use App\DAL\EventRsvp\EventRsvpReservationRepository;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\EventRsvpReservationResource;
use App\Support\EventRsvp\EventRsvpReservationResourceEnricher;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class EventRsvpOpeningReservationsIndexController extends Controller
{
    public function __construct(
        private readonly EventRsvpOpeningRepository $openings,
        private readonly EventRsvpReservationRepository $reservations,
        private readonly EventRsvpReservationResourceEnricher $enricher,
    ) {}

    public function __invoke(string $id): AnonymousResourceCollection
    {
        $opening = $this->openings->findByUuidOrFail($id);
        $rows = $this->reservations->listForOpening($opening);
        $rows->load('opening');
        $this->enricher->attachCustomerIdentity($rows);

        return EventRsvpReservationResource::collection($rows);
    }
}
