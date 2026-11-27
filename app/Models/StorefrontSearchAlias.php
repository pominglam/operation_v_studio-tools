<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $alias
 * @property string $alias_key
 * @property string $canonical_query
 * @property string|null $destination_type
 * @property string|null $destination_value
 * @property bool $enabled
 * @property string|null $notes
 */
final class StorefrontSearchAlias extends Model
{
    protected $fillable = [
        'alias',
        'alias_key',
        'canonical_query',
        'destination_type',
        'destination_value',
        'enabled',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
        ];
    }
}
