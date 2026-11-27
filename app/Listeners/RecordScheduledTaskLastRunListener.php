<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Support\Maintenance\ScheduledTaskLastRunCache;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Support\Carbon;

final class RecordScheduledTaskLastRunListener
{
    public function handleFinished(ScheduledTaskFinished $event): void
    {
        $this->record($event->task, 'success');
    }

    public function handleFailed(ScheduledTaskFailed $event): void
    {
        $this->record($event->task, 'failed');
    }

    private function record(\Illuminate\Console\Scheduling\Event $task, string $outcome): void
    {
        $key = (string) ($task->description ?? '');
        if ($key === '') {
            return;
        }

        ScheduledTaskLastRunCache::record($key, Carbon::now(), $outcome);
    }
}
