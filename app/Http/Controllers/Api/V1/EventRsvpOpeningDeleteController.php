<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\DAL\EventRsvp\EventRsvpOpeningRepository;
use App\Http\Controllers\Controller;
use App\Services\EventRsvp\EventRsvpOpeningService;
use Illuminate\Http\Response;

final class EventRsvpOpeningDeleteController extends Controller
{
    public function __construct(
        private readonly EventRsvpOpeningRepository $openings,
        private readonly EventRsvpOpeningService $openingService,
    ) {}

    public function __invoke(string $id): Response
    {
        $this->openingService->delete($this->openings->findByUuidOrFail($id));

        return response()->noContent();
    }
}
