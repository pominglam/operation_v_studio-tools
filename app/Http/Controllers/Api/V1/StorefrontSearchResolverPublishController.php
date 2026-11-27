<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Storefront\SearchAliases\StorefrontSearchAliasPublishService;
use Illuminate\Http\JsonResponse;

final class StorefrontSearchResolverPublishController extends Controller
{
    public function __construct(
        private readonly StorefrontSearchAliasPublishService $searchPublish,
    ) {}

    public function __invoke(): JsonResponse
    {
        $result = $this->searchPublish->publish();

        return response()->json([
            'data' => [
                'theme_ids' => $result['theme_ids'],
                'published_at' => $result['published_at'],
            ],
        ]);
    }
}
