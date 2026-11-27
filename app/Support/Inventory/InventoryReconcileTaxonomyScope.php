<?php

declare(strict_types=1);

namespace App\Support\Inventory;

/**
 * Mid-level catalog scope for inventory-check reconcile (canonical taxonomy only).
 * Mirrors Inventory-by-type mid buckets: Gunpla grade families, product lines, shelves, etc.
 * Never reads legacy products.type / main_type / brand.
 */
final readonly class InventoryReconcileTaxonomyScope
{
    /**
     * @param  list<string>  $matchValues  Lowercase trimmed values compared to the match column
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $matchColumn,
        public array $matchValues,
    ) {}

    /**
     * @return array{key: string, label: string, match_column: string, match_values: list<string>}
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'match_column' => $this->matchColumn,
            'match_values' => $this->matchValues,
        ];
    }
}
