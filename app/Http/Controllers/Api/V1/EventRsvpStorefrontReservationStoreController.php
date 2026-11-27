<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\HandlesEventRsvpExceptions;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\EventRsvpReservationWriteRequest;
use App\Http\Resources\Api\V1\EventRsvpReservationResource;
use App\Services\EventRsvp\EventRsvpReservationService;
use App\Services\EventRsvp\Exceptions\EventRsvpException;
use App\Support\EventRsvp\EventRsvpStorefrontGate;
use Illuminate\Http\JsonResponse;

final class EventRsvpStorefrontReservationStoreController extends Controller
{
    use HandlesEventRsvpExceptions;

    public function __construct(
        private readonly EventRsvpReservationService $reservations,
    ) {}

    public function __invoke(
        EventRsvpReservationWriteRequest $request,
        string $openingId,
    ): JsonResponse {
        if (! EventRsvpStorefrontGate::isAuthorized($request)) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        $customerGid = EventRsvpStorefrontGate::customerGid($request);
        if ($customerGid === null) {
            return response()->json(['message' => 'Customer login required'], 401);
        }

        try {
            $reservation = $this->reservations->createForCustomer($openingId, [
                ...$request->validated(),
                'shopify_customer_gid' => $customerGid,
            ]);
        } catch (EventRsvpException $exception) {
            return $this->eventRsvpErrorResponse($exception);
        }

        $reservation->load('opening');

        return (new EventRsvpReservationResource($reservation))
            ->response()
            ->setStatusCode(201);
    }
}
