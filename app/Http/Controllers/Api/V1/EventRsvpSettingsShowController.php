<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\EventRsvpSettingsResource;
use App\Services\EventRsvp\EventRsvpSettingsService;
use Illuminate\Http\JsonResponse;

final class EventRsvpSettingsShowController extends Controller
{
    public function __construct(
        private readonly EventRsvpSettingsService $settings,
    ) {}

    public function __invoke(): JsonResponse
    {
        return (new EventRsvpSettingsResource($this->settings->getOrCreate()))->response();
    }
}
