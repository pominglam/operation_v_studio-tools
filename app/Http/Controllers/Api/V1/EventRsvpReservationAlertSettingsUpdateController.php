<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\EventRsvpReservationAlertSettingsUpdateRequest;
use App\Services\EventRsvp\EventRsvpReservationAlertSettingsService;
use Illuminate\Http\JsonResponse;

final class EventRsvpReservationAlertSettingsUpdateController extends Controller
{
    public function __invoke(
        EventRsvpReservationAlertSettingsUpdateRequest $request,
        EventRsvpReservationAlertSettingsService $settings,
    ): JsonResponse {
        $lines = preg_split('/\R/u', (string) $request->validated('notify_emails_text')) ?: [];
        $saved = $settings->save((bool) $request->validated('enabled'), $lines);

        return response()->json([
            'enabled' => $saved['enabled'],
            'notify_emails' => $saved['notify_emails'],
            'notify_emails_text' => implode("\n", $saved['notify_emails']),
        ]);
    }
}
