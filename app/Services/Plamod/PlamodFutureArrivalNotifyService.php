<?php

declare(strict_types=1);

namespace App\Services\Plamod;

use App\Mail\PlamodFutureArrivalBatchesMail;
use App\Models\PlamodFutureArrivalBatch;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

final class PlamodFutureArrivalNotifyService
{
    public function __construct(
        private readonly PlamodWatchInstockNotifySettingsService $settings,
    ) {}

    /**
     * @param  Collection<int, PlamodFutureArrivalBatch>  $batches
     */
    public function notifyNewBatches(Collection $batches): bool
    {
        if ($batches->isEmpty()) {
            return false;
        }

        if (! $this->settings->notificationsEnabled()) {
            return false;
        }

        $recipients = $this->settings->readEmails();
        if ($recipients === []) {
            Log::warning('plamod_future_arrivals.skip_no_recipients', [
                'batch_count' => $batches->count(),
            ]);

            return false;
        }

        $mailable = new PlamodFutureArrivalBatchesMail($batches);
        foreach ($recipients as $email) {
            Mail::to($email)->send($mailable);
        }

        return true;
    }
}
