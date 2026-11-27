<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Reports\ProductTaxonomyCensusService;
use Illuminate\Http\JsonResponse;

final class ProductTaxonomyCensusReportShowController extends Controller
{
    public function __invoke(ProductTaxonomyCensusService $service): JsonResponse
    {
        return response()->json([
            'data' => $service->report(),
        ]);
    }
}
