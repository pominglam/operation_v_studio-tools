<?php

declare(strict_types=1);

namespace App\Services\Storefront\SearchAliases;

use App\DAL\StorefrontSearchAliases\StorefrontSearchAliasRepository;
use App\Models\StorefrontSearchAlias;

final class StorefrontSearchAliasCrudService
{
    public function __construct(
        private readonly StorefrontSearchAliasRepository $aliases,
        private readonly StorefrontSearchAliasValidationService $validation,
    ) {}

    public function create(
        string $alias,
        string $canonicalQuery,
        bool $enabled,
        ?string $notes,
        ?string $destinationType = null,
        ?string $destinationValue = null,
    ): StorefrontSearchAlias {
        $normalized = $this->validation->normalizeAttributes(
            $alias,
            $canonicalQuery,
            $destinationType,
            $destinationValue,
        );
        $this->validation->assertUniqueAliasKey($normalized['alias_key']);

        $row = $this->aliases->create([
            'alias' => $normalized['alias'],
            'alias_key' => $normalized['alias_key'],
            'canonical_query' => $normalized['canonical_query'],
            'destination_type' => $normalized['destination_type'],
            'destination_value' => $normalized['destination_value'],
            'enabled' => $enabled,
            'notes' => $this->trimNotes($notes),
        ]);

        $this->validation->assertNoAliasLoop($row, $row->alias_key, $row->canonical_query);

        return $row;
    }

    public function update(
        StorefrontSearchAlias $row,
        string $alias,
        string $canonicalQuery,
        bool $enabled,
        ?string $notes,
        ?string $destinationType = null,
        ?string $destinationValue = null,
    ): StorefrontSearchAlias {
        $normalized = $this->validation->normalizeAttributes(
            $alias,
            $canonicalQuery,
            $destinationType,
            $destinationValue,
        );
        $this->validation->assertUniqueAliasKey($normalized['alias_key'], $row->id);

        $updated = $this->aliases->update($row, [
            'alias' => $normalized['alias'],
            'alias_key' => $normalized['alias_key'],
            'canonical_query' => $normalized['canonical_query'],
            'destination_type' => $normalized['destination_type'],
            'destination_value' => $normalized['destination_value'],
            'enabled' => $enabled,
            'notes' => $this->trimNotes($notes),
        ]);

        $this->validation->assertNoAliasLoop($updated, $updated->alias_key, $updated->canonical_query);

        return $updated;
    }

    public function delete(StorefrontSearchAlias $row): void
    {
        $this->aliases->delete($row);
    }

    private function trimNotes(?string $notes): ?string
    {
        if ($notes === null) {
            return null;
        }
        $trimmed = trim($notes);

        return $trimmed === '' ? null : $trimmed;
    }
}
