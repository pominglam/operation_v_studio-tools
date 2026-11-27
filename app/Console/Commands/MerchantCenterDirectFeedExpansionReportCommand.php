<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\MerchantCenter\DirectFeed\MerchantCenterDirectFeedMembershipService;
use Illuminate\Console\Command;

final class MerchantCenterDirectFeedExpansionReportCommand extends Command
{
    protected $signature = 'merchant-center:direct-feed-expansion-report';

    protected $description = 'Pre-publication report for model-kit direct feed expansion (existing batch + eligible model kits)';

    public function handle(MerchantCenterDirectFeedMembershipService $membership): int
    {
        if (! (bool) config('merchant_center.direct_feed.expand_model_kits', false)) {
            $this->warn('MERCHANT_CENTER_DIRECT_FEED_EXPAND_MODEL_KITS is false; only the initial batch is in scope.');

            return self::SUCCESS;
        }

        $report = $membership->expansionReport();

        $this->info('Current feed: '.($report['existing_feed'] ?? 0));
        $this->info('Additional eligible model kits: '.($report['additional_eligible_model_kits'] ?? 0));
        $this->info('Proposed new total: '.($report['proposed_total'] ?? 0));

        $avail = $report['additional_availability'] ?? [];
        $this->table(['Additional products', 'Count'], [
            ['In stock', $avail['in_stock'] ?? 0],
            ['Out of stock', $avail['out_of_stock'] ?? 0],
            ['Deposit preorders (eligible set)', 0],
            ['Invalid GTIN (eligible set)', 0],
            ['Ambiguous brand (eligible set)', 0],
            ['Missing price (eligible set)', 0],
            ['Missing image (eligible set)', 0],
            ['Unsafe descriptions (eligible set)', 0],
        ]);

        $this->info('Coverage by public brand (additional eligible only):');
        $brandRows = [];
        foreach ($report['coverage_by_brand'] ?? [] as $brand => $count) {
            $brandRows[] = [$brand, $count];
        }
        if ($brandRows === []) {
            $this->line('  (none)');
        } else {
            $this->table(['Brand', 'Count'], $brandRows);
        }

        $ex = $report['excluded_model_kits'] ?? [];
        $this->info('Excluded model kits (not in initial 100):');
        $this->table(['Reason bucket', 'Count'], [
            ['Preorder / deposit', $ex['preorder'] ?? 0],
            ['Identifier / GTIN', $ex['identifier'] ?? 0],
            ['Brand', $ex['brand'] ?? 0],
            ['Description', $ex['description'] ?? 0],
            ['Image', $ex['image'] ?? 0],
            ['Other', $ex['other'] ?? 0],
        ]);

        return self::SUCCESS;
    }
}
