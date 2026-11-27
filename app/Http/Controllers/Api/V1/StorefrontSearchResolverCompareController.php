<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Storefront\SearchIntent\StorefrontSearchIntentRegressionService;
use Illuminate\Http\JsonResponse;

final class StorefrontSearchResolverCompareController extends Controller
{
    public function __construct(
        private readonly StorefrontSearchIntentRegressionService $regression,
    ) {}

    public function __invoke(): JsonResponse
    {
        return response()->json([
            'data' => $this->regression->runResolverCompareRegression(),
        ]);
    }
}
