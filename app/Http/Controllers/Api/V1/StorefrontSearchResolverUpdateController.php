<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StorefrontSearchResolverUpdateRequest;
use App\Services\Storefront\SearchIntent\StorefrontSearchResolverSettingsService;
use App\Support\Storefront\StorefrontSearchResolverMode;
use Illuminate\Http\JsonResponse;

final class StorefrontSearchResolverUpdateController extends Controller
{
    public function __construct(
        private readonly StorefrontSearchResolverSettingsService $settings,
    ) {}

    public function __invoke(StorefrontSearchResolverUpdateRequest $request): JsonResponse
    {
        $mode = StorefrontSearchResolverMode::tryFromString($request->validated('active_mode'));
        $this->settings->upsert($mode, $request->user()?->email);

        return response()->json([
            'data' => $this->settings->toArray(),
        ]);
    }
}
