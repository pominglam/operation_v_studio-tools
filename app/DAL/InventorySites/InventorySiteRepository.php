<?php

declare(strict_types=1);

namespace App\DAL\InventorySites;

use App\Models\InventorySite;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface InventorySiteRepository
{
    public function create(InventorySite $site): InventorySite;

    public function save(InventorySite $site): InventorySite;

    public function delete(InventorySite $site): void;

    public function paginate(int $perPage): LengthAwarePaginator;

    public function findByUuidOrFail(string $uuid): InventorySite;
}
