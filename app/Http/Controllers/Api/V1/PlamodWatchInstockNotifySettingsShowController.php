<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Plamod\PlamodWatchInstockNotifySettingsService;
use Illuminate\Http\JsonResponse;

final class PlamodWatchInstockNotifySettingsShowController extends Controller
{
    public function __invoke(PlamodWatchInstockNotifySettingsService $settings): JsonResponse
    {
        $data = $settings->get();

        return response()->json([
            'enabled' => $data['enabled'],
            'notify_emails' => $data['notify_emails'],
            'notify_emails_text' => implode("\n", $data['notify_emails']),
        ]);
    }
}
