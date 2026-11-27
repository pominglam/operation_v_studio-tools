<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $sku
 * @property string $batch_key
 * @property string|null $offer_id
 * @property Carbon $last_seen_at
 */
final class PlamodFutureArrivalSku extends Model
{
    protected $fillable = [
        'sku',
        'batch_key',
        'offer_id',
        'last_seen_at',
    ];

    protected function casts(): array
    {
        return [
            'last_seen_at' => 'datetime',
        ];
    }
}
