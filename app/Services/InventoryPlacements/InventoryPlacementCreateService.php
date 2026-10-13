<?php

declare(strict_types=1);

namespace App\Services\InventoryPlacements;

use App\DAL\InventoryPlacements\InventoryPlacementRepository;
use App\Models\InventoryPlacement;
use Carbon\CarbonImmutable;

final class InventoryPlacementCreateService
{
    public function __construct(
        private readonly InventoryPlacementRepository $placements,
    ) {}

    public function create(string $place, CarbonImmutable $placedAt, ?string $notes): InventoryPlacement
    {
        $trimmedPlace = trim($place);
        $trimmedNotes = is_string($notes) ? trim($notes) : '';

        $placement = new InventoryPlacement([
            'place' => $trimmedPlace,
            'placed_at' => $placedAt,
            'notes' => $trimmedNotes !== '' ? $trimmedNotes : null,
            'status' => InventoryPlacement::STATUS_OPEN,
        ]);

        return $this->placements->create($placement);
    }
}
