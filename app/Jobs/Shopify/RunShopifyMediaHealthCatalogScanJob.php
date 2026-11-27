<?php

declare(strict_types=1);

namespace App\Jobs\Shopify;

use App\Models\Shopify\ShopifySyncLog;
use App\Services\Shopify\Admin\Media\ShopifyProductMediaDailyCatalogRepairService;
use App\Services\Shopify\Admin\ShopifyMaintenanceRunLogger;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

final class RunShopifyMediaHealthCatalogScanJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 1200;

    public function __construct(
        public int $syncLogId,
    ) {}

    public function handle(
        ShopifyProductMediaDailyCatalogRepairService $daily,
        ShopifyMaintenanceRunLogger $logger,
    ): void {
        /** @var ShopifySyncLog $log */
        $log = ShopifySyncLog::query()->findOrFail($this->syncLogId);
        $logger->markRunning($log);

        try {
            $result = $daily->runManual();
            $logger->complete($log, [
                'fetched' => $result['scanned'],
                'updated' => $result['queued'],
                'scanned' => $result['scanned'],
                'skipped' => $result['skipped'],
                'candidates' => $result['candidates'],
                'queued' => $result['queued'],
                'batch_id' => $result['batch_id'],
            ]);
        } catch (Throwable $e) {
            $logger->fail($log, $e->getMessage());
            throw $e;
        }
    }

    public function failed(Throwable $e): void
    {
        $log = ShopifySyncLog::query()->find($this->syncLogId);
        if ($log === null) {
            return;
        }

        app(ShopifyMaintenanceRunLogger::class)->fail($log, $e->getMessage());
    }
}
