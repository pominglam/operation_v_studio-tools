<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\InventoryPlacementResource;
use App\Services\InventoryPlacements\InventoryPlacementQueryService;

final class InventoryPlacementShowController extends Controller
{
    public function __construct(
        private readonly InventoryPlacementQueryService $placements,
    ) {}

    public function __invoke(string $id): InventoryPlacementResource
    {
        return InventoryPlacementResource::make(
            $this->placements->findByUuidOrFail($id),
        );
    }
}
