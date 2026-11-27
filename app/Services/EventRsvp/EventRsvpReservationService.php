<?php

declare(strict_types=1);

namespace App\Services\EventRsvp;

use App\DAL\EventRsvp\EventRsvpOpeningRepository;
use App\DAL\EventRsvp\EventRsvpReservationRepository;
use App\Models\EventRsvpOpening;
use App\Models\EventRsvpReservation;
use App\Services\EventRsvp\Exceptions\EventRsvpCapacityException;
use App\Support\EventRsvp\EventRsvpClock;
use App\Support\EventRsvp\EventRsvpShopifyCustomerIdentityResolver;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class EventRsvpReservationService
{
    public function __construct(
        private readonly EventRsvpOpeningRepository $openings,
        private readonly EventRsvpReservationRepository $reservations,
        private readonly EventRsvpReservationRulesService $rules,
        private readonly EventRsvpAvailabilityService $availability,
        private readonly EventRsvpShopifyCustomerIdentityResolver $customerIdentity,
        private readonly EventRsvpReservationAlertNotifyService $alerts,
    ) {}

    /**
     * @param  array{shopify_customer_gid: string, customer_email?: string|null, customer_display_name?: string|null, party_size: int, starts_at: string, ends_at: string, agreement_accepted?: bool|string|int, agreement_version?: string}  $payload
     */
    public function createForCustomer(string $openingUuid, array $payload): EventRsvpReservation
    {
        $opening = $this->openings->findByUuidOrFail($openingUuid);
        $this->assertBookableOpening($opening);
        $this->rules->assertChangesAllowed($opening);

        return $this->createConfirmed($opening, $payload, enforceCustomerLimit: true, recordAgreement: true);
    }

    /**
     * @param  array{shopify_customer_gid: string, customer_email?: string|null, customer_display_name?: string|null, party_size: int, starts_at: string, ends_at: string}  $payload
     */
    public function createFromStaffApproval(string $openingUuid, array $payload): EventRsvpReservation
    {
        $opening = $this->openings->findByUuidOrFail($openingUuid);

        return $this->createConfirmed($opening, $payload, enforceCustomerLimit: false, recordAgreement: false);
    }

    /**
     * @param  array{shopify_customer_gid: string, customer_email?: string|null, customer_display_name?: string|null, party_size: int, starts_at: string, ends_at: string, agreement_accepted?: bool|string|int, agreement_version?: string}  $payload
     */
    private function createConfirmed(
        EventRsvpOpening $opening,
        array $payload,
        bool $enforceCustomerLimit,
        bool $recordAgreement,
    ): EventRsvpReservation {
        [$startsAt, $endsAt] = $this->montrealWindowFromPayload(
            (string) $payload['starts_at'],
            (string) $payload['ends_at'],
        );

        $reservation = DB::transaction(function () use ($opening, $payload, $startsAt, $endsAt, $enforceCustomerLimit, $recordAgreement): EventRsvpReservation {
            $identity = $this->customerIdentity->resolve(
                $payload['shopify_customer_gid'],
                $payload['customer_email'] ?? null,
                $payload['customer_display_name'] ?? null,
            );

            if ($enforceCustomerLimit) {
                $this->rules->assertCustomerHasPriorShopifyOrder((string) $payload['shopify_customer_gid']);
                $this->rules->assertCustomerReservationLimit(
                    $opening,
                    (string) $payload['shopify_customer_gid'],
                    null,
                    $identity['customer_email'],
                );
            }
            $evaluation = $this->availability->evaluate(
                $opening,
                (int) $payload['party_size'],
                $startsAt,
                $endsAt,
            );
            if (! $evaluation['available']) {
                throw new EventRsvpCapacityException('No table space available for that time.');
            }

            $attributes = [
                'event_rsvp_opening_id' => $opening->id,
                'shopify_customer_gid' => $payload['shopify_customer_gid'],
                'customer_email' => $identity['customer_email'],
                'customer_display_name' => $identity['customer_display_name'],
                'party_size' => (int) $payload['party_size'],
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'status' => EventRsvpReservation::STATUS_CONFIRMED,
                'agreement_accepted' => false,
                'agreement_accepted_at' => null,
                'agreement_version' => null,
            ];

            if ($recordAgreement) {
                $attributes['agreement_accepted'] = true;
                $attributes['agreement_accepted_at'] = CarbonImmutable::now('UTC');
                $attributes['agreement_version'] = (string) ($payload['agreement_version']
                    ?? config('event_rsvp.agreement.current_version', 'reservation-v1'));
            }

            return $this->reservations->create($attributes);
        });

        $this->alerts->notifyCreated($reservation);

        return $reservation;
    }

    /**
     * @param  array{party_size?: int, starts_at?: string, ends_at?: string, customer_email?: string|null, customer_display_name?: string|null}  $payload
     */
    public function updateForCustomer(EventRsvpReservation $reservation, string $shopifyCustomerGid, array $payload): EventRsvpReservation
    {
        $opening = $reservation->opening;
        $this->rules->assertChangesAllowed($opening);
        $this->assertCustomerOwns($reservation, $shopifyCustomerGid);

        $startsAt = isset($payload['starts_at'])
            ? EventRsvpClock::parseMontreal((string) $payload['starts_at'])
            : EventRsvpClock::asMontreal($reservation->starts_at);
        $endsAt = isset($payload['ends_at'])
            ? EventRsvpClock::parseMontreal((string) $payload['ends_at'])
            : EventRsvpClock::asMontreal($reservation->ends_at);
        $partySize = (int) ($payload['party_size'] ?? $reservation->party_size);

        return DB::transaction(function () use ($reservation, $opening, $payload, $startsAt, $endsAt, $partySize): EventRsvpReservation {
            $evaluation = $this->availability->evaluate($opening, $partySize, $startsAt, $endsAt, $reservation);
            if (! $evaluation['available']) {
                throw new EventRsvpCapacityException('No table space available for that time.');
            }

            $identity = $this->customerIdentity->resolve(
                $reservation->shopify_customer_gid,
                $payload['customer_email'] ?? $reservation->customer_email,
                $payload['customer_display_name'] ?? $reservation->customer_display_name,
            );

            return $this->reservations->update($reservation, [
                'party_size' => $partySize,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'customer_email' => $identity['customer_email'],
                'customer_display_name' => $identity['customer_display_name'],
            ]);
        });
    }

    public function cancelForCustomer(EventRsvpReservation $reservation, string $shopifyCustomerGid): EventRsvpReservation
    {
        $this->rules->assertChangesAllowed($reservation->opening);
        $this->assertCustomerOwns($reservation, $shopifyCustomerGid);

        $updated = $this->reservations->update($reservation, [
            'status' => EventRsvpReservation::STATUS_CANCELLED,
            'cancelled_at' => EventRsvpClock::now(),
        ]);
        $this->alerts->notifyCustomerCancelled($updated);

        return $updated;
    }

    public function staffCancel(EventRsvpReservation $reservation): EventRsvpReservation
    {
        $updated = $this->reservations->update($reservation, [
            'status' => EventRsvpReservation::STATUS_STAFF_CANCELLED,
            'cancelled_at' => EventRsvpClock::now(),
        ]);
        $this->alerts->notifyStaffCancelled($updated);

        return $updated;
    }

    /**
     * @param  array{party_size: int, starts_at: string, ends_at: string, customer_email?: string|null, customer_display_name?: string|null, staff_notes?: string|null}  $payload
     */
    public function updateForStaff(EventRsvpReservation $reservation, array $payload): EventRsvpReservation
    {
        if (! $reservation->isActive()) {
            throw new EventRsvpCapacityException('Reservation is not active.');
        }

        $opening = $reservation->opening;
        [$startsAt, $endsAt] = $this->montrealWindowFromPayload(
            (string) $payload['starts_at'],
            (string) $payload['ends_at'],
        );
        $partySize = (int) $payload['party_size'];
        $staffNotes = array_key_exists('staff_notes', $payload)
            ? $this->normalizeStaffNotes($payload['staff_notes'] ?? null)
            : $reservation->staff_notes;

        return DB::transaction(function () use ($reservation, $opening, $payload, $startsAt, $endsAt, $partySize, $staffNotes): EventRsvpReservation {
            $evaluation = $this->availability->evaluate($opening, $partySize, $startsAt, $endsAt, $reservation);
            if (! $evaluation['available']) {
                throw new EventRsvpCapacityException('No table space available for that time.');
            }

            $identity = $this->customerIdentity->resolve(
                $reservation->shopify_customer_gid,
                $payload['customer_email'] ?? $reservation->customer_email,
                $payload['customer_display_name'] ?? $reservation->customer_display_name,
            );

            return $this->reservations->update($reservation, [
                'party_size' => $partySize,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'customer_email' => $identity['customer_email'],
                'customer_display_name' => $identity['customer_display_name'],
                'staff_notes' => $staffNotes,
            ]);
        });
    }

    private function normalizeStaffNotes(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * @return array{0: \Carbon\CarbonImmutable, 1: \Carbon\CarbonImmutable}
     */
    private function montrealWindowFromPayload(string $startsAt, string $endsAt): array
    {
        return [
            EventRsvpClock::parseMontreal($startsAt),
            EventRsvpClock::parseMontreal($endsAt),
        ];
    }

    private function assertBookableOpening(EventRsvpOpening $opening): void
    {
        if (! $opening->accept_new_bookings) {
            throw new EventRsvpCapacityException('This opening is not accepting new reservations.');
        }

        if (! in_array($opening->booking_mode, [EventRsvpOpening::MODE_BETA, EventRsvpOpening::MODE_PUBLIC], true)) {
            throw new EventRsvpCapacityException('This opening is not open for booking.');
        }
    }

    private function assertCustomerOwns(EventRsvpReservation $reservation, string $shopifyCustomerGid): void
    {
        if ($shopifyCustomerGid === '' || $reservation->shopify_customer_gid !== $shopifyCustomerGid) {
            throw new EventRsvpCapacityException('Reservation not found.');
        }

        if (! $reservation->isActive()) {
            throw new EventRsvpCapacityException('Reservation is not active.');
        }
    }
}
