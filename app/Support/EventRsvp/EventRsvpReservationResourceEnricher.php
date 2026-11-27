<?php

declare(strict_types=1);

namespace App\Support\EventRsvp;

use App\Models\EventRsvpReservation;
use Illuminate\Support\Collection;

final class EventRsvpReservationResourceEnricher
{
    public function __construct(
        private readonly EventRsvpShopifyCustomerIdentityResolver $customerIdentity,
    ) {}

    /**
     * @param  Collection<int, EventRsvpReservation>  $rows
     */
    public function attachCustomerIdentity(Collection $rows): void
    {
        foreach ($rows as $row) {
            $resolved = $this->customerIdentity->resolve(
                $row->shopify_customer_gid,
                $row->customer_email,
                $row->customer_display_name,
            );
            $row->loadedCustomerEmail = $resolved['customer_email'];
            $row->loadedCustomerDisplayName = $resolved['customer_display_name'];
        }
    }
}
