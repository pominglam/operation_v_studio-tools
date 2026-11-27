<?php

declare(strict_types=1);

namespace App\Services\System;

use App\Mail\SystemAdminAlertMail;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

final class SystemAdminNotifyService
{
    public function __construct(
        private readonly SystemAdminNotifySettingsService $settings,
    ) {}

    public function notify(string $subject, string $body): bool
    {
        $recipients = $this->settings->readEmails();
        if ($recipients === []) {
            Log::warning('system_admin.notify_skip_no_recipients', [
                'subject' => $subject,
            ]);

            return false;
        }

        Mail::to($recipients)->send(new SystemAdminAlertMail($subject, $body));

        return true;
    }
}
