<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\EventRsvp\EventRsvpReservationAlertSettingsService;
use Illuminate\Http\JsonResponse;

final class EventRsvpReservationAlertSettingsShowController extends Controller
{
    public function __invoke(EventRsvpReservationAlertSettingsService $settings): JsonResponse
    {
        $data = $settings->get();

        return response()->json([
            'enabled' => $data['enabled'],
            'notify_emails' => $data['notify_emails'],
            'notify_emails_text' => implode("\n", $data['notify_emails']),
        ]);
    }
}
