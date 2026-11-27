<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SystemAdminNotifySettingsUpdateRequest;
use App\Services\System\SystemAdminNotifySettingsService;
use Illuminate\Http\JsonResponse;

final class SystemAdminNotifySettingsUpdateController extends Controller
{
    public function __invoke(
        SystemAdminNotifySettingsUpdateRequest $request,
        SystemAdminNotifySettingsService $settings,
    ): JsonResponse {
        $lines = preg_split('/\R/u', (string) $request->validated('notify_emails_text')) ?: [];
        $saved = $settings->save(is_array($lines) ? $lines : []);

        return response()->json([
            'notify_emails' => $saved['notify_emails'],
            'notify_emails_text' => implode("\n", $saved['notify_emails']),
        ]);
    }
}
