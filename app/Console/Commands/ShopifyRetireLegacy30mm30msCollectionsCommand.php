<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Shopify\Admin\Write\ShopifyLegacyCollectionRetirementService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

final class ShopifyRetireLegacy30mm30msCollectionsCommand extends Command
{
    protected $signature = 'shopify:retire-legacy-30mm-30ms-collections
        {--dry-run : Report current state only; no Shopify writes}';

    protected $description = 'Phase 4B: 301 redirect and delete legacy /collections/30mm and /collections/30ms';

    public function handle(ShopifyLegacyCollectionRetirementService $retirement): int
    {
        $baseUrl = rtrim((string) config('storefront_classification.storefront_base_url', 'https://operationvstudio.com'), '/');
        $dryRun = (bool) $this->option('dry-run');

        $this->info('Legacy 30MM/30MS source: Shopify-only (not in ModelKitShelfCatalog). ERP shelf sync will NOT recreate these handles.');
        $this->newLine();

        $rows = [];
        foreach (ShopifyLegacyCollectionRetirementService::RETIREMENT_MAP as $legacy => $canonical) {
            $legacySnap = $retirement->snapshotByHandle($legacy);
            $canonicalSnap = $retirement->snapshotByHandle($canonical);
            $legacyHttp = $this->probeStorefront($baseUrl.'/collections/'.$legacy);
            $canonicalHttp = $this->probeStorefront($baseUrl.'/collections/'.$canonical);

            $rows[] = [
                'role' => 'legacy',
                'handle' => $legacy,
                'admin_gid' => $legacySnap['gid'] ?? '—',
                'products' => $legacySnap['product_count'] ?? '—',
                'storefront_http' => $legacyHttp,
                '→ canonical' => $canonical,
            ];
            $rows[] = [
                'role' => 'canonical',
                'handle' => $canonical,
                'admin_gid' => $canonicalSnap['gid'] ?? '—',
                'products' => $canonicalSnap['product_count'] ?? '—',
                'storefront_http' => $canonicalHttp,
                '→ canonical' => '—',
            ];
        }

        $this->table(
            ['Role', 'Handle', 'Shopify GID', 'Products (Admin)', 'Storefront HTTP', 'Maps to'],
            $rows,
        );

        if ($dryRun) {
            $this->comment('Dry run — no redirects or deletes.');

            return self::SUCCESS;
        }

        foreach (ShopifyLegacyCollectionRetirementService::RETIREMENT_MAP as $legacy => $canonical) {
            $snap = $retirement->snapshotByHandle($legacy);
            $gid = $snap['gid'];
            if (! is_string($gid) || $gid === '') {
                $this->warn("Legacy collection {$legacy} not found in Shopify — skipping delete; creating redirect anyway.");

                $retirement->ensureRedirect($legacy, $canonical);
                $this->info("Redirect ensured: /collections/{$legacy} → /collections/{$canonical}");

                continue;
            }

            $redirectId = $retirement->ensureRedirect($legacy, $canonical);
            $this->info("Redirect {$redirectId}: /collections/{$legacy} → /collections/{$canonical}");

            $retirement->deleteCollectionByGid($gid);
            $this->info("Deleted collection {$legacy} ({$gid})");
        }

        $this->newLine();
        $this->info('Post-change storefront probe (expect 301 on legacy):');
        foreach (ShopifyLegacyCollectionRetirementService::RETIREMENT_MAP as $legacy => $canonical) {
            $this->line("  /collections/{$legacy}: ".$this->probeRedirect($baseUrl.'/collections/'.$legacy));
            $this->line("  /collections/{$canonical}: ".$this->probeStorefront($baseUrl.'/collections/'.$canonical));
        }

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
