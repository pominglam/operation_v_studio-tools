<?php

declare(strict_types=1);

namespace App\Support\Maintenance;

final class ScheduledTaskRegistry
{
    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            'shopify:orders-reconcile-if-due' => 'Shopify order reconcile (if due)',
            'store-preorders:close-expired-daily' => 'Close expired store preorders',
            'store-preorders:refresh-missing-photos-daily' => 'Refresh store preorder missing photos',
            'shopify:inventory-pull-to-products-daily' => 'Pull Shopify inventory → ERP available qty',
            'merchant-center:direct-feed-daily' => 'Merchant Center direct feed write',
            'storefront:model-kit-index-rebuild-daily' => 'Model kit storefront index rebuild + image health loop',
            'plamod:instock-sync-daily' => 'Plamod in-stock catalog sync',
            'store-preorders:close-missing-instock-daily' => 'Close store preorders missing in-stock',
            'plamod:preorders-sync-daily' => 'Plamod preorders sync',
            'plamod:watch-instock-check-every-two-hours' => 'Plamod stock watch in-stock check',
            'plamod:future-arrivals-check-hourly' => 'Plamod future arrivals check',
            'shopify:media-repair-from-logs-hourly' => 'Shopify media repair from logs',
            'shopify:media-health-daily' => 'Shopify media count audit + repair',
            'db:backup-daily' => 'Database backup (app scheduler)',
            'db:backup-purge-weekly' => 'Database backup retention purge',
            'db:backup-daily-host' => 'Database backup (host script)',
        ];
    }

    /**
     * @return callable(): bool|null keyed by task key; null means always on when scheduled
     */
    public static function enabledResolver(string $taskKey): ?callable
    {
        return match ($taskKey) {
            'shopify:media-repair-from-logs-hourly' => static fn (): bool => (bool) config(
                'shopify.media_health.hourly_log_repair_enabled',
                true,
            ),
            'shopify:media-health-daily' => static fn (): bool => (bool) config(
                'shopify.media_health.daily_catalog_repair_enabled',
                true,
            ),
            'db:backup-daily' => static fn (): bool => (bool) config('database_backup.schedule.enabled', true)
                && ! (bool) config('database_backup.schedule.host_orchestrator', false),
            'db:backup-purge-weekly' => static fn (): bool => (bool) config('database_backup.schedule.enabled', true),
            'db:backup-daily-host' => static fn (): bool => (bool) config('database_backup.schedule.enabled', true)
                && (bool) config('database_backup.schedule.host_orchestrator', false),
            default => null,
        };
    }
}
