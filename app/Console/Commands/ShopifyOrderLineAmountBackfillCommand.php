<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Shopify\Admin\Orders\ShopifyOrderLineAmountBackfillService;
use Illuminate\Console\Command;

final class ShopifyOrderLineAmountBackfillCommand extends Command
{
    protected $signature = 'shopify:orders-backfill-line-amounts';

    protected $description = 'Re-fetch Shopify orders and persist discounted line totals on mirrored order lines.';

    public function handle(ShopifyOrderLineAmountBackfillService $backfill): int
    {
        $this->info('Backfilling Shopify order line shop amounts…');
        $summary = $backfill->backfillAll();
        $this->info(sprintf(
            'Upserted %d order(s) across %d page(s). Lines with amount: %d.',
            (int) ($summary['orders_upserted'] ?? 0),
            (int) ($summary['pages'] ?? 0),
            (int) ($summary['lines_with_amount'] ?? 0),
        ));

        return self::SUCCESS;
    }
}
