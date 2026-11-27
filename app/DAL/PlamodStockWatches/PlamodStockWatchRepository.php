<?php

declare(strict_types=1);

namespace App\DAL\PlamodStockWatches;

use App\Models\PlamodStockWatch;
use Illuminate\Support\Collection;

interface PlamodStockWatchRepository
{
    /**
     * @return Collection<int, PlamodStockWatch>
     */
    public function listAll(): Collection;

    /**
     * @return Collection<int, PlamodStockWatch>
     */
    public function listEnabled(): Collection;

    public function findByUuidOrFail(string $uuid): PlamodStockWatch;

    public function findBySku(string $sku): ?PlamodStockWatch;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): PlamodStockWatch;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(PlamodStockWatch $watch, array $attributes): PlamodStockWatch;

    public function delete(PlamodStockWatch $watch): void;
}
