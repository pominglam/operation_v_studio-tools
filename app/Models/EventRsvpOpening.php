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
 * @property int|null $store_event_id
 * @property string $title
 * @property \Illuminate\Support\Carbon $event_date
 * @property \Illuminate\Support\Carbon $starts_at
 * @property \Illuminate\Support\Carbon $ends_at
 * @property int $seat_capacity
 * @property int|null $walk_in_seats
 * @property int $hold_buffer_minutes
 * @property int $max_party_size
 * @property int|null $max_duration_minutes
 * @property int|null $max_reservations_per_customer
 * @property string $booking_mode
 * @property bool $accept_new_bookings
 * @property string|null $staff_notes
 * @property int|null $confirmed_reservations_count Runtime withCount on list queries
 * @property int|null $confirmed_seats_reserved Runtime withSum(party_size) on list queries
 */
final class EventRsvpOpening extends Model
{
    public const string MODE_DRAFT = 'draft';

    public const string MODE_BETA = 'beta';

    public const string MODE_PUBLIC = 'public';

    public const string MODE_CLOSED = 'closed';

    /** @var array<int, string> */
    protected $fillable = [
        'uuid',
        'store_event_id',
        'title',
        'event_date',
        'starts_at',
        'ends_at',
        'seat_capacity',
        'walk_in_seats',
        'hold_buffer_minutes',
        'max_party_size',
        'max_duration_minutes',
        'max_reservations_per_customer',
        'booking_mode',
        'accept_new_bookings',
        'staff_notes',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'event_date' => 'date',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'accept_new_bookings' => 'boolean',
        ];
    }

    /** @return BelongsTo<StoreEvent, EventRsvpOpening> */
    public function storeEvent(): BelongsTo
    {
        return $this->belongsTo(StoreEvent::class, 'store_event_id');
    }

    /** @return HasMany<EventRsvpReservation> */
    public function reservations(): HasMany
    {
        return $this->hasMany(EventRsvpReservation::class, 'event_rsvp_opening_id');
    }

    protected static function booted(): void
    {
        self::creating(function (self $opening): void {
            if (($opening->uuid ?? '') === '') {
                $opening->uuid = (string) Str::uuid();
            }
        });
    }
}
