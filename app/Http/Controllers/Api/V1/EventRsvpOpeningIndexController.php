<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\EventRsvpOpeningResource;
use App\Services\EventRsvp\EventRsvpOpeningService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class EventRsvpOpeningIndexController extends Controller
{
    public function __construct(
        private readonly EventRsvpOpeningService $openings,
    ) {}

    public function __invoke(): AnonymousResourceCollection
    {
        return EventRsvpOpeningResource::collection($this->openings->listAll());
    }
}
