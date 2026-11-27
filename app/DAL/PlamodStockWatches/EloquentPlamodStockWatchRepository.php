<?php

declare(strict_types=1);

namespace App\DAL\PlamodStockWatches;

use App\Models\PlamodStockWatch;
use Illuminate\Support\Collection;

final class EloquentPlamodStockWatchRepository implements PlamodStockWatchRepository
{
    /** @return Collection<int, PlamodStockWatch> */
    public function listAll(): Collection
    {
        return PlamodStockWatch::query()
            ->orderByDesc('enabled')
            ->orderBy('plamod_sku')
            ->get();
    }

    /** @return Collection<int, PlamodStockWatch> */
    public function listEnabled(): Collection
    {
        return PlamodStockWatch::query()
            ->where('enabled', true)
            ->orderBy('plamod_sku')
            ->get();
    }

    public function findByUuidOrFail(string $uuid): PlamodStockWatch
    {
        return PlamodStockWatch::query()->where('uuid', $uuid)->firstOrFail();
    }

    public function findBySku(string $sku): ?PlamodStockWatch
    {
        return PlamodStockWatch::query()->where('plamod_sku', $sku)->first();
    }

    /** @param  array<string, mixed>  $attributes */
    public function create(array $attributes): PlamodStockWatch
    {
        return PlamodStockWatch::query()->create($attributes);
    }

    /** @param  array<string, mixed>  $attributes */
    public function update(PlamodStockWatch $watch, array $attributes): PlamodStockWatch
    {
        $watch->fill($attributes);
        $watch->save();

        return $watch->refresh();
    }

    public function delete(PlamodStockWatch $watch): void
    {
        $watch->delete();
    }
}
