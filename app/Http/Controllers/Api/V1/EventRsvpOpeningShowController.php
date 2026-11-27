<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\DAL\EventRsvp\EventRsvpOpeningRepository;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\EventRsvpOpeningResource;
use Illuminate\Http\JsonResponse;

final class EventRsvpOpeningShowController extends Controller
{
    public function __construct(
        private readonly EventRsvpOpeningRepository $openings,
    ) {}

    public function __invoke(string $id): JsonResponse
    {
        return (new EventRsvpOpeningResource($this->openings->findByUuidOrFail($id)))->response();
    }
}
