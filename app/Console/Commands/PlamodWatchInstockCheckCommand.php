<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\Plamod\RunPlamodStockWatchCheckJob;
use App\Services\Plamod\PlamodStockWatchCheckFailureNotifier;
use App\Services\Plamod\PlamodStockWatchCheckService;
use Illuminate\Console\Command;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'plamod:watch-instock-check')]
final class PlamodWatchInstockCheckCommand extends Command
{
    protected $signature = 'plamod:watch-instock-check {--sync : Run in this process instead of queueing}';

    protected $description = 'Check enabled Plamod stock watches and email when a PDP becomes in stock.';

    public function handle(
        PlamodStockWatchCheckService $check,
        PlamodStockWatchCheckFailureNotifier $failureNotifier,
    ): int {
        if ($this->option('sync')) {
            $result = $check->runScheduledCheck();
            $this->table(['metric', 'value'], [
                ['checked', (string) $result->checked],
                ['notified', (string) $result->notified],
                ['skipped', (string) $result->skipped],
            ]);
            foreach ($result->errors as $error) {
                $this->warn(($error['sku'] !== '' ? $error['sku'] : '(unknown)').': '.$error['message']);
            }
            $failureNotifier->notifyIfNeeded($result);

            return self::SUCCESS;
        }

        RunPlamodStockWatchCheckJob::dispatch();
        $this->info('Queued Plamod stock watch check.');

        return self::SUCCESS;
    }
}
