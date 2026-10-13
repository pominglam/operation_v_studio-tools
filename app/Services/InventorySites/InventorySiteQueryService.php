<?php

declare(strict_types=1);

namespace App\Services\InventorySites;

use App\DAL\InventorySites\InventorySiteRepository;
use App\Models\InventorySite;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final class InventorySiteQueryService
{
    public function __construct(
        private readonly InventorySiteRepository $sites,
    ) {}

    public function paginate(int $perPage): LengthAwarePaginator
    {
        return $this->sites->paginate($perPage);
    }

    public function findByUuidOrFail(string $uuid): InventorySite
    {
        return $this->sites->findByUuidOrFail($uuid);
    }
}
