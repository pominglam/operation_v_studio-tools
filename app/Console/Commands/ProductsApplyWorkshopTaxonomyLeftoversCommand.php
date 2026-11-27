<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Products\WorkshopTaxonomyLeftoversApplyService;
use App\Services\Shopify\Admin\Write\ShopifyProductPushBySkusService;
use Illuminate\Console\Command;

final class ProductsApplyWorkshopTaxonomyLeftoversCommand extends Command
{
    protected $signature = 'products:apply-workshop-taxonomy-leftovers
        {--apply : Persist ERP title/taxonomy changes (default is dry-run)}
        {--push-shopify : Push affected SKUs to Shopify after a successful ERP apply}';

    protected $description = 'Applies Wave-1 workshop taxonomy leftovers (PT-RDB, B530, Gaahleri, GH-KS, ST-C2, MP-05) and merges barcode scraper into GS-0215.';

    public function handle(
        WorkshopTaxonomyLeftoversApplyService $applyService,
        ShopifyProductPushBySkusService $pushService,
    ): int {
        $apply = (bool) $this->option('apply');
        $pushShopify = (bool) $this->option('push-shopify');

        if ($pushShopify && ! $apply) {
            $this->error('--push-shopify requires --apply (update ERP first, then push).');

            return self::FAILURE;
        }

        $this->info($apply ? 'Applying workshop taxonomy leftovers…' : 'Dry-run (no changes will be saved)…');

        $result = $applyService->apply($apply);

        $this->line('');
        $this->info("Matched: {$result['matched']}");
        $this->info(($apply ? 'Updated' : 'Would update').": {$result['changed']}");
        if ($apply && $result['duplicate_merged']) {
            $this->info('Merged barcode SKU 6977151547019 qty into GS-0215.');
        }

        if ($result['preview'] !== []) {
            $this->line('');
            $this->table(
                ['SKU', 'Old name', 'New name', 'Type', 'Main', 'Dept', 'Mfr'],
                array_map(static fn (array $r): array => [
                    $r['sku'],
                    $r['old'],
                    $r['new'],
                    $r['type'],
                    $r['main_type'],
                    $r['department'],
                    $r['manufacturer'],
                ], $result['preview']),
            );
        }

        if (! $pushShopify) {
            return self::SUCCESS;
        }

        $skus = $result['push_skus'];
        if ($skus === []) {
            $this->warn('No ERP changes — skipped Shopify push.');

            return self::SUCCESS;
        }

        $this->line('');
        $this->info('Pushing SKUs to Shopify…');
        $pushRows = $pushService->push($skus);
        $this->table(['SKU', 'Action', 'Shopify GID', 'Tags'], array_map(static fn (array $row): array => [
            $row['sku'],
            $row['action'],
            $row['shopify_gid'],
            $row['tags'],
        ], $pushRows));

        foreach ($pushRows as $row) {
            if (($row['action'] ?? '') === 'error' || ($row['tags'] ?? '') === 'VERIFY_FAILED') {
                $this->error('Shopify push failed for one or more SKUs.');

                return self::FAILURE;
            }
        }

        return self::SUCCESS;
    }
}
