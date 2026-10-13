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
 * @property int $product_id
 * @property string $sku
 * @property string|null $product_name
 * @property int $quantity
 */
final class InventoryPlacementLine extends Model
{
    protected $table = 'inventory_placement_lines';

    /** @var array<int, string> */
    protected $fillable = [
        'uuid',
        'inventory_placement_id',
        'product_id',
        'sku',
        'product_name',
        'quantity',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'quantity' => 'integer',
    ];

    protected static function booted(): void
    {
        self::creating(function (self $line): void {
            if (($line->uuid ?? '') === '') {
                $line->uuid = (string) Str::uuid();
            }
        });
    }

    /** @return BelongsTo<InventoryPlacement, InventoryPlacementLine> */
    public function placement(): BelongsTo
    {
        return $this->belongsTo(InventoryPlacement::class, 'inventory_placement_id');
    }

    /** @return BelongsTo<Product, InventoryPlacementLine> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
