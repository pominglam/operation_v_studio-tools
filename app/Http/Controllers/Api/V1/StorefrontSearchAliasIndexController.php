<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\DAL\StorefrontSearchAliases\StorefrontSearchAliasRepository;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\StorefrontSearchAliasResource;
use App\Services\Storefront\SearchAliases\StorefrontSearchAliasPublicationStatusService;
use Illuminate\Http\JsonResponse;

final class StorefrontSearchAliasIndexController extends Controller
{
    public function __construct(
        private readonly StorefrontSearchAliasRepository $aliases,
        private readonly StorefrontSearchAliasPublicationStatusService $publicationStatus,
    ) {}

    public function __invoke(): JsonResponse
    {
        return response()->json([
            'data' => StorefrontSearchAliasResource::collection($this->aliases->listAll()),
            'publication' => $this->publicationStatus->status(),
        ]);
    }
}
