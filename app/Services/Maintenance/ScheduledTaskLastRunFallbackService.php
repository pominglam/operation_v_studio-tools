<?php

declare(strict_types=1);

namespace App\Services\Maintenance;

use App\DAL\Maintenance\DatabaseBackupRepository;
use App\DAL\Shopify\ShopifySyncStateRepository;
use App\Services\Shopify\Admin\ShopifyOpsStatusService;
use App\Services\Shopify\Admin\ShopifySettingsService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

final class ScheduledTaskLastRunFallbackService
{
    public function __construct(
        private readonly ShopifySyncStateRepository $syncState,
        private readonly DatabaseBackupRepository $backups,
    ) {}

    /**
     * @return array{at: string, outcome: string}|null
     */
    public function resolve(string $taskKey): ?array
    {
        return match ($taskKey) {
            'shopify:orders-reconcile-if-due' => $this->orderReconcileFallback(),
            'shopify:inventory-pull-to-products-daily' => $this->shopifySyncLogFinished(
                ShopifyOpsStatusService::SYNC_KEY_INVENTORY_PULL,
            ),
            'shopify:media-repair-from-logs-hourly' => $this->lastLogLineMatching(
                storage_path('logs/shopify-'.now()->format('Y-m-d').'.log'),
                'shopify.media_health.hourly_log_scan',
            ),
            'shopify:media-health-daily' => $this->lastLogLineMatching(
                storage_path('logs/shopify-'.now()->format('Y-m-d').'.log'),
                'shopify.media_health.daily_catalog_scan',
            ),
            'db:backup-daily', 'db:backup-daily-host' => $this->lastScheduledBackup(),
            'db:backup-purge-weekly' => null,
            default => null,
        };
    }

    /**
     * @return array{at: string, outcome: string}|null
     */
    private function orderReconcileFallback(): ?array
    {
        $dispatch = Cache::get('shopify:orders_reconcile:last_dispatch');
        if (is_string($dispatch)) {
            return ['at' => Carbon::parse($dispatch)->toIso8601String(), 'outcome' => 'success'];
        }

        $state = $this->syncState->findByKey(ShopifySettingsService::SYNC_KEY_ORDERS);
        $anchor = $state?->last_success_at ?? $state?->last_run_started_at;
        if ($anchor === null) {
            return null;
        }

        return ['at' => $anchor->toIso8601String(), 'outcome' => 'success'];
    }

    /**
     * @return array{at: string, outcome: string}|null
     */
    private function shopifySyncLogFinished(string $syncKey): ?array
    {
        /** @var \App\Models\Shopify\ShopifySyncLog|null $log */
        $log = \App\Models\Shopify\ShopifySyncLog::query()
            ->where('sync_key', $syncKey)
            ->whereIn('status', ['completed', 'failed'])
            ->orderByDesc('id')
            ->first();

        if ($log?->finished_at === null) {
            return null;
        }

        return [
            'at' => $log->finished_at->toIso8601String(),
            'outcome' => $log->status === 'failed' ? 'failed' : 'success',
        ];
    }

    /**
     * @return array{at: string, outcome: string}|null
     */
    private function lastScheduledBackup(): ?array
    {
        foreach ($this->backups->listRecent(limit: 30) as $row) {
            if ($row->created_by === 'system') {
                return [
                    'at' => ($row->created_at ?? now())->toIso8601String(),
                    'outcome' => 'success',
                ];
            }
        }

        return null;
    }

    /**
     * @return array{at: string, outcome: string}|null
     */
    private function lastLogLineMatching(string $path, string $needle): ?array
    {
        if (! is_readable($path)) {
            return null;
        }

        $lines = $this->tailLines($path, 400);
        for ($i = count($lines) - 1; $i >= 0; $i--) {
            $line = $lines[$i];
            if (! str_contains($line, $needle)) {
                continue;
            }
            if (preg_match('/^\[([^\]]+)\]/', $line, $matches) !== 1) {
                continue;
            }

            return [
                'at' => Carbon::parse($matches[1])->toIso8601String(),
                'outcome' => 'success',
            ];
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function tailLines(string $path, int $maxLines): array
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return [];
        }

        $buffer = '';
        $chunkSize = 8192;
        fseek($handle, 0, SEEK_END);
        $pos = ftell($handle);
        while ($pos > 0 && substr_count($buffer, "\n") <= $maxLines) {
            $read = min($chunkSize, $pos);
            $pos -= $read;
            fseek($handle, $pos);
            $buffer = fread($handle, $read).$buffer;
        }
        fclose($handle);

        $lines = explode("\n", trim($buffer));

        return array_slice($lines, -$maxLines);
    }
}
