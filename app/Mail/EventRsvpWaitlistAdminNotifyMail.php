<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\EventRsvpWaitlistEntry;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

final class EventRsvpWaitlistAdminNotifyMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly EventRsvpWaitlistEntry $entry,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: '[Operation V] Table space waitlist request',
        );
    }

    public function content(): Content
    {
        return new Content(
            text: 'mail.event-rsvp-waitlist-admin',
        );
    }
}
