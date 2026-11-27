<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\DAL\EventRsvp\EventRsvpOpeningRepository;
use App\Http\Controllers\Api\V1\Concerns\HandlesEventRsvpExceptions;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\EventRsvpAvailabilityRequest;
use App\Services\EventRsvp\EventRsvpAvailabilityService;
use App\Services\EventRsvp\Exceptions\EventRsvpException;
use App\Support\EventRsvp\EventRsvpClock;
use App\Support\EventRsvp\EventRsvpStorefrontGate;
use Illuminate\Http\JsonResponse;

final class EventRsvpStorefrontAvailabilityController extends Controller
{
    use HandlesEventRsvpExceptions;

    public function __construct(
        private readonly EventRsvpOpeningRepository $openings,
        private readonly EventRsvpAvailabilityService $availability,
    ) {}

    public function __invoke(EventRsvpAvailabilityRequest $request, string $openingId): JsonResponse
    {
        if (! EventRsvpStorefrontGate::isAuthorized($request)) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        $opening = $this->openings->findByUuidOrFail($openingId);
        $validated = $request->validated();

        try {
            $startsAt = EventRsvpClock::parseMontreal((string) $validated['starts_at']);
            $endsAt = EventRsvpClock::parseMontreal((string) $validated['ends_at']);
            $result = $this->availability->evaluate(
                $opening,
                (int) $validated['party_size'],
                $startsAt,
                $endsAt,
            );
        } catch (EventRsvpException $exception) {
            return $this->eventRsvpErrorResponse($exception);
        }

        return response()->json(['data' => $result]);
    }
}
