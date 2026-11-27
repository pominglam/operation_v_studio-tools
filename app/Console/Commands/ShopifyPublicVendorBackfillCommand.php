<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Shopify\Admin\Write\ShopifyPublicVendorBackfillService;
use Illuminate\Console\Command;

final class ShopifyPublicVendorBackfillCommand extends Command
{
    protected $signature = 'shopify:public-vendor-backfill
        {--dry-run : Report eligible Vendor diffs only}
        {--phase= : Apply phase 1 sample or phase 2 full eligible backfill (1|2)}
        {--yes : Skip confirmation for phase 2}
        {--sku= : Optional comma-separated SKUs for a targeted apply}';

    protected $description = 'Align Shopify Vendor with ERP public manufacturer (schema Brand)';

    public function handle(ShopifyPublicVendorBackfillService $service): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $phase = $this->option('phase');
        $skuOption = $this->option('sku');

        if ($dryRun && ($phase !== null || $skuOption !== null)) {
            $this->error('Use --dry-run alone, or --phase / --sku for apply.');

            return self::FAILURE;
        }

        if ($dryRun) {
            $stats = $service->dryRun();
            $this->table(
                ['Metric', 'Count'],
                [
                    ['Total ERP products', $stats['total_products']],
                    ['With Shopify mirror', $stats['with_shopify_mirror']],
                    ['Verified manufacturer (resolver)', $stats['verified_manufacturer']],
                    ['Missing / unresolved manufacturer', $stats['missing_or_unresolved_manufacturer']],
                    ['Vendor already correct', $stats['vendor_already_correct']],
                    ['Vendor needs update', $stats['vendor_needs_update']],
                    ['No Shopify mirror', $stats['no_mirror']],
                ],
            );

            return self::SUCCESS;
        }

        if ($phase === '1') {
            $result = $service->applyForSkus(ShopifyPublicVendorBackfillService::PHASE1_SAMPLE_SKUS);
            $this->reportApply($result, 'Phase 1 sample');

            return $result['errors'] === [] ? self::SUCCESS : self::FAILURE;
        }

        if ($phase === '2') {
            if (! $this->option('yes') && ! $this->confirm('Apply Vendor backfill for ALL eligible products with verified manufacturer?')) {
                return self::SUCCESS;
            }

            $result = $service->applyAllEligible();
            $this->reportApply($result, 'Phase 2 full backfill');

            return $result['errors'] === [] ? self::SUCCESS : self::FAILURE;
        }

        if (is_string($skuOption) && trim($skuOption) !== '') {
            $skus = array_values(array_filter(array_map('trim', explode(',', $skuOption))));
            $result = $service->applyForSkus($skus);
            $this->reportApply($result, 'Targeted SKU apply');

            return $result['errors'] === [] ? self::SUCCESS : self::FAILURE;
        }

        $this->error('Pass --dry-run, --phase=1, --phase=2, or --sku=…');

        return self::FAILURE;
    }

    /**
     * @param  array{attempted: int, updated: int, skipped: int, errors: list<string>}  $result
     */
    private function reportApply(array $result, string $label): void
    {
        $this->info("{$label} complete.");
        $this->table(
            ['Metric', 'Count'],
            [
                ['Attempted', $result['attempted']],
                ['Updated', $result['updated']],
                ['Skipped', $result['skipped']],
                ['Errors', count($result['errors'])],
            ],
        );

        foreach ($result['errors'] as $line) {
            $this->warn($line);
        }
    }
}
