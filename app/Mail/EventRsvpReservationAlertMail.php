<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\EventRsvpReservation;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

final class EventRsvpReservationAlertMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    /**
     * @param  'created'|'cancelled'|'staff_cancelled'  $action
     */
    public function __construct(
        public readonly EventRsvpReservation $reservation,
        public readonly string $action,
    ) {}

    public function envelope(): Envelope
    {
        $subject = match ($this->action) {
            'cancelled', 'staff_cancelled' => '[Operation V] Table reservation cancelled',
            default => '[Operation V] Table reservation created',
        };

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        return new Content(
            text: 'mail.event-rsvp-reservation-alert',
        );
    }
}
