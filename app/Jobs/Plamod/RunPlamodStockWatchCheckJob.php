<?php

declare(strict_types=1);

namespace App\Jobs\Plamod;

use App\Services\Plamod\PlamodStockWatchCheckFailureNotifier;
use App\Services\Plamod\PlamodStockWatchCheckService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

final class RunPlamodStockWatchCheckJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public const string UNIQUE_ID = 'plamod-stock-watch-instock-check';

    public int $timeout = 3600;

    /** Align with every-two-hours schedule overlap window — only one queued check at a time. */
    public int $uniqueFor = 7000;

    public function uniqueId(): string
    {
        return self::UNIQUE_ID;
    }

    public function handle(
        PlamodStockWatchCheckService $check,
        PlamodStockWatchCheckFailureNotifier $failureNotifier,
    ): void {
        $result = $check->runScheduledCheck();
        Log::info('plamod_watch.instock_check_finished', [
            'checked' => $result->checked,
            'notified' => $result->notified,
            'skipped' => $result->skipped,
            'errors' => $result->errors,
        ]);
        $failureNotifier->notifyIfNeeded($result);
    }

    public function failed(?Throwable $exception): void
    {
        if ($exception === null) {
            return;
        }

        app(PlamodStockWatchCheckFailureNotifier::class)->notifyException($exception);
    }
}
