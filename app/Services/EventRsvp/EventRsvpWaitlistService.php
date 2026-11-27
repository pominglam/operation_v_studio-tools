<?php

declare(strict_types=1);

namespace App\Services\EventRsvp;

use App\DAL\EventRsvp\EventRsvpOpeningRepository;
use App\DAL\EventRsvp\EventRsvpWaitlistRepository;
use App\Mail\EventRsvpWaitlistAdminNotifyMail;
use App\Mail\EventRsvpWaitlistApprovedCustomerMail;
use App\Models\EventRsvpWaitlistEntry;
use App\Services\EventRsvp\Exceptions\EventRsvpCapacityException;
use App\Support\EventRsvp\EventRsvpClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;

final class EventRsvpWaitlistService
{
    public function __construct(
        private readonly EventRsvpOpeningRepository $openings,
        private readonly EventRsvpWaitlistRepository $waitlist,
        private readonly EventRsvpSettingsService $settings,
        private readonly EventRsvpReservationService $reservations,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function submit(string $openingUuid, array $payload): EventRsvpWaitlistEntry
    {
        $opening = $this->openings->findByUuidOrFail($openingUuid);

        $entry = $this->waitlist->create([
            'event_rsvp_opening_id' => $opening->id,
            'shopify_customer_gid' => (string) $payload['shopify_customer_gid'],
            'customer_email' => (string) $payload['customer_email'],
            'customer_display_name' => $payload['customer_display_name'] ?? null,
            'party_size' => (int) $payload['party_size'],
            'preferred_starts_at' => isset($payload['preferred_starts_at'])
                ? CarbonImmutable::parse((string) $payload['preferred_starts_at'], EventRsvpClock::timezone())
                : null,
            'preferred_ends_at' => isset($payload['preferred_ends_at'])
                ? CarbonImmutable::parse((string) $payload['preferred_ends_at'], EventRsvpClock::timezone())
                : null,
            'customer_notes' => $payload['customer_notes'] ?? null,
            'status' => EventRsvpWaitlistEntry::STATUS_PENDING,
        ]);

        $this->notifyAdmins($entry);

        return $entry;
    }

    /**
     * @param  array{starts_at: string, ends_at: string, reviewed_by?: string|null}  $payload
     */
    public function approve(EventRsvpWaitlistEntry $entry, array $payload): EventRsvpWaitlistEntry
    {
        if ($entry->status !== EventRsvpWaitlistEntry::STATUS_PENDING) {
            throw new EventRsvpCapacityException('Waitlist entry is not pending.');
        }

        $opening = $entry->opening;
        $reservation = $this->reservations->createFromStaffApproval($opening->uuid, [
            'shopify_customer_gid' => $entry->shopify_customer_gid,
            'customer_email' => $entry->customer_email,
            'customer_display_name' => $entry->customer_display_name,
            'party_size' => $entry->party_size,
            'starts_at' => $payload['starts_at'],
            'ends_at' => $payload['ends_at'],
        ]);

        $updated = $this->waitlist->update($entry, [
            'status' => EventRsvpWaitlistEntry::STATUS_APPROVED,
            'approved_reservation_id' => $reservation->id,
            'reviewed_at' => EventRsvpClock::now(),
            'reviewed_by' => $payload['reviewed_by'] ?? null,
        ]);

        Mail::to($entry->customer_email)->send(new EventRsvpWaitlistApprovedCustomerMail($updated, $reservation));

        return $updated;
    }

    public function reject(EventRsvpWaitlistEntry $entry, ?string $reviewedBy = null): EventRsvpWaitlistEntry
    {
        if ($entry->status !== EventRsvpWaitlistEntry::STATUS_PENDING) {
            throw new EventRsvpCapacityException('Waitlist entry is not pending.');
        }

        return $this->waitlist->update($entry, [
            'status' => EventRsvpWaitlistEntry::STATUS_REJECTED,
            'reviewed_at' => EventRsvpClock::now(),
            'reviewed_by' => $reviewedBy,
        ]);
    }

    private function notifyAdmins(EventRsvpWaitlistEntry $entry): void
    {
        $settings = $this->settings->getOrCreate();
        $emails = $settings->waitlist_admin_emails ?? [];
        if ($emails === []) {
            $emails = config('event_rsvp.waitlist.admin_notify_emails', []);
        }

        foreach ($emails as $email) {
            if (is_string($email) && trim($email) !== '') {
                Mail::to(trim($email))->send(new EventRsvpWaitlistAdminNotifyMail($entry));
            }
        }
    }
}
