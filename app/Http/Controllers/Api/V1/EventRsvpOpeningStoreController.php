<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\EventRsvpOpeningWriteRequest;
use App\Http\Resources\Api\V1\EventRsvpOpeningResource;
use App\Services\EventRsvp\EventRsvpOpeningService;
use Illuminate\Http\JsonResponse;

final class EventRsvpOpeningStoreController extends Controller
{
    public function __construct(
        private readonly EventRsvpOpeningService $openings,
    ) {}

    public function __invoke(EventRsvpOpeningWriteRequest $request): JsonResponse
    {
        return (new EventRsvpOpeningResource($this->openings->create($request->validated())))
            ->response()
            ->setStatusCode(201);
    }
}
