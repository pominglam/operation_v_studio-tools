<?php

declare(strict_types=1);

namespace App\Services\EventRsvp;

use App\DAL\EventRsvp\EventRsvpReservationRepository;
use App\Models\EventRsvpOpening;
use App\Models\EventRsvpReservation;
use App\Models\Shopify\ShopifyOrder;
use App\Services\EventRsvp\Exceptions\EventRsvpCapacityException;
use App\Services\EventRsvp\Exceptions\EventRsvpChangesLockedException;
use App\Support\EventRsvp\EventRsvpBlockGrid;
use App\Support\EventRsvp\EventRsvpClock;
use App\Support\EventRsvp\EventRsvpShopifyCustomerIdentityResolver;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

final class EventRsvpReservationRulesService
{
    public function __construct(
        private readonly EventRsvpReservationRepository $reservations,
        private readonly EventRsvpShopifyCustomerIdentityResolver $customerIdentity,
    ) {}

    public function assertChangesAllowed(EventRsvpOpening $opening): void
    {
        if (EventRsvpClock::changesLockedForEventDate($opening->event_date)) {
            throw new EventRsvpChangesLockedException(
                'Reservations for this day can no longer be changed online.',
            );
        }
    }

    public function assertScheduleValid(
        EventRsvpOpening $opening,
        int $partySize,
        CarbonInterface $startsAt,
        CarbonInterface $endsAt,
    ): void {
        if ($partySize < 1 || $partySize > $opening->max_party_size) {
            throw new EventRsvpCapacityException('Party size is outside the allowed range for this opening.');
        }

        $alignedStart = EventRsvpBlockGrid::floorToBlock($startsAt);
        $alignedEnd = EventRsvpBlockGrid::ceilToBlock($endsAt);
        if (! $alignedStart->equalTo($startsAt) || ! $alignedEnd->equalTo($endsAt)) {
            throw new EventRsvpCapacityException('Start and end times must align to 30-minute blocks.');
        }

        if ($endsAt->lessThanOrEqualTo($startsAt)) {
            throw new EventRsvpCapacityException('End time must be after start time.');
        }

        $openingStart = CarbonImmutable::parse($opening->starts_at)->timezone(EventRsvpClock::timezone());
        $openingEnd = CarbonImmutable::parse($opening->ends_at)->timezone(EventRsvpClock::timezone());
        $starts = CarbonImmutable::parse($startsAt)->timezone(EventRsvpClock::timezone());
        $ends = CarbonImmutable::parse($endsAt)->timezone(EventRsvpClock::timezone());

        if (
            $starts->lessThan($openingStart)
            || $starts->greaterThanOrEqualTo($openingEnd)
            || $ends->greaterThan($openingEnd)
        ) {
            throw new EventRsvpCapacityException('Reservation must fit within opening hours.');
        }

        if ($opening->max_duration_minutes !== null) {
            $minutes = $startsAt->diffInMinutes($endsAt);
            if ($minutes > $opening->max_duration_minutes) {
                throw new EventRsvpCapacityException('Reservation exceeds the maximum duration for this opening.');
            }
        }
    }

    public function assertCustomerReservationLimit(
        EventRsvpOpening $opening,
        string $shopifyCustomerGid,
        ?EventRsvpReservation $ignore = null,
        ?string $customerEmail = null,
    ): void {
        if ($opening->max_reservations_per_customer === null) {
            return;
        }

        if ($this->customerBypassesReservationLimit($shopifyCustomerGid, $customerEmail)) {
            return;
        }

        $count = $this->reservations->countConfirmedForCustomerOnOpening($opening, $shopifyCustomerGid);
        if ($ignore !== null && $ignore->isActive() && $ignore->shopify_customer_gid === $shopifyCustomerGid) {
            $count = max(0, $count - 1);
        }

        if ($count >= $opening->max_reservations_per_customer) {
            throw new EventRsvpCapacityException('You have reached the reservation limit for this opening.');
        }
    }

    /**
     * Operator / helper accounts that may book past the per-opening customer cap.
     */
    public function customerBypassesReservationLimit(
        string $shopifyCustomerGid,
        ?string $customerEmail = null,
    ): bool {
        /** @var list<string> $allowlist */
        $allowlist = config('event_rsvp.unlimited_reservation_emails', []);
        if ($allowlist === []) {
            return false;
        }

        $identity = $this->customerIdentity->resolve(
            $shopifyCustomerGid,
            $customerEmail,
            null,
        );
        $email = $identity['customer_email'];
        if ($email === null || $email === '') {
            return false;
        }

        return in_array(strtolower($email), $allowlist, true);
    }

    /**
     * Storefront bookings require a prior mirrored Shopify order for this customer GID
     * (spam / throwaway-account guard). Cancelled orders do not count.
     */
    public function assertCustomerHasPriorShopifyOrder(string $shopifyCustomerGid): void
    {
        $gid = trim($shopifyCustomerGid);
        if ($gid === '') {
            throw new EventRsvpCapacityException(
                'Reservations are for customers who’ve placed at least one order with us.',
            );
        }

        $hasOrder = ShopifyOrder::query()
            ->where('customer_gid', $gid)
            ->whereNull('cancelled_at')
            ->exists();

        if (! $hasOrder) {
            throw new EventRsvpCapacityException(
                'Reservations are for customers who’ve placed at least one order with us.',
            );
        }
    }
}
