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
 * @property string|null $customer_email
 * @property string|null $customer_display_name
 * @property int $party_size
 * @property \Illuminate\Support\Carbon $starts_at
 * @property \Illuminate\Support\Carbon $ends_at
 * @property string $status
 * @property \Illuminate\Support\Carbon|null $cancelled_at
 * @property bool $agreement_accepted
 * @property \Illuminate\Support\Carbon|null $agreement_accepted_at
 * @property string|null $agreement_version
 * @property string|null $staff_notes
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string|null $loadedCustomerEmail Runtime JSON enrichment (not persisted).
 * @property string|null $loadedCustomerDisplayName Runtime JSON enrichment (not persisted).
 */
final class EventRsvpReservation extends Model
{
    public ?string $loadedCustomerEmail = null;

    public ?string $loadedCustomerDisplayName = null;

    public const string STATUS_CONFIRMED = 'confirmed';

    public const string STATUS_CANCELLED = 'cancelled';

    public const string STATUS_STAFF_CANCELLED = 'staff_cancelled';

    /** @var array<int, string> */
    protected $fillable = [
        'uuid',
        'event_rsvp_opening_id',
        'shopify_customer_gid',
        'customer_email',
        'customer_display_name',
        'party_size',
        'starts_at',
        'ends_at',
        'status',
        'cancelled_at',
        'agreement_accepted',
        'agreement_accepted_at',
        'agreement_version',
        'staff_notes',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'agreement_accepted' => 'boolean',
            'agreement_accepted_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<EventRsvpOpening, EventRsvpReservation> */
    public function opening(): BelongsTo
    {
        return $this->belongsTo(EventRsvpOpening::class, 'event_rsvp_opening_id');
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_CONFIRMED;
    }

    protected static function booted(): void
    {
        self::creating(function (self $reservation): void {
            if (($reservation->uuid ?? '') === '') {
                $reservation->uuid = (string) Str::uuid();
            }
        });
    }
}
