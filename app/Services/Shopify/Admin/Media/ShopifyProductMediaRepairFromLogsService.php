<?php

declare(strict_types=1);

namespace App\Services\Shopify\Admin\Media;

use App\Models\Product;
use Illuminate\Support\Facades\Log;

final class ShopifyProductMediaRepairFromLogsService
{
    public function __construct(
        private readonly ShopifyProductMediaRepairQueueService $repairQueue,
    ) {}

    /**
     * @return array{queued: int, batch_id: string, candidates: int, skipped_cooldown: int}
     */
    public function run(bool $dryRun = false): array
    {
        $uuids = $this->productUuidsFromRecentLogs();
        $uuids = $this->repairQueue->applyHourlyCap($uuids);
        $candidates = count($uuids);

        if ($dryRun || $uuids === []) {
            Log::channel('shopify')->info('shopify.media_health.hourly_log_scan', [
                'dry_run' => $dryRun,
                'candidates' => $candidates,
                'product_uuids' => $uuids,
            ]);

            return [
                'queued' => 0,
                'batch_id' => '',
                'candidates' => $candidates,
                'skipped_cooldown' => 0,
            ];
        }

        $result = $this->repairQueue->queueImagesOnlyRepair($uuids, false);

        Log::channel('shopify')->info('shopify.media_health.hourly_log_repair', [
            'candidates' => $candidates,
            'queued' => $result['queued'],
            'batch_id' => $result['batch_id'],
            'skipped_cooldown' => $result['skipped_cooldown'],
        ]);

        return [
            'queued' => $result['queued'],
            'batch_id' => $result['batch_id'],
            'candidates' => $candidates,
            'skipped_cooldown' => $result['skipped_cooldown'],
        ];
    }

    /**
     * @return list<string>
     */
    public function productUuidsFromRecentLogs(): array
    {
        $minutes = (int) config('shopify.media_health.log_lookback_minutes', 75);
        $cutoff = now()->subMinutes($minutes)->getTimestamp();
        $uuids = [];

        foreach ($this->logFiles() as $path) {
            $uuids = [...$uuids, ...$this->parseLogFile($path, $cutoff)];
        }

        $uuids = array_values(array_unique(array_filter($uuids)));

        return $this->filterExistingProductUuids($uuids);
    }

    /**
     * @return list<string>
     */
    private function logFiles(): array
    {
        $files = [
            storage_path('logs/laravel.log'),
            storage_path('logs/shopify.log'),
        ];

        return array_values(array_filter($files, static fn (string $path): bool => is_file($path) && is_readable($path)));
    }

    /**
     * @return list<string>
     */
    private function parseLogFile(string $path, int $cutoffUnix): array
    {
        $uuids = [];
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return [];
        }

        try {
            while (($line = fgets($handle)) !== false) {
                if (! $this->lineWithinCutoff($line, $cutoffUnix)) {
                    continue;
                }

                if (! $this->lineIndicatesMediaRepair($line)) {
                    continue;
                }

                if (preg_match('/"product_uuid"\s*:\s*"([0-9a-f-]{36})"/i', $line, $match) === 1) {
                    $uuids[] = $match[1];
                }
            }
        } finally {
            fclose($handle);
        }

        return $uuids;
    }

    private function lineWithinCutoff(string $line, int $cutoffUnix): bool
    {
        if (preg_match('/^\[(\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2})/', $line, $match) !== 1) {
            return true;
        }

        $parsed = strtotime($match[1]);

        return $parsed !== false && $parsed >= $cutoffUnix;
    }

    private function lineIndicatesMediaRepair(string $line): bool
    {
        if (str_contains($line, 'products.shopify_push.failed')) {
            return str_contains(strtolower($line), 'media')
                || str_contains($line, '429')
                || str_contains($line, 'Timed out waiting');
        }

        return str_contains($line, 'Shopify media')
            && str_contains(strtolower($line), 'failed');
    }

    /**
     * @param  list<string>  $uuids
     * @return list<string>
     */
    private function filterExistingProductUuids(array $uuids): array
    {
        if ($uuids === []) {
            return [];
        }

        return Product::query()
            ->whereIn('uuid', $uuids)
            ->pluck('uuid')
            ->map(static fn ($uuid): string => (string) $uuid)
            ->all();
    }
}
