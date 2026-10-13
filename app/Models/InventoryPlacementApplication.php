<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $uuid
 * @property int $inventory_placement_id
 * @property int $inventory_check_id
 * @property string $mode
 * @property bool $synced_to_shopify
 * @property array<string, mixed>|null $result_json
 */
final class InventoryPlacementApplication extends Model
{
    public const string MODE_DROP_OFF = 'drop_off';

    public const string MODE_RETURN = 'return';

    protected $table = 'inventory_placement_applications';

    /** @var array<int, string> */
    protected $fillable = [
        'uuid',
        'inventory_placement_id',
        'inventory_check_id',
        'mode',
        'synced_to_shopify',
        'result_json',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'synced_to_shopify' => 'boolean',
        'result_json' => 'array',
    ];

    protected static function booted(): void
    {
        self::creating(function (self $application): void {
            if (($application->uuid ?? '') === '') {
                $application->uuid = (string) Str::uuid();
            }
        });
    }

    /** @return BelongsTo<InventoryPlacement, InventoryPlacementApplication> */
    public function placement(): BelongsTo
    {
        return $this->belongsTo(InventoryPlacement::class, 'inventory_placement_id');
    }

    /** @return BelongsTo<InventoryCheck, InventoryPlacementApplication> */
    public function inventoryCheck(): BelongsTo
    {
        return $this->belongsTo(InventoryCheck::class, 'inventory_check_id');
    }
}
