<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\DTOs\Shopify\ShopifyMediaHealthProductIssueDTO;
use App\Services\Shopify\Admin\Media\ShopifyProductMediaHealthScanService;
use App\Services\Shopify\Admin\Media\ShopifyProductMediaRepairQueueService;
use Illuminate\Console\Command;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'shopify:media-health-check')]
final class ShopifyMediaHealthCheckCommand extends Command
{
    protected $signature = 'shopify:media-health-check
        {--full-catalog : Scan every ERP product with a handle and Shopify-enabled images}
        {--repair : Queue images-only Shopify repush for products that need repair}
        {--dry-run : Scan only; do not queue repairs}
        {--ignore-cooldown : Allow repair queue even if SKU was repaired recently}';

    protected $description = 'Scan Shopify product media health (failed/missing images) and optionally queue images-only repair.';

    public function handle(
        ShopifyProductMediaHealthScanService $scan,
        ShopifyProductMediaRepairQueueService $repairQueue,
    ): int {
        if (! $this->option('full-catalog')) {
            $this->error('Specify --full-catalog (manual catch-up / audit).');

            return self::FAILURE;
        }

        $candidates = $scan->catalogCandidates();
        $bar = $this->output->createProgressBar($candidates->count());
        $bar->start();

        $result = $scan->scanFullCatalog(static function () use ($bar): void {
            $bar->advance();
        });

        $bar->finish();
        $this->newLine(2);

        $needsRepair = $result->repairCandidates();
        $this->info(sprintf(
            'Scanned %d product(s); skipped %d; %d need repair.',
            $result->scanned,
            $result->skipped,
            count($needsRepair),
        ));

        foreach ($needsRepair as $issue) {
            $this->line($this->formatIssue($issue));
        }

        if (! $this->option('repair') || $this->option('dry-run') || $needsRepair === []) {
            return self::SUCCESS;
        }

        $uuids = array_map(static fn (ShopifyMediaHealthProductIssueDTO $row): string => $row->productUuid, $needsRepair);
        $queued = $repairQueue->queueImagesOnlyRepair($uuids, (bool) $this->option('ignore-cooldown'));

        $this->info(sprintf(
            'Queued %d images-only repair job(s). batch_id=%s skipped_cooldown=%d',
            $queued['queued'],
            $queued['batch_id'] !== '' ? $queued['batch_id'] : '(none)',
            $queued['skipped_cooldown'],
        ));

        return self::SUCCESS;
    }

    private function formatIssue(ShopifyMediaHealthProductIssueDTO $issue): string
    {
        return sprintf(
            '  %s ready=%d failed=%d processing=%d expected=%d handle=%s',
            $issue->sku,
            $issue->readyImages,
            $issue->failedImages,
            $issue->processingImages,
            $issue->expectedImages,
            $issue->handle,
        );
    }
}
