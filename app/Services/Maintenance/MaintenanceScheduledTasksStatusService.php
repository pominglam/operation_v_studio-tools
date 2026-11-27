<?php

declare(strict_types=1);

namespace App\Services\Maintenance;

use App\Support\Maintenance\CronExpressionHumanizer;
use App\Support\Maintenance\ScheduledTaskLastRunCache;
use App\Support\Maintenance\ScheduledTaskRegistry;
use Cron\CronExpression;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;

final class MaintenanceScheduledTasksStatusService
{
    public function __construct(
        private readonly ScheduledTaskLastRunFallbackService $lastRunFallback,
    ) {}

    /**
     * @return array{
     *     scheduler_timezone: string,
     *     tasks: list<array<string, mixed>>
     * }
     */
    public function snapshot(): array
    {
        $this->ensureScheduleRegistered();

        $timezone = 'America/Toronto';
        $tasks = [];

        foreach (app(Schedule::class)->events() as $event) {
            $tasks[] = $this->mapEvent($event, $timezone);
        }

        $tasks = [...$tasks, ...$this->hostBackupRow($timezone)];
        usort($tasks, static fn (array $a, array $b): int => strcmp((string) $a['key'], (string) $b['key']));

        return [
            'scheduler_timezone' => $timezone,
            'tasks' => $tasks,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mapEvent(Event $event, string $defaultTimezone): array
    {
        $key = (string) ($event->description ?: $this->commandFromEvent($event));
        $tz = is_string($event->timezone) ? $event->timezone : $defaultTimezone;
        $expression = (string) ($event->expression ?? '* * * * *');
        $lastRun = ScheduledTaskLastRunCache::get($key) ?? $this->lastRunFallback->resolve($key);

        return $this->row(
            key: $key,
            command: $this->commandFromEvent($event),
            expression: $expression,
            timezone: $tz,
            lastRun: $lastRun,
            inScheduler: true,
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function hostBackupRow(string $timezone): array
    {
        if (! (bool) config('database_backup.schedule.host_orchestrator', false)) {
            return [];
        }

        $time = (string) config('database_backup.schedule.backup_time', '02:30');
        [$hour, $minute] = array_pad(explode(':', $time), 2, '0');
        $expression = sprintf('%d %d * * *', (int) $minute, (int) $hour);
        $key = 'db:backup-daily-host';
        $lastRun = ScheduledTaskLastRunCache::get($key) ?? $this->lastRunFallback->resolve($key);

        return [
            $this->row(
                key: $key,
                command: 'db:backup (host orchestrator)',
                expression: $expression,
                timezone: $timezone,
                lastRun: $lastRun,
                inScheduler: false,
            ),
        ];
    }

    /**
     * @param  array{at: string, outcome: string}|null  $lastRun
     * @return array<string, mixed>
     */
    private function row(
        string $key,
        string $command,
        string $expression,
        string $timezone,
        ?array $lastRun,
        bool $inScheduler,
    ): array {
        $enabledResolver = ScheduledTaskRegistry::enabledResolver($key);
        $enabled = $enabledResolver !== null ? $enabledResolver() : $inScheduler;
        $labels = ScheduledTaskRegistry::labels();

        $nextDue = null;
        try {
            $cron = new CronExpression($expression);
            $next = $cron->getNextRunDate('now', 0, false, $timezone);
            $nextDue = Carbon::instance($next)->toIso8601String();
        } catch (\Throwable) {
            $nextDue = null;
        }

        return [
            'key' => $key,
            'label' => $labels[$key] ?? $key,
            'command' => $command,
            'frequency' => CronExpressionHumanizer::summarize($expression, $timezone),
            'cron_expression' => $expression,
            'timezone' => $timezone,
            'enabled' => $enabled,
            'in_scheduler' => $inScheduler,
            'last_run_at' => $lastRun['at'] ?? null,
            'last_run_outcome' => $lastRun['outcome'] ?? null,
            'next_due_at' => $enabled ? $nextDue : null,
        ];
    }

    private function ensureScheduleRegistered(): void
    {
        if (app(Schedule::class)->events() !== []) {
            return;
        }

        $path = base_path('routes/schedule.php');
        if (is_file($path)) {
            require $path;
        }
    }

    private function commandFromEvent(Event $event): string
    {
        $command = (string) ($event->command ?? '');
        if (preg_match("/artisan'?\s+([^'\"\\s]+)/", $command, $matches) === 1) {
            return $matches[1];
        }

        if ($event->description !== null && $event->description !== '') {
            return (string) $event->description;
        }

        return 'scheduled callback';
    }
}
