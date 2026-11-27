<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin array<string, mixed> */
final class MaintenanceScheduledTaskResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var array<string, mixed> $row */
        $row = $this->resource;

        return [
            'key' => $row['key'],
            'label' => $row['label'],
            'command' => $row['command'],
            'frequency' => $row['frequency'],
            'cron_expression' => $row['cron_expression'],
            'timezone' => $row['timezone'],
            'enabled' => (bool) $row['enabled'],
            'in_scheduler' => (bool) $row['in_scheduler'],
            'last_run_at' => $row['last_run_at'],
            'last_run_outcome' => $row['last_run_outcome'],
            'next_due_at' => $row['next_due_at'],
        ];
    }
}
