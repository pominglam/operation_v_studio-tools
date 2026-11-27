<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\DAL\EventRsvp\EventRsvpWaitlistRepository;
use App\Http\Controllers\Api\V1\Concerns\HandlesEventRsvpExceptions;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\EventRsvpWaitlistApproveRequest;
use App\Http\Resources\Api\V1\EventRsvpWaitlistEntryResource;
use App\Services\EventRsvp\EventRsvpWaitlistService;
use App\Services\EventRsvp\Exceptions\EventRsvpException;
use Illuminate\Http\JsonResponse;

final class EventRsvpWaitlistApproveController extends Controller
{
    use HandlesEventRsvpExceptions;

    public function __construct(
        private readonly EventRsvpWaitlistRepository $waitlist,
        private readonly EventRsvpWaitlistService $service,
    ) {}

    public function __invoke(EventRsvpWaitlistApproveRequest $request, string $id): JsonResponse
    {
        try {
            $entry = $this->service->approve(
                $this->waitlist->findByUuidOrFail($id),
                $request->validated(),
            );
        } catch (EventRsvpException $exception) {
            return $this->eventRsvpErrorResponse($exception);
        }

        $entry->load(['opening', 'approvedReservation']);

        return (new EventRsvpWaitlistEntryResource($entry))->response();
    }
}
