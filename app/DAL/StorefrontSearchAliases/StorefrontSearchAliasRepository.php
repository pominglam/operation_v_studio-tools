<?php

declare(strict_types=1);

namespace App\DAL\StorefrontSearchAliases;

use App\Models\StorefrontSearchAlias;
use Illuminate\Support\Collection;

interface StorefrontSearchAliasRepository
{
    /** @return Collection<int, StorefrontSearchAlias> */
    public function listAll(): Collection;

    /** @return Collection<int, StorefrontSearchAlias> */
    public function listEnabled(): Collection;

    public function findById(int $id): ?StorefrontSearchAlias;

    public function findByAliasKey(string $aliasKey): ?StorefrontSearchAlias;

    public function create(array $attributes): StorefrontSearchAlias;

    public function update(StorefrontSearchAlias $alias, array $attributes): StorefrontSearchAlias;

    public function delete(StorefrontSearchAlias $alias): void;
}
