<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\MerchantCenter\DirectFeed\MerchantCenterDirectFeedService;
use Illuminate\Console\Command;

final class MerchantCenterDirectFeedCommand extends Command
{
    protected $signature = 'merchant-center:direct-feed
                            {--dry-run : Validate and report without writing}
                            {--write : Regenerate feed and write atomically to disk}';

    protected $description = 'Generate the Google Merchant Center direct product feed (initial batch + eligible model kits when enabled)';

    public function handle(MerchantCenterDirectFeedService $service): int
    {
        if ($this->option('dry-run') && $this->option('write')) {
            $this->error('Use either --dry-run or --write, not both.');

            return self::FAILURE;
        }

        if (! $this->option('dry-run') && ! $this->option('write')) {
            $this->error('Pass --dry-run or --write.');

            return self::FAILURE;
        }

        $write = (bool) $this->option('write');
        $report = $service->generateReport($write);

        $this->table(['Metric', 'Value'], [
            ['Membership rows', $report['approved_ids'] ?? 0],
            ['Records generated', $report['records_generated'] ?? 0],
            ['Duplicate g:id', $report['duplicate_ids'] ?? 0],
            ['In stock', $report['availability']['in_stock'] ?? 0],
            ['Out of stock', $report['availability']['out_of_stock'] ?? 0],
            ['Feed image resize cases', $report['image_resize_cases'] ?? 0],
            ['Valid XML', ($report['xml_valid'] ?? false) ? 'yes' : 'no'],
            ['Written', ($report['written'] ?? false) ? 'yes' : 'no'],
            ['Public URL', $report['public_url'] ?? ''],
        ]);

        foreach ($report['errors'] ?? [] as $error) {
            $this->warn(($error['sku'] ?? '?').': '.($error['reason'] ?? 'error'));
        }

        $expected = (int) ($report['approved_ids'] ?? 0);
        $ok = $expected > 0
            && ($report['records_generated'] ?? 0) === $expected
            && ($report['duplicate_ids'] ?? 1) === 0
            && ($report['errors'] ?? []) === []
            && ($report['xml_valid'] ?? false);

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
