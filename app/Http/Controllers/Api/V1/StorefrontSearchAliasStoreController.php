<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StorefrontSearchAliasStoreRequest;
use App\Http\Resources\Api\V1\StorefrontSearchAliasResource;
use App\Services\Storefront\SearchAliases\Exceptions\StorefrontSearchAliasValidationException;
use App\Services\Storefront\SearchAliases\StorefrontSearchAliasCrudService;
use Illuminate\Http\JsonResponse;

final class StorefrontSearchAliasStoreController extends Controller
{
    public function __construct(
        private readonly StorefrontSearchAliasCrudService $crud,
    ) {}

    public function __invoke(StorefrontSearchAliasStoreRequest $request): JsonResponse
    {
        try {
            $row = $this->crud->create(
                alias: (string) $request->validated('alias'),
                canonicalQuery: (string) $request->validated('canonical_query'),
                enabled: (bool) $request->boolean('enabled', true),
                notes: $request->validated('notes'),
                destinationType: $request->validated('destination_type'),
                destinationValue: $request->validated('destination_value'),
            );
        } catch (StorefrontSearchAliasValidationException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json(['data' => new StorefrontSearchAliasResource($row)], 201);
    }
}
