<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Shopify\ShopifySyncLog;
use App\Services\Shopify\Admin\ShopifyMaintenanceDispatchService;
use App\Services\Shopify\Admin\ShopifyOpsStatusService;
use Illuminate\Console\Command;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'shopify:inventory-pull-to-products')]
final class ShopifyInventoryPullToProductsCommand extends Command
{
    protected $signature = 'shopify:inventory-pull-to-products';

    protected $description = 'Queue a Shopify inventory pull into products.available_qty (same as Maintenance).';

    public function handle(ShopifyMaintenanceDispatchService $dispatch): int
    {
        $alreadyActive = ShopifySyncLog::query()
            ->where('sync_key', ShopifyOpsStatusService::SYNC_KEY_INVENTORY_PULL)
            ->whereIn('status', ['queued', 'running'])
            ->whereNull('finished_at')
            ->exists();

        if ($alreadyActive) {
            $this->warn('Shopify inventory pull already queued or running; skipped.');

            return self::SUCCESS;
        }

        $log = $dispatch->queueInventoryPull();
        $this->info('Shopify inventory pull queued.');
        $this->line('sync_log_id: '.(string) $log->id);

        return self::SUCCESS;
    }
}
