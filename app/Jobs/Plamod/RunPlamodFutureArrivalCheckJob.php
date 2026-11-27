<?php

declare(strict_types=1);

namespace App\Jobs\Plamod;

use App\Services\Plamod\PlamodFutureArrivalCheckService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

final class RunPlamodFutureArrivalCheckJob implements ShouldQueue
{
    use Queueable;

    /** Keep off plamod_sync so long in-stock exports do not starve this poll. */
    public int $timeout = 600;

    public int $tries = 1;

    public function handle(PlamodFutureArrivalCheckService $check): void
    {
        $result = $check->runScheduledCheck();
        Log::info('plamod_future_arrivals.check_finished', [
            'listed' => $result->listed,
            'new_count' => $result->newCount,
            'notified' => $result->notified,
            'refresh_queued' => $result->refreshQueued,
            'new_batches' => $result->newBatches,
            'errors' => $result->errors,
        ]);
    }
}
