<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\System\SystemAdminNotifySettingsService;
use Illuminate\Http\JsonResponse;

final class SystemAdminNotifySettingsShowController extends Controller
{
    public function __invoke(SystemAdminNotifySettingsService $settings): JsonResponse
    {
        $data = $settings->get();

        return response()->json([
            'notify_emails' => $data['notify_emails'],
            'notify_emails_text' => implode("\n", $data['notify_emails']),
        ]);
    }
}
