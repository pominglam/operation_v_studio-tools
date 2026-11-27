<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\DAL\EventRsvp\EventRsvpReservationRepository;
use App\Http\Controllers\Api\V1\Concerns\HandlesEventRsvpExceptions;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\EventRsvpReservationWriteRequest;
use App\Http\Resources\Api\V1\EventRsvpReservationResource;
use App\Services\EventRsvp\EventRsvpReservationService;
use App\Services\EventRsvp\Exceptions\EventRsvpException;
use Illuminate\Http\JsonResponse;

final class EventRsvpReservationStaffUpdateController extends Controller
{
    use HandlesEventRsvpExceptions;

    public function __construct(
        private readonly EventRsvpReservationRepository $reservations,
        private readonly EventRsvpReservationService $service,
    ) {}

    public function __invoke(
        EventRsvpReservationWriteRequest $request,
        string $id,
    ): JsonResponse {
        try {
            $reservation = $this->service->updateForStaff(
                $this->reservations->findByUuidOrFail($id),
                $request->validated(),
            );
        } catch (EventRsvpException $exception) {
            return $this->eventRsvpErrorResponse($exception);
        }

        $reservation->load('opening');

        return (new EventRsvpReservationResource($reservation))->response();
    }
}
