<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\DAL\EventRsvp\EventRsvpOpeningRepository;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\EventRsvpOpeningWriteRequest;
use App\Http\Resources\Api\V1\EventRsvpOpeningResource;
use App\Services\EventRsvp\EventRsvpOpeningService;
use Illuminate\Http\JsonResponse;

final class EventRsvpOpeningUpdateController extends Controller
{
    public function __construct(
        private readonly EventRsvpOpeningRepository $openings,
        private readonly EventRsvpOpeningService $openingService,
    ) {}

    public function __invoke(EventRsvpOpeningWriteRequest $request, string $id): JsonResponse
    {
        $opening = $this->openings->findByUuidOrFail($id);

        return (new EventRsvpOpeningResource(
            $this->openingService->update($opening, $request->validated()),
        ))->response();
    }
}
