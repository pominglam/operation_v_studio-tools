<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\HandlesEventRsvpExceptions;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\EventRsvpWaitlistStoreRequest;
use App\Http\Resources\Api\V1\EventRsvpWaitlistEntryResource;
use App\Services\EventRsvp\EventRsvpWaitlistService;
use App\Services\EventRsvp\Exceptions\EventRsvpException;
use App\Support\EventRsvp\EventRsvpStorefrontGate;
use Illuminate\Http\JsonResponse;

final class EventRsvpStorefrontWaitlistStoreController extends Controller
{
    use HandlesEventRsvpExceptions;

    public function __construct(
        private readonly EventRsvpWaitlistService $waitlist,
    ) {}

    public function __invoke(
        EventRsvpWaitlistStoreRequest $request,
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
            $entry = $this->waitlist->submit($openingId, [
                ...$request->validated(),
                'shopify_customer_gid' => $customerGid,
            ]);
        } catch (EventRsvpException $exception) {
            return $this->eventRsvpErrorResponse($exception);
        }

        $entry->load('opening');

        return (new EventRsvpWaitlistEntryResource($entry))
            ->response()
            ->setStatusCode(201);
    }
}
