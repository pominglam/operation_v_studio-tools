<?php

declare(strict_types=1);

namespace App\Services\InventoryPlacements;

use App\DAL\InventoryPlacements\InventoryPlacementRepository;
use App\Models\InventoryPlacement;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final class InventoryPlacementQueryService
{
    public function __construct(
        private readonly InventoryPlacementRepository $placements,
    ) {}

    public function paginate(int $perPage): LengthAwarePaginator
    {
        return $this->placements->paginate($perPage);
    }

    public function findByUuidOrFail(string $uuid): InventoryPlacement
    {
        return $this->placements->findByUuidOrFail($uuid);
    }
}
