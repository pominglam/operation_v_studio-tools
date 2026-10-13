<?php

declare(strict_types=1);

namespace App\Jobs\Plamod;

use App\Models\PlamodInstockSyncLog;
use App\Services\Plamod\PlamodInstockSyncService;
use App\Services\StorePreorders\StorePreorderOnDemandExpireService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class SyncPlamodInstockJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 10860;

    public int $tries = 1;

    /**
     * @param  array<int, array{name: string, tab: string, category_id: string|null, expected: int}>  $retryFilters
     */
    public function __construct(
        public readonly int $syncLogId,
        public readonly array $retryFilters = [],
    ) {
        $this->onQueue(PlamodInstockSyncService::QUEUE);
    }

    public function handle(
        PlamodInstockSyncService $sync,
        StorePreorderOnDemandExpireService $onDemand,
    ): void {
        $sync->run($this->syncLogId, $this->retryFilters);
        if ($this->retryFilters !== []) {
            return;
        }

        $log = PlamodInstockSyncLog::query()->find($this->syncLogId);
        if (! $log instanceof PlamodInstockSyncLog || $log->status !== 'completed') {
            return;
        }

        $onDemand->reconcileAfterFullInstockSync();
    }
}
