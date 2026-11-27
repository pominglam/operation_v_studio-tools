<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $event_uuid
 * @property string $session_uuid
 * @property string $event_type
 * @property string $raw_query
 * @property string|null $shopify_q
 * @property int|null $results_count
 * @property string|null $resolver_strategy
 * @property array<string, mixed>|null $resolver_payload
 * @property string|null $destination_path
 * @property string|null $product_handle
 * @property int|null $click_position
 * @property string|null $source
 * @property \Illuminate\Support\Carbon|null $created_at
 */
final class StorefrontSearchTelemetryEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'event_uuid',
        'session_uuid',
        'event_type',
        'raw_query',
        'shopify_q',
        'results_count',
        'resolver_strategy',
        'resolver_payload',
        'destination_path',
        'product_handle',
        'click_position',
        'source',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'resolver_payload' => 'array',
            'results_count' => 'integer',
            'click_position' => 'integer',
            'created_at' => 'datetime',
        ];
    }
}
