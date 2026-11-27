<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $batch_key
 * @property string|null $offer_id
 * @property string $name
 * @property Carbon|null $arrival_date
 * @property int|null $product_count
 * @property bool $is_bandai_hobby
 * @property string|null $source_url
 * @property Carbon|null $first_seen_at
 * @property Carbon|null $last_seen_at
 * @property Carbon|null $notified_at
 */
final class PlamodFutureArrivalBatch extends Model
{
    protected $fillable = [
        'batch_key',
        'offer_id',
        'name',
        'arrival_date',
        'product_count',
        'is_bandai_hobby',
        'source_url',
        'first_seen_at',
        'last_seen_at',
        'notified_at',
    ];

    protected function casts(): array
    {
        return [
            'arrival_date' => 'date',
            'product_count' => 'integer',
            'is_bandai_hobby' => 'boolean',
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'notified_at' => 'datetime',
        ];
    }
}
