<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\Plamod\RunPlamodFutureArrivalCheckJob;
use App\Services\Plamod\PlamodFutureArrivalCheckService;
use Illuminate\Console\Command;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'plamod:future-arrivals-check')]
final class PlamodFutureArrivalsCheckCommand extends Command
{
    protected $signature = 'plamod:future-arrivals-check {--sync : Run in this process instead of queueing}';

    protected $description = 'Poll Plamod Future Arrivals; email once per new batch and queue in-stock refresh.';

    public function handle(PlamodFutureArrivalCheckService $check): int
    {
        if ($this->option('sync')) {
            $result = $check->runScheduledCheck();
            $this->table(['metric', 'value'], [
                ['listed', (string) $result->listed],
                ['new', (string) $result->newCount],
                ['notified', (string) $result->notified],
                ['refresh_queued', $result->refreshQueued ? 'yes' : 'no'],
            ]);
            foreach ($result->newBatches as $batch) {
                $this->line(($batch['batch_key'] ?? '').' — '.($batch['name'] ?? ''));
            }
            foreach ($result->errors as $error) {
                $this->warn($error);
            }

            return self::SUCCESS;
        }

        RunPlamodFutureArrivalCheckJob::dispatch();
        $this->info('Queued Plamod future arrivals check.');

        return self::SUCCESS;
    }
}
