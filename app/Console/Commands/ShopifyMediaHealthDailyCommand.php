<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\DTOs\Shopify\ShopifyMediaHealthProductIssueDTO;
use App\Services\Shopify\Admin\Media\ShopifyProductMediaDailyCatalogRepairService;
use App\Services\Shopify\Admin\Media\ShopifyProductMediaHealthScanService;
use Illuminate\Console\Command;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'shopify:media-health-daily')]
final class ShopifyMediaHealthDailyCommand extends Command
{
    protected $signature = 'shopify:media-health-daily
        {--dry-run : Scan and list count mismatches without queueing repair}';

    protected $description = 'Daily: compare ERP vs Shopify image counts catalog-wide and queue images-only replace for mismatches.';

    public function handle(
        ShopifyProductMediaDailyCatalogRepairService $daily,
        ShopifyProductMediaHealthScanService $scan,
    ): int {
        if (! (bool) config('shopify.media_health.daily_catalog_repair_enabled', true)) {
            $this->comment('SHOPIFY_MEDIA_HEALTH_DAILY_ENABLED is false; skipping.');

            return self::SUCCESS;
        }

        $bar = $this->output->createProgressBar($scan->catalogCandidates()->count());
        $bar->start();

        $result = $daily->run((bool) $this->option('dry-run'), static function () use ($bar): void {
            $bar->advance();
        });

        $bar->finish();
        $this->newLine(2);

        $this->table(['metric', 'value'], [
            ['scanned', (string) $result['scanned']],
            ['skipped', (string) $result['skipped']],
            ['candidates', (string) $result['candidates']],
            ['capped', (string) $result['capped']],
            ['queued', (string) $result['queued']],
            ['skipped_cooldown', (string) $result['skipped_cooldown']],
            ['batch_id', $result['batch_id'] !== '' ? $result['batch_id'] : '(none)'],
        ]);

        foreach ($result['issues'] as $issue) {
            if (! $issue instanceof ShopifyMediaHealthProductIssueDTO) {
                continue;
            }

            $this->line(sprintf(
                '  %s expected=%d ready=%d failed=%d processing=%d handle=%s',
                $issue->sku,
                $issue->expectedImages,
                $issue->readyImages,
                $issue->failedImages,
                $issue->processingImages,
                $issue->handle,
            ));
        }

        return self::SUCCESS;
    }
}
