<?php

declare(strict_types=1);

namespace App\DAL\StorefrontSearchAliases;

use App\Models\StorefrontSearchAlias;
use Illuminate\Support\Collection;

final class EloquentStorefrontSearchAliasRepository implements StorefrontSearchAliasRepository
{
    public function listAll(): Collection
    {
        return StorefrontSearchAlias::query()
            ->orderBy('alias_key')
            ->get();
    }

    public function listEnabled(): Collection
    {
        return StorefrontSearchAlias::query()
            ->where('enabled', true)
            ->orderBy('alias_key')
            ->get();
    }

    public function findById(int $id): ?StorefrontSearchAlias
    {
        return StorefrontSearchAlias::query()->find($id);
    }

    public function findByAliasKey(string $aliasKey): ?StorefrontSearchAlias
    {
        return StorefrontSearchAlias::query()
            ->where('alias_key', $aliasKey)
            ->first();
    }

    public function create(array $attributes): StorefrontSearchAlias
    {
        $row = new StorefrontSearchAlias($attributes);
        $row->save();

        return $row->fresh() ?? $row;
    }

    public function update(StorefrontSearchAlias $alias, array $attributes): StorefrontSearchAlias
    {
        $alias->fill($attributes);
        $alias->save();

        return $alias->fresh() ?? $alias;
    }

    public function delete(StorefrontSearchAlias $alias): void
    {
        $alias->delete();
    }
}
