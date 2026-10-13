<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Products\ModelKitSeriesApplyService;
use App\Services\Products\ModelKitSeriesNormalizationService;
use Illuminate\Console\Command;

final class ProductsModelKitSeriesNormalizeCommand extends Command
{
    protected $signature = 'products:model-kit-series-normalize
        {--dry-run : List patches without ERP or Shopify writes}
        {--no-shopify : Save ERP only; skip Shopify push}
        {--sku= : Limit to one SKU}';

    protected $description = 'Apply operator-approved model-kit series normalization (bulk + SKU rules), then push tags to Shopify';

    public function handle(
        ModelKitSeriesNormalizationService $normalizer,
        ModelKitSeriesApplyService $apply,
    ): int {
        $dryRun = (bool) $this->option('dry-run');
        $skuFilter = $this->option('sku');
        $skuFilter = is_string($skuFilter) && trim($skuFilter) !== '' ? trim($skuFilter) : null;

        $patches = $normalizer->collectPatches($skuFilter);
        if ($patches === []) {
            $this->info('No series changes needed.');

            return self::SUCCESS;
        }

        $this->info('Planned patches: '.count($patches));
        foreach ($patches as $patch) {
            $seriesLabel = $patch->series ?? '(clear)';
            $lineSuffix = $patch->productLine !== null
                ? ' | product_line → '.($patch->productLine !== '' ? $patch->productLine : '(clear)')
                : '';
            $this->line("  {$patch->sku}: {$seriesLabel} — {$patch->reason}{$lineSuffix}");
        }

        if ($dryRun) {
            $this->info('Dry run — no ERP or Shopify writes.');

            return self::SUCCESS;
        }

        $result = $apply->applyPatches($patches, false, ! (bool) $this->option('no-shopify'));
        $this->info("ERP rows updated: {$result['applied']}");

        if (! (bool) $this->option('no-shopify')) {
            $this->line("Shopify push OK: {$result['shopify_succeeded']}");
            $this->line("Shopify push failed: {$result['shopify_failed']}");
        }

        foreach ($result['errors'] as $error) {
            $this->error($error);
        }

        $this->info('Re-run: php artisan products:model-kit-series-audit --no-fandom');

        return $result['errors'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
