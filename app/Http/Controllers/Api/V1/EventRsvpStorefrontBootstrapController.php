<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\EventRsvpOpeningResource;
use App\Http\Resources\Api\V1\EventRsvpSettingsResource;
use App\Services\EventRsvp\EventRsvpOpeningService;
use App\Services\EventRsvp\EventRsvpSettingsService;
use App\Support\EventRsvp\EventRsvpStorefrontGate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class EventRsvpStorefrontBootstrapController extends Controller
{
    public function __construct(
        private readonly EventRsvpSettingsService $settings,
        private readonly EventRsvpOpeningService $openings,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        if (! EventRsvpStorefrontGate::isAuthorized($request)) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        $settings = $this->settings->getOrCreate();

        return response()->json([
            'data' => [
                'settings' => (new EventRsvpSettingsResource($settings))->resolve(),
                'openings' => EventRsvpOpeningResource::collection($this->openings->listBookableForStorefront())->resolve(),
            ],
        ]);
    }
}
