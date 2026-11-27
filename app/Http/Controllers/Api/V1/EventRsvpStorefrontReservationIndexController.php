<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\DAL\EventRsvp\EventRsvpReservationRepository;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\EventRsvpReservationResource;
use App\Support\EventRsvp\EventRsvpReservationResourceEnricher;
use App\Support\EventRsvp\EventRsvpStorefrontGate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class EventRsvpStorefrontReservationIndexController extends Controller
{
    public function __construct(
        private readonly EventRsvpReservationRepository $reservations,
        private readonly EventRsvpReservationResourceEnricher $enricher,
    ) {}

    public function __invoke(Request $request): JsonResponse|\Illuminate\Http\Resources\Json\AnonymousResourceCollection
    {
        if (! EventRsvpStorefrontGate::isAuthorized($request)) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        $customerGid = EventRsvpStorefrontGate::customerGid($request);
        if ($customerGid === null) {
            return response()->json(['message' => 'Customer login required'], 401);
        }

        $rows = $this->reservations->listConfirmedForCustomer($customerGid);
        $rows->load('opening');
        $this->enricher->attachCustomerIdentity($rows);

        return EventRsvpReservationResource::collection($rows);
    }
}
