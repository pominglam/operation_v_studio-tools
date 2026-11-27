<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Jobs\Plamod\RunPlamodStockWatchCheckJob;
use Illuminate\Http\JsonResponse;

final class PlamodStockWatchRunCheckController extends Controller
{
    public function __invoke(): JsonResponse
    {
        RunPlamodStockWatchCheckJob::dispatch();

        return response()->json(['message' => 'Plamod stock watch check queued.']);
    }
}
