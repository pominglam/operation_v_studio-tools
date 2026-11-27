<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property array<string, string> $published_payload
 * @property string $published_payload_hash
 * @property \Illuminate\Support\Carbon|null $published_at
 * @property string|null $last_publish_error
 */
final class StorefrontSearchAliasPublication extends Model
{
    protected $fillable = [
        'published_payload',
        'published_payload_hash',
        'published_at',
        'last_publish_error',
    ];

    protected function casts(): array
    {
        return [
            'published_payload' => 'array',
            'published_at' => 'datetime',
        ];
    }
}
