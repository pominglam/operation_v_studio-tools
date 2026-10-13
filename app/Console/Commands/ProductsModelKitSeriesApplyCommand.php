<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\DTOs\Products\ModelKitSeriesPatchDTO;
use App\Models\Product;
use App\Services\Products\ModelKitSeriesApplyService;
use Illuminate\Console\Command;

final class ProductsModelKitSeriesApplyCommand extends Command
{
    protected $signature = 'products:model-kit-series-apply
        {file=storage/app/model-kit-series-approved.json : JSON array of {sku, series, note?}}
        {--dry-run : Print changes without saving ERP or pushing Shopify}';

    protected $description = 'Apply operator-approved model-kit series patches from JSON, then push affected SKUs to Shopify';

    public function handle(ModelKitSeriesApplyService $apply): int
    {
        $path = (string) $this->argument('file');
        if (! is_file($path)) {
            $this->error("File not found: {$path}");
            $this->line('Run products:model-kit-series-audit first, copy model-kit-series-approved.template.json → model-kit-series-approved.json, edit, then apply.');

            return self::FAILURE;
        }

        $raw = file_get_contents($path);
        if ($raw === false) {
            $this->error("Could not read: {$path}");

            return self::FAILURE;
        }

        /** @var mixed $decoded */
        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            $this->error('JSON must be an array of {sku, series, note?} objects');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        /** @var list<ModelKitSeriesPatchDTO> $patches */
        $patches = [];

        foreach ($decoded as $index => $entry) {
            if (! is_array($entry)) {
                $this->warn("Skipping index {$index}: not an object");

                continue;
            }

            $sku = isset($entry['sku']) ? trim((string) $entry['sku']) : '';
            if ($sku === '' || ! array_key_exists('series', $entry)) {
                $this->warn("Skipping index {$index}: sku and series key required");

                continue;
            }

            $seriesRaw = $entry['series'];
            $series = $seriesRaw === null ? null : trim((string) $seriesRaw);
            if ($series === '') {
                $series = null;
            }

            $note = isset($entry['note']) ? trim((string) $entry['note']) : '';

            $product = Product::query()->where('sku', $sku)->first();
            if ($product === null) {
                $this->error("MISSING SKU: {$sku}");

                continue;
            }

            $before = trim((string) ($product->series ?? ''));
            $beforeLabel = $before !== '' ? $before : 'null';
            $afterLabel = $series ?? 'null';
            $this->line("{$sku}: ".($note !== '' ? $note : 'series update'));
            $this->line("  series: {$beforeLabel} → {$afterLabel}");

            $patches[] = new ModelKitSeriesPatchDTO(
                sku: $sku,
                series: $series,
                reason: $note !== '' ? $note : 'approved json',
            );
        }

        if ($patches === []) {
            $this->warn('No rows to apply.');

            return self::SUCCESS;
        }

        if ($dryRun) {
            $this->info('Dry run — no ERP or Shopify writes.');

            return self::SUCCESS;
        }

        $result = $apply->applyPatches($patches, false, true);
        $this->info('Pushed '.count($result['push_skus']).' SKU(s) to Shopify…');
        $this->line("Success: {$result['shopify_succeeded']}");
        $this->line("Failed: {$result['shopify_failed']}");
        foreach ($result['errors'] as $error) {
            $this->error("  {$error}");
        }

        $this->info('Re-run: php artisan products:model-kit-series-audit');

        return $result['errors'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
