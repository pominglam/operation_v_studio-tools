<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Shopify\Admin\Write\ShopifyLegacyCollectionRetirementService;
use App\Support\Products\Storefront\ModelKitShelfCatalog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

final class ShopifyRetireLegacy30mmArmoredCoreCollectionCommand extends Command
{
    private const string LEGACY = '30mm-armored-core';

    private const string CANONICAL = '30-minutes-armored-core';

    protected $signature = 'shopify:retire-legacy-30mm-armored-core-collection
        {--dry-run : Report current state only; no Shopify writes}';

    protected $description = 'Phase 4D: 301 redirect and delete legacy /collections/30mm-armored-core only';

    public function handle(ShopifyLegacyCollectionRetirementService $retirement): int
    {
        $baseUrl = rtrim((string) config('storefront_classification.storefront_base_url', 'https://operationvstudio.com'), '/');
        $dryRun = (bool) $this->option('dry-run');

        if (array_key_exists(self::LEGACY, ModelKitShelfCatalog::shelves())) {
            $this->error(self::LEGACY.' is in ModelKitShelfCatalog — aborting to protect ERP shelf.');

            return self::FAILURE;
        }

        if (! array_key_exists(self::CANONICAL, ModelKitShelfCatalog::shelves())) {
            $this->error(self::CANONICAL.' missing from ModelKitShelfCatalog — aborting.');

            return self::FAILURE;
        }

        $this->info('Legacy handle is Shopify-only; canonical handle is ERP-provisioned (mk:line:30mm_armored_core).');
        $this->info('Does NOT touch /collections/gunpla.');
        $this->newLine();

        $legacySnap = $retirement->snapshotByHandle(self::LEGACY);
        $canonicalSnap = $retirement->snapshotByHandle(self::CANONICAL);

        $this->table(
            ['Role', 'Handle', 'Shopify GID', 'Products (Admin)', 'Storefront HTTP'],
            [
                [
                    'legacy',
                    self::LEGACY,
                    $legacySnap['gid'] ?? '—',
                    $legacySnap['product_count'] ?? '—',
                    $this->probeStorefront($baseUrl.'/collections/'.self::LEGACY),
                ],
                [
                    'canonical',
                    self::CANONICAL,
                    $canonicalSnap['gid'] ?? '—',
                    $canonicalSnap['product_count'] ?? '—',
                    $this->probeStorefront($baseUrl.'/collections/'.self::CANONICAL),
                ],
            ],
        );

        if ($dryRun) {
            $this->comment('Dry run — no redirects or deletes.');

            return self::SUCCESS;
        }

        $gid = $legacySnap['gid'];
        if (! is_string($gid) || $gid === '') {
            $this->warn('Legacy collection not found — ensuring redirect only.');
        } else {
            $redirectId = $retirement->ensureRedirect(self::LEGACY, self::CANONICAL);
            $this->info("Redirect {$redirectId}: /collections/".self::LEGACY.' → /collections/'.self::CANONICAL);

            $retirement->deleteCollectionByGid($gid);
            $this->info('Deleted collection '.self::LEGACY." ({$gid})");
        }

        if (! is_string($gid) || $gid === '') {
            $retirement->ensureRedirect(self::LEGACY, self::CANONICAL);
        }

        $this->newLine();
        $this->info('Post-change storefront probe:');
        $this->line('  /collections/'.self::LEGACY.': '.$this->probeRedirect($baseUrl.'/collections/'.self::LEGACY));
        $this->line('  /collections/'.self::CANONICAL.': '.$this->probeStorefront($baseUrl.'/collections/'.self::CANONICAL));
        $this->line('  /collections/gunpla (must stay 200): '.$this->probeStorefront($baseUrl.'/collections/gunpla'));

        return self::SUCCESS;
    }

    private function probeStorefront(string $url): string
    {
        try {
            $response = Http::timeout(25)->get($url);

            return (string) $response->status();
        } catch (\Throwable $e) {
            return 'error: '.$e->getMessage();
        }
    }

    private function probeRedirect(string $url): string
    {
        try {
            $response = Http::withOptions(['allow_redirects' => false])->timeout(25)->get($url);
            $status = $response->status();
            $location = $response->header('Location');

            return $location !== null ? "{$status} → {$location}" : (string) $status;
        } catch (\Throwable $e) {
            return 'error: '.$e->getMessage();
        }
    }
}
