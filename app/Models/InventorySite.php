<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $uuid
 * @property string $name
 * @property string|null $notes
 * @property int|null $lines_count
 * @property int|null $units_count
 */
final class InventorySite extends Model
{
    protected $table = 'inventory_sites';

    /** @var array<int, string> */
    protected $fillable = [
        'uuid',
        'name',
        'notes',
    ];

    protected static function booted(): void
    {
        self::creating(function (self $site): void {
            if (($site->uuid ?? '') === '') {
                $site->uuid = (string) Str::uuid();
            }
        });

        self::saving(function (self $site): void {
            foreach (['lines_count', 'units_count'] as $aggregate) {
                if (array_key_exists($aggregate, $site->getAttributes())) {
                    unset($site->{$aggregate});
                }
            }
        });
    }

    /** @return HasMany<InventoryPlacement> */
    public function placements(): HasMany
    {
        return $this->hasMany(InventoryPlacement::class, 'inventory_site_id');
    }
}
