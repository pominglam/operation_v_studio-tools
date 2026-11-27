<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Products\HighConfidenceManufacturerBackfillService;
use App\Services\Shopify\Admin\Write\ShopifyPublicVendorBackfillService;
use Illuminate\Console\Command;

final class ApplyHighConfidenceManufacturerBackfillCommand extends Command
{
    private const EXPECTED_COUNT = 13;

    protected $signature = 'products:apply-high-confidence-manufacturer-backfill
        {--audit=storage/app/opv-manufacturer-gap-audit.json : Path to Phase 3D audit JSON}
        {--dry-run : Print planned ERP changes only}
        {--skip-shopify : ERP only; skip Vendor backfill}';

    protected $description = 'Apply Phase 3D high-confidence ERP manufacturer backfill (13 SKUs) and sync Shopify Vendor';

    public function handle(
        HighConfidenceManufacturerBackfillService $manufacturerBackfill,
        ShopifyPublicVendorBackfillService $vendorBackfill,
    ): int {
        $auditPath = base_path((string) $this->option('audit'));
        $approved = $manufacturerBackfill->approvedRowsFromAuditFile($auditPath);

        if (count($approved) !== self::EXPECTED_COUNT) {
            $this->error('Expected '.self::EXPECTED_COUNT.' high-confidence rows; found '.count($approved).'.');

            return self::FAILURE;
        }

        $this->info('Approved high-confidence manufacturer backfill ('.count($approved).' SKUs):');
        $this->table(
            ['SKU', 'Current (ERP)', 'Proposed', 'Evidence'],
            array_map(static function (array $row): array {
                $product = \App\Models\Product::query()->where('sku', '=', $row['sku'])->first();
                $current = $product instanceof \App\Models\Product
                    ? (is_string($product->manufacturer) && trim($product->manufacturer) !== '' ? trim($product->manufacturer) : '(empty)')
                    : '(missing)';

                $evidence = $row['evidence'];
                if (mb_strlen($evidence) > 72) {
                    $evidence = mb_substr($evidence, 0, 72).'…';
                }

                return [$row['sku'], $current, $row['proposed_manufacturer'], $evidence];
            }, $approved),
        );

        if ($this->option('dry-run')) {
            $this->comment('Dry run — no ERP or Shopify writes.');

            return self::SUCCESS;
        }

        $applied = $manufacturerBackfill->apply($approved);
        $this->info('ERP manufacturer updated: '.count($applied).'/'.self::EXPECTED_COUNT);
        $this->table(['SKU', 'Before', 'After'], array_map(
            static fn (array $r): array => [$r['sku'], $r['before'] ?? '(empty)', $r['after']],
            $applied,
        ));

        if ($this->option('skip-shopify')) {
            return self::SUCCESS;
        }

        $skus = array_column($approved, 'sku');
        $vendorResult = $vendorBackfill->applyForSkus($skus);
        $this->info('Shopify Vendor backfill for same SKUs:');
        $this->table(
            ['Metric', 'Count'],
            [
                ['Attempted', $vendorResult['attempted']],
                ['Updated', $vendorResult['updated']],
                ['Skipped (already correct)', $vendorResult['skipped']],
                ['Errors', count($vendorResult['errors'])],
            ],
        );
        foreach ($vendorResult['errors'] as $error) {
            $this->warn($error);
        }

        return $vendorResult['errors'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
