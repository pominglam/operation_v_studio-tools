<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreInventoryPlacementRequest;
use App\Http\Resources\Api\V1\InventoryPlacementResource;
use App\Services\InventoryPlacements\InventoryPlacementCreateService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

final class InventoryPlacementStoreController extends Controller
{
    public function __construct(
        private readonly InventoryPlacementCreateService $create,
    ) {}

    public function __invoke(StoreInventoryPlacementRequest $request): JsonResponse
    {
        $placement = $this->create->create(
            place: (string) $request->validated('place'),
            placedAt: CarbonImmutable::parse((string) $request->validated('placed_at'))->startOfDay(),
            notes: $request->validated('notes'),
        );

        return InventoryPlacementResource::make($placement)
            ->response()
            ->setStatusCode(201);
    }
}
