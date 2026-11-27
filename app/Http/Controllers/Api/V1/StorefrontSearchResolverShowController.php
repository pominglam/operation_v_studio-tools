<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Storefront\SearchIntent\StorefrontSearchResolverSettingsService;
use Illuminate\Http\JsonResponse;

final class StorefrontSearchResolverShowController extends Controller
{
    public function __construct(
        private readonly StorefrontSearchResolverSettingsService $settings,
    ) {}

    public function __invoke(): JsonResponse
    {
        return response()->json([
            'data' => $this->settings->toArray(),
        ]);
    }
}
