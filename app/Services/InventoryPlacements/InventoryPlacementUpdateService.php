<?php

declare(strict_types=1);

namespace App\Services\InventoryPlacements;

use App\DAL\InventoryPlacements\InventoryPlacementRepository;
use App\Models\InventoryPlacement;
use App\Services\InventoryPlacements\Exceptions\InventoryPlacementException;
use Carbon\CarbonImmutable;

final class InventoryPlacementUpdateService
{
    public function __construct(
        private readonly InventoryPlacementRepository $placements,
    ) {}

    /**
     * @param  array{place?: string, placed_at?: CarbonImmutable, notes?: string|null}  $patch
     */
    public function update(string $uuid, array $patch): InventoryPlacement
    {
        $placement = $this->placements->findByUuidOrFail($uuid);
        if (! $placement->isOpen()) {
            throw new InventoryPlacementException('Closed hold events cannot be edited.');
        }

        if (array_key_exists('place', $patch)) {
            $place = trim((string) $patch['place']);
            if ($place === '') {
                throw new InventoryPlacementException('Place is required.');
            }
            $placement->place = $place;
        }

        if (array_key_exists('placed_at', $patch) && $patch['placed_at'] instanceof CarbonImmutable) {
            $placement->placed_at = $patch['placed_at'];
        }

        if (array_key_exists('notes', $patch)) {
            $notes = is_string($patch['notes']) ? trim($patch['notes']) : '';
            $placement->notes = $notes !== '' ? $notes : null;
        }

        $this->placements->save($placement);

        return $this->placements->findByUuidOrFail($uuid);
    }
}
