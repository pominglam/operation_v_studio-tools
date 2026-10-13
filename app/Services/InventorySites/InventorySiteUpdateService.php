<?php

declare(strict_types=1);

namespace App\Services\InventorySites;

use App\DAL\InventorySites\InventorySiteRepository;
use App\Models\InventorySite;

final class InventorySiteUpdateService
{
    public function __construct(
        private readonly InventorySiteRepository $sites,
    ) {}

    /**
     * @param  array{name?: string, notes?: string|null}  $patch
     */
    public function update(string $uuid, array $patch): InventorySite
    {
        $site = $this->sites->findByUuidOrFail($uuid);

        if (array_key_exists('name', $patch)) {
            $name = trim((string) $patch['name']);
            $site->name = $name;
            foreach ($site->placements as $placement) {
                $placement->place = $name;
                $placement->save();
            }
        }

        if (array_key_exists('notes', $patch)) {
            $notes = is_string($patch['notes']) ? trim($patch['notes']) : '';
            $site->notes = $notes !== '' ? $notes : null;
        }

        $this->sites->save($site);

        return $this->sites->findByUuidOrFail($uuid);
    }
}
