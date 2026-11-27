<?php

declare(strict_types=1);

namespace App\Services\EventRsvp;

use App\Mail\EventRsvpReservationAlertMail;
use App\Models\EventRsvpReservation;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

final class EventRsvpReservationAlertNotifyService
{
    public function __construct(
        private readonly EventRsvpReservationAlertSettingsService $settings,
    ) {}

    public function notifyCreated(EventRsvpReservation $reservation): void
    {
        $this->send($reservation, 'created');
    }

    public function notifyCustomerCancelled(EventRsvpReservation $reservation): void
    {
        $this->send($reservation, 'cancelled');
    }

    public function notifyStaffCancelled(EventRsvpReservation $reservation): void
    {
        $this->send($reservation, 'staff_cancelled');
    }

    /**
     * @param  'created'|'cancelled'|'staff_cancelled'  $action
     */
    private function send(EventRsvpReservation $reservation, string $action): void
    {
        if (! $this->settings->notificationsEnabled()) {
            return;
        }

        $recipients = $this->settings->readEmails();
        if ($recipients === []) {
            Log::warning('event_rsvp.reservation_alert_skip_no_recipients', [
                'action' => $action,
                'uuid' => $reservation->uuid,
            ]);

            return;
        }

        try {
            $reservation->loadMissing('opening');
            Mail::to($recipients)->send(new EventRsvpReservationAlertMail($reservation, $action));
        } catch (Throwable $e) {
            Log::error('event_rsvp.reservation_alert_send_failed', [
                'action' => $action,
                'uuid' => $reservation->uuid,
                'message' => $e->getMessage(),
            ]);
        }
    }
}
