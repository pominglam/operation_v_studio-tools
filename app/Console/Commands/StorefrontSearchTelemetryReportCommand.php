<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Storefront\SearchTelemetry\StorefrontSearchTelemetryReportService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

final class StorefrontSearchTelemetryReportCommand extends Command
{
    protected $signature = 'storefront:search-telemetry-report
                            {--days=7 : Include events since N days ago}
                            {--limit=30 : Max rows per section}
                            {--json : JSON output only}';

    protected $description = 'Summarize storefront search telemetry (zero-result and zero-click queries)';

    public function handle(StorefrontSearchTelemetryReportService $report): int
    {
        $days = max(1, (int) $this->option('days'));
        $since = Carbon::now('America/Toronto')->subDays($days)->startOfDay();
        $payload = $report->buildReport($since, (int) $this->option('limit'));

        if ($this->option('json')) {
            $this->line(json_encode($payload, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));

            return self::SUCCESS;
        }

        $this->info('Storefront search telemetry (since '.$payload['since'].')');
        $totals = $payload['totals'];
        $this->line(sprintf(
            'Events: submit=%d results=%d click=%d',
            $totals['submit'],
            $totals['results'],
            $totals['click'],
        ));

        $this->newLine();
        $this->comment('Zero-result queries (results_count = 0)');
        $this->printQueryTable($payload['zero_result_queries']);

        $this->newLine();
        $this->comment('Zero-click queries (results > 0, no click in session)');
        $this->printQueryTable($payload['zero_click_queries']);

        return self::SUCCESS;
    }

    /**
     * @param  list<array{raw_query: string, sessions: int, last_at: string|null}>  $rows
     */
    private function printQueryTable(array $rows): void
    {
        if ($rows === []) {
            $this->line('  (none)');

            return;
        }

        $this->table(
            ['raw_query', 'sessions', 'last_at'],
            array_map(
                static fn (array $row): array => [
                    $row['raw_query'],
                    (string) $row['sessions'],
                    $row['last_at'] ?? '—',
                ],
                $rows,
            ),
        );
    }
}
