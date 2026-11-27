<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Storefront\SearchAliases\Exceptions\StorefrontSearchAliasPublishException;
use App\Services\Storefront\SearchAliases\StorefrontSearchAliasPublicationStatusService;
use App\Services\Storefront\SearchAliases\StorefrontSearchAliasPublishService;
use Illuminate\Http\JsonResponse;

final class StorefrontSearchAliasPublishController extends Controller
{
    public function __construct(
        private readonly StorefrontSearchAliasPublishService $publish,
        private readonly StorefrontSearchAliasPublicationStatusService $publicationStatus,
    ) {}

    public function __invoke(): JsonResponse
    {
        try {
            $result = $this->publish->publish();
        } catch (StorefrontSearchAliasPublishException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'publication' => $this->publicationStatus->status(),
            ], 502);
        }

        return response()->json([
            'payload' => $result['payload'],
            'theme_ids' => $result['theme_ids'],
            'published_at' => $result['published_at'],
            'publication' => $this->publicationStatus->status(),
        ]);
    }
}
