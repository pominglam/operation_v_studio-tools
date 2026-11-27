<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\DAL\StorefrontSearchAliases\StorefrontSearchAliasRepository;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StorefrontSearchAliasUpdateRequest;
use App\Http\Resources\Api\V1\StorefrontSearchAliasResource;
use App\Services\Storefront\SearchAliases\Exceptions\StorefrontSearchAliasValidationException;
use App\Services\Storefront\SearchAliases\StorefrontSearchAliasCrudService;
use Illuminate\Http\JsonResponse;

final class StorefrontSearchAliasUpdateController extends Controller
{
    public function __construct(
        private readonly StorefrontSearchAliasRepository $aliases,
        private readonly StorefrontSearchAliasCrudService $crud,
    ) {}

    public function __invoke(StorefrontSearchAliasUpdateRequest $request, int $id): JsonResponse
    {
        $row = $this->aliases->findById($id);
        if ($row === null) {
            return response()->json(['message' => 'Search alias not found.'], 404);
        }

        try {
            $updated = $this->crud->update(
                row: $row,
                alias: (string) $request->validated('alias'),
                canonicalQuery: (string) $request->validated('canonical_query'),
                enabled: (bool) $request->boolean('enabled'),
                notes: $request->validated('notes'),
                destinationType: $request->validated('destination_type'),
                destinationValue: $request->validated('destination_value'),
            );
        } catch (StorefrontSearchAliasValidationException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json(['data' => new StorefrontSearchAliasResource($updated)]);
    }
}
