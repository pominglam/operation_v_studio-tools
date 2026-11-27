<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\DAL\EventRsvp\EventRsvpOpeningRepository;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\EventRsvpFitOptionsRequest;
use App\Services\EventRsvp\EventRsvpAvailabilityService;
use App\Support\EventRsvp\EventRsvpStorefrontGate;
use Illuminate\Http\JsonResponse;

final class EventRsvpStorefrontFitOptionsController extends Controller
{
    public function __construct(
        private readonly EventRsvpOpeningRepository $openings,
        private readonly EventRsvpAvailabilityService $availability,
    ) {}

    public function __invoke(EventRsvpFitOptionsRequest $request, string $openingId): JsonResponse
    {
        if (! EventRsvpStorefrontGate::isAuthorized($request)) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        $opening = $this->openings->findByUuidOrFail($openingId);
        $partySize = (int) $request->validated('party_size');
        $slots = $this->availability->listFitSlots($opening, $partySize);

        return response()->json([
            'data' => [
                'party_size' => $partySize,
                'max_party_size' => (int) $opening->max_party_size,
                'slots' => $slots,
            ],
        ]);
    }
}
