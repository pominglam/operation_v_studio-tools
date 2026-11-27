<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\MaintenanceScheduledTaskResource;
use App\Services\Maintenance\MaintenanceScheduledTasksStatusService;
use Illuminate\Http\JsonResponse;

final class MaintenanceScheduledTasksShowController extends Controller
{
    public function __invoke(MaintenanceScheduledTasksStatusService $status): JsonResponse
    {
        $snapshot = $status->snapshot();

        return response()->json([
            'data' => [
                'scheduler_timezone' => $snapshot['scheduler_timezone'],
                'tasks' => MaintenanceScheduledTaskResource::collection(collect($snapshot['tasks'])),
            ],
        ]);
    }
}
