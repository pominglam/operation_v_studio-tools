<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\DAL\EventRsvp\EventRsvpOpeningRepository;
use App\DAL\EventRsvp\EventRsvpWaitlistRepository;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\EventRsvpWaitlistEntryResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class EventRsvpOpeningWaitlistIndexController extends Controller
{
    public function __construct(
        private readonly EventRsvpOpeningRepository $openings,
        private readonly EventRsvpWaitlistRepository $waitlist,
    ) {}

    public function __invoke(string $id): AnonymousResourceCollection
    {
        $opening = $this->openings->findByUuidOrFail($id);
        $rows = $this->waitlist->listForOpening($opening);
        $rows->load(['opening', 'approvedReservation']);

        return EventRsvpWaitlistEntryResource::collection($rows);
    }
}
