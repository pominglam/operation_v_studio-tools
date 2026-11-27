<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Products\ProductBandaiCatalogTaxonomyApplyService;
use Illuminate\Console\Command;

final class ProductsApplyBandaiCatalogTaxonomyCommand extends Command
{
    protected $signature = 'products:apply-bandai-catalog-taxonomy
        {--dry-run : Report fills only; do not write}
        {--apply : Write empty manufacturer/department (and Action Base accessory_kind) from Bandai catalog rules}';

    protected $description = 'Fill empty Bandai manufacturer/department from catalog rules (vendor/supplier unchanged; Gundam Assemble skipped)';

    public function handle(ProductBandaiCatalogTaxonomyApplyService $service): int
    {
        $apply = (bool) $this->option('apply');
        $dryRun = (bool) $this->option('dry-run') || ! $apply;

        if ($apply && $this->option('dry-run')) {
            $this->error('Use either --dry-run or --apply, not both.');

            return self::FAILURE;
        }

        if (! $apply && ! $this->option('dry-run')) {
            $this->warn('Defaulting to --dry-run. Pass --apply to write.');
            $dryRun = true;
        }

        $stats = $service->apply(dryRun: $dryRun);

        $this->table(
            ['Metric', 'Count'],
            [
                ['Mode', $dryRun ? 'dry-run' : 'apply'],
                ['Scanned', (string) $stats['scanned']],
                ['Would update / updated', (string) $stats['updated']],
                ['Skipped Gundam Assemble', (string) $stats['skipped_assemble']],
                ['Skipped no Bandai hint', (string) $stats['skipped_no_hint']],
                ['Skipped no empty fields', (string) $stats['skipped_no_empty_fields']],
            ],
        );

        if ($stats['by_kind'] !== []) {
            $this->info('By kind:');
            foreach ($stats['by_kind'] as $kind => $count) {
                $this->line("  {$kind}: {$count}");
            }
        }

        return self::SUCCESS;
    }
}
