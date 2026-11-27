<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\DAL\EventRsvp\EventRsvpReservationRepository;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\EventRsvpReservationResource;
use App\Services\EventRsvp\EventRsvpReservationService;
use Illuminate\Http\JsonResponse;

final class EventRsvpReservationStaffCancelController extends Controller
{
    public function __construct(
        private readonly EventRsvpReservationRepository $reservations,
        private readonly EventRsvpReservationService $service,
    ) {}

    public function __invoke(string $id): JsonResponse
    {
        $reservation = $this->service->staffCancel($this->reservations->findByUuidOrFail($id));
        $reservation->load('opening');

        return (new EventRsvpReservationResource($reservation))->response();
    }
}
