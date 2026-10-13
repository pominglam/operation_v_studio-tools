<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Products\ProductTaxonomyReclassifyService;
use Illuminate\Console\Command;

final class ProductsTaxonomyReclassifyCommand extends Command
{
    protected $signature = 'products:taxonomy-reclassify
        {--run-id= : Optional research run id; defaults to latest completed run}
        {--patterns=keychain,figures,dspiae-mp,dspiae-xsc,racing-miku-nipper,rg-zaku,plamax-mari,approved-finished-figures,approved-option-accessories,cutting-mat-supplies,panel-liner,reusable-workshop-tools,published-department-mismatch,published-taxonomy-drift,semantic-final-cleanup : Comma-separated pattern groups to scan}
        {--include-overridden : Reclassify matching operator-overridden rows as well as verified rows}
        {--no-auto-approve : Leave reclassified rows in proposed status}';

    protected $description = 'Re-open verified taxonomy rows and add matching products missing from the latest run';

    public function handle(ProductTaxonomyReclassifyService $reclassify): int
    {
        $runId = $this->option('run-id');
        $parsedRunId = is_numeric($runId) ? (int) $runId : null;
        $patterns = array_values(array_filter(array_map(
            static fn (string $pattern): string => trim($pattern),
            explode(',', (string) $this->option('patterns')),
        )));

        $result = $reclassify->reclassifyVerifiedMismatches(
            $parsedRunId,
            $patterns,
            ! (bool) $this->option('no-auto-approve'),
            (bool) $this->option('include-overridden'),
        );

        $this->info("Queued mismatches: {$result['queued']}");
        $this->info("Reclassified: {$result['refreshed']}");
        $this->info("Added to latest run: {$result['created']}");
        $this->info("Auto-verified: {$result['approved']}");
        $this->info("Skipped: {$result['skipped']}");
        $this->info("Failed: {$result['failed']}");

        return $result['failed'] === 0 ? self::SUCCESS : self::FAILURE;
    }
}
