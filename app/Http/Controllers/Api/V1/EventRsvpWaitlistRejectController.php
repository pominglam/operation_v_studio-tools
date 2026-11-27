<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\DAL\EventRsvp\EventRsvpWaitlistRepository;
use App\Http\Controllers\Api\V1\Concerns\HandlesEventRsvpExceptions;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\EventRsvpWaitlistEntryResource;
use App\Services\EventRsvp\EventRsvpWaitlistService;
use App\Services\EventRsvp\Exceptions\EventRsvpException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class EventRsvpWaitlistRejectController extends Controller
{
    use HandlesEventRsvpExceptions;

    public function __construct(
        private readonly EventRsvpWaitlistRepository $waitlist,
        private readonly EventRsvpWaitlistService $service,
    ) {}

    public function __invoke(Request $request, string $id): JsonResponse
    {
        try {
            $entry = $this->service->reject(
                $this->waitlist->findByUuidOrFail($id),
                $request->string('reviewed_by')->toString() ?: null,
            );
        } catch (EventRsvpException $exception) {
            return $this->eventRsvpErrorResponse($exception);
        }

        $entry->load('opening');

        return (new EventRsvpWaitlistEntryResource($entry))->response();
    }
}
