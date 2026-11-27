<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Shopify\Admin\Media\ShopifyProductMediaRepairFromLogsService;
use Illuminate\Console\Command;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'shopify:media-repair-from-logs')]
final class ShopifyMediaRepairFromLogsCommand extends Command
{
    protected $signature = 'shopify:media-repair-from-logs {--dry-run : List candidates without queueing repair}';

    protected $description = 'Hourly: queue images-only repair for SKUs found in recent Shopify push / media error logs.';

    public function handle(ShopifyProductMediaRepairFromLogsService $fromLogs): int
    {
        if (! (bool) config('shopify.media_health.hourly_log_repair_enabled', true)) {
            $this->comment('SHOPIFY_MEDIA_HEALTH_HOURLY_ENABLED is false; skipping.');

            return self::SUCCESS;
        }

        $result = $fromLogs->run((bool) $this->option('dry-run'));

        $this->table(['metric', 'value'], [
            ['candidates', (string) $result['candidates']],
            ['queued', (string) $result['queued']],
            ['skipped_cooldown', (string) $result['skipped_cooldown']],
            ['batch_id', $result['batch_id'] !== '' ? $result['batch_id'] : '(none)'],
        ]);

        return self::SUCCESS;
    }
}
