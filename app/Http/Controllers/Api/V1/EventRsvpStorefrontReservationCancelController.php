<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\DAL\EventRsvp\EventRsvpReservationRepository;
use App\Http\Controllers\Api\V1\Concerns\HandlesEventRsvpExceptions;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\EventRsvpReservationResource;
use App\Services\EventRsvp\EventRsvpReservationService;
use App\Services\EventRsvp\Exceptions\EventRsvpException;
use App\Support\EventRsvp\EventRsvpStorefrontGate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class EventRsvpStorefrontReservationCancelController extends Controller
{
    use HandlesEventRsvpExceptions;

    public function __construct(
        private readonly EventRsvpReservationRepository $reservations,
        private readonly EventRsvpReservationService $service,
    ) {}

    public function __invoke(string $id, Request $request): JsonResponse
    {
        if (! EventRsvpStorefrontGate::isAuthorized($request)) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        $customerGid = EventRsvpStorefrontGate::customerGid($request);
        if ($customerGid === null) {
            return response()->json(['message' => 'Customer login required'], 401);
        }

        try {
            $reservation = $this->service->cancelForCustomer(
                $this->reservations->findByUuidOrFail($id),
                $customerGid,
            );
        } catch (EventRsvpException $exception) {
            return $this->eventRsvpErrorResponse($exception);
        }

        $reservation->load('opening');

        return (new EventRsvpReservationResource($reservation))->response();
    }
}
