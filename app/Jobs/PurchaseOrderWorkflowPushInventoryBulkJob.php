<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\PurchaseOrders\PurchaseOrderWorkflowPushInventoryBulkService;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\SkipIfBatchCancelled;
use Illuminate\Queue\SerializesModels;

final class PurchaseOrderWorkflowPushInventoryBulkJob implements ShouldQueue
{
    use Batchable;
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $timeout = 7200;

    public function __construct(
        public string $contextId,
    ) {
        $this->onQueue(PushSelectedProductToShopifyJob::QUEUE);
    }

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [new SkipIfBatchCancelled];
    }

    public function handle(PurchaseOrderWorkflowPushInventoryBulkService $bulk): void
    {
        if ($this->batch()?->cancelled()) {
            return;
        }

        $batchId = $this->batch()?->id;
        if (! is_string($batchId) || $batchId === '') {
            return;
        }

        $bulk->push($this->contextId, $batchId);
    }
}
