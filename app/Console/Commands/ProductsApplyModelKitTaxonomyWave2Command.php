<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Products\ModelKitTaxonomyWave2ApplyService;
use App\Services\Shopify\Admin\Write\ShopifyProductPushBySkusService;
use Illuminate\Console\Command;

final class ProductsApplyModelKitTaxonomyWave2Command extends Command
{
    protected $signature = 'products:apply-model-kit-taxonomy-wave2
        {--apply : Persist ERP taxonomy changes (default is dry-run)}
        {--push-shopify : Push affected SKUs to Shopify after a successful ERP apply}
        {--preview=60 : Preview row limit}';

    protected $description = 'Applies Wave-2 model-kit/misc taxonomy leftovers (Beargguy, 30MM customize, non-kits → misc, etc). No new shelves.';

    public function handle(
        ModelKitTaxonomyWave2ApplyService $applyService,
        ShopifyProductPushBySkusService $pushService,
    ): int {
        $apply = (bool) $this->option('apply');
        $pushShopify = (bool) $this->option('push-shopify');
        $preview = max(0, (int) $this->option('preview'));

        if ($pushShopify && ! $apply) {
            $this->error('--push-shopify requires --apply.');

            return self::FAILURE;
        }

        $this->info($apply ? 'Applying Wave-2 model-kit taxonomy…' : 'Dry-run (no changes)…');
        $result = $applyService->apply($apply, $preview);

        $this->line('');
        $this->info("Matched: {$result['matched']}");
        $this->info(($apply ? 'Updated' : 'Would update').": {$result['changed']}");

        if ($result['preview'] !== []) {
            $this->line('');
            $this->table(
                ['SKU', 'Summary', 'Type', 'Dept', 'Grade', 'Line', 'Series'],
                array_map(static function (array $row): array {
                    $f = $row['fields'];

                    return [
                        $row['sku'],
                        $row['summary'],
                        $f['type'] ?? '',
                        $f['department'] ?? '',
                        $f['grade'] ?? '',
                        $f['product_line'] ?? '',
                        $f['series'] ?? '',
                    ];
                }, $result['preview']),
            );
            if ($result['changed'] > count($result['preview'])) {
                $this->warn('Preview truncated; '.$result['changed'].' total changes.');
            }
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
        $this->info('Pushing '.count($skus).' SKUs to Shopify…');
        $pushRows = $pushService->push($skus);
        $errors = 0;
        foreach ($pushRows as $row) {
            if (($row['action'] ?? '') === 'error' || ($row['tags'] ?? '') === 'VERIFY_FAILED') {
                $errors++;
                $this->error($row['sku'].' | '.$row['action'].' | '.$row['tags']);
            }
        }
        $this->info('Shopify push done. errors='.$errors.' / '.count($pushRows));

        return $errors > 0 ? self::FAILURE : self::SUCCESS;
    }
}
