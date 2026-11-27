<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $uuid
 * @property string $plamod_sku
 * @property string $pdp_url
 * @property string|null $product_name
 * @property bool $enabled
 * @property string|null $last_stock_state
 * @property \Illuminate\Support\Carbon|null $last_checked_at
 * @property \Illuminate\Support\Carbon|null $notified_at
 * @property string|null $catalogProductName Runtime-only ERP title for API display.
 */
final class PlamodStockWatch extends Model
{
    /** @var array<int, string> */
    protected $fillable = [
        'uuid',
        'plamod_sku',
        'pdp_url',
        'product_name',
        'enabled',
        'last_stock_state',
        'last_checked_at',
        'notified_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'last_checked_at' => 'datetime',
            'notified_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        self::creating(function (self $watch): void {
            if (($watch->uuid ?? '') === '') {
                $watch->uuid = (string) Str::uuid();
            }
        });
    }
}
