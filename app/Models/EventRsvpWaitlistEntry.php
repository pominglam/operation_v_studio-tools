<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $uuid
 * @property int $event_rsvp_opening_id
 * @property string $shopify_customer_gid
 * @property string $customer_email
 * @property string|null $customer_display_name
 * @property int $party_size
 * @property \Illuminate\Support\Carbon|null $preferred_starts_at
 * @property \Illuminate\Support\Carbon|null $preferred_ends_at
 * @property string|null $customer_notes
 * @property string $status
 * @property int|null $approved_reservation_id
 * @property \Illuminate\Support\Carbon|null $reviewed_at
 * @property string|null $reviewed_by
 */
final class EventRsvpWaitlistEntry extends Model
{
    public const string STATUS_PENDING = 'pending';

    public const string STATUS_APPROVED = 'approved';

    public const string STATUS_REJECTED = 'rejected';

    /** @var array<int, string> */
    protected $fillable = [
        'uuid',
        'event_rsvp_opening_id',
        'shopify_customer_gid',
        'customer_email',
        'customer_display_name',
        'party_size',
        'preferred_starts_at',
        'preferred_ends_at',
        'customer_notes',
        'status',
        'approved_reservation_id',
        'reviewed_at',
        'reviewed_by',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'preferred_starts_at' => 'datetime',
            'preferred_ends_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<EventRsvpOpening, EventRsvpWaitlistEntry> */
    public function opening(): BelongsTo
    {
        return $this->belongsTo(EventRsvpOpening::class, 'event_rsvp_opening_id');
    }

    /** @return BelongsTo<EventRsvpReservation, EventRsvpWaitlistEntry> */
    public function approvedReservation(): BelongsTo
    {
        return $this->belongsTo(EventRsvpReservation::class, 'approved_reservation_id');
    }

    protected static function booted(): void
    {
        self::creating(function (self $entry): void {
            if (($entry->uuid ?? '') === '') {
                $entry->uuid = (string) Str::uuid();
            }
        });
    }
}
