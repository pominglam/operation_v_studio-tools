<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $uuid
 * @property int|null $inventory_site_id
 * @property string $place
 * @property \Illuminate\Support\Carbon $placed_at
 * @property string|null $notes
 * @property string $status
 * @property \Illuminate\Support\Carbon|null $closed_at
 * @property int|null $lines_count
 * @property int|null $units_count
 */
final class InventoryPlacement extends Model
{
    public const string STATUS_OPEN = 'open';

    public const string STATUS_CLOSED = 'closed';

    protected $table = 'inventory_placements';

    /** @var array<int, string> */
    protected $fillable = [
        'uuid',
        'inventory_site_id',
        'place',
        'placed_at',
        'notes',
        'status',
        'closed_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'placed_at' => 'datetime',
        'closed_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        self::creating(function (self $placement): void {
            if (($placement->uuid ?? '') === '') {
                $placement->uuid = (string) Str::uuid();
            }
            if (($placement->status ?? '') === '') {
                $placement->status = self::STATUS_OPEN;
            }
        });

        self::saving(function (self $placement): void {
            // withCount / withSum aliases must never be written back to the table.
            foreach (['lines_count', 'units_count'] as $aggregate) {
                if (array_key_exists($aggregate, $placement->getAttributes())) {
                    unset($placement->{$aggregate});
                }
            }
        });
    }

    /** @return BelongsTo<InventorySite, InventoryPlacement> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(InventorySite::class, 'inventory_site_id');
    }

    /** @return HasMany<InventoryPlacementLine> */
    public function lines(): HasMany
    {
        return $this->hasMany(InventoryPlacementLine::class, 'inventory_placement_id');
    }

    /** @return HasMany<InventoryPlacementApplication> */
    public function applications(): HasMany
    {
        return $this->hasMany(InventoryPlacementApplication::class, 'inventory_placement_id');
    }

    public function isOpen(): bool
    {
        return $this->status === self::STATUS_OPEN;
    }
}
