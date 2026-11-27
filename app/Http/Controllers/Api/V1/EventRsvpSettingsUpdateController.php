<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\EventRsvpSettingsUpdateRequest;
use App\Http\Resources\Api\V1\EventRsvpSettingsResource;
use App\Services\EventRsvp\EventRsvpSettingsService;
use Illuminate\Http\JsonResponse;

final class EventRsvpSettingsUpdateController extends Controller
{
    public function __construct(
        private readonly EventRsvpSettingsService $settings,
    ) {}

    public function __invoke(EventRsvpSettingsUpdateRequest $request): JsonResponse
    {
        return (new EventRsvpSettingsResource(
            $this->settings->update($request->validated()),
        ))->response();
    }
}
