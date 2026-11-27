<?php

declare(strict_types=1);

namespace App\Services\Plamod;

use App\Mail\PlamodStockWatchInstockMail;
use App\Models\PlamodStockWatch;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

final class PlamodStockWatchNotifyService
{
    public function __construct(
        private readonly PlamodWatchInstockNotifySettingsService $settings,
    ) {}

    public function notifyInStock(PlamodStockWatch $watch, ?string $priceStock): bool
    {
        if (! $this->settings->notificationsEnabled()) {
            return false;
        }

        $recipients = $this->settings->readEmails();
        if ($recipients === []) {
            Log::warning('plamod_watch.instock_skip_no_recipients', [
                'sku' => $watch->plamod_sku,
            ]);

            return false;
        }

        Mail::to($recipients)->send(new PlamodStockWatchInstockMail($watch, $priceStock));

        return true;
    }
}
