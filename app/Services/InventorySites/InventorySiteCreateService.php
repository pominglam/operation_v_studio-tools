<?php

declare(strict_types=1);

namespace App\Services\InventorySites;

use App\DAL\InventoryPlacements\InventoryPlacementRepository;
use App\DAL\InventorySites\InventorySiteRepository;
use App\Models\InventoryPlacement;
use App\Models\InventorySite;
use Carbon\CarbonImmutable;

final class InventorySiteCreateService
{
    public function __construct(
        private readonly InventorySiteRepository $sites,
        private readonly InventoryPlacementRepository $placements,
    ) {}

    public function create(string $name, ?string $notes): InventorySite
    {
        $trimmedName = trim($name);
        $trimmedNotes = is_string($notes) ? trim($notes) : '';

        $site = new InventorySite([
            'name' => $trimmedName,
            'notes' => $trimmedNotes !== '' ? $trimmedNotes : null,
        ]);
        $this->sites->create($site);

        $placement = new InventoryPlacement([
            'inventory_site_id' => (int) $site->id,
            'place' => $trimmedName,
            'placed_at' => CarbonImmutable::now()->startOfDay(),
            'notes' => $trimmedNotes !== '' ? $trimmedNotes : null,
            'status' => InventoryPlacement::STATUS_OPEN,
        ]);
        $this->placements->create($placement);

        return $this->sites->findByUuidOrFail((string) $site->uuid);
    }
}
