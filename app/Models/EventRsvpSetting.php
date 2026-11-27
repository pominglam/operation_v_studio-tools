<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $default_seat_capacity
 * @property int $default_hold_buffer_minutes
 * @property int $default_max_party_size
 * @property int|null $default_max_duration_minutes
 * @property int|null $default_max_reservations_per_customer
 * @property string $storefront_page_slug
 * @property list<string>|null $waitlist_admin_emails
 */
final class EventRsvpSetting extends Model
{
    /** @var array<int, string> */
    protected $fillable = [
        'default_seat_capacity',
        'default_hold_buffer_minutes',
        'default_max_party_size',
        'default_max_duration_minutes',
        'default_max_reservations_per_customer',
        'storefront_page_slug',
        'waitlist_admin_emails',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'waitlist_admin_emails' => 'array',
        ];
    }
}
