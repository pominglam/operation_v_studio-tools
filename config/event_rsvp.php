<?php

declare(strict_types=1);

return [

    'timezone' => 'America/Toronto',

    'block_minutes' => 30,

    /*
    | Storefront API: shared key until Shopify app-proxy customer session is wired.
    | Theme sends X-Storefront-Event-Rsvp-Key + X-Shopify-Customer-Gid on customer routes.
    */
    'storefront' => [
        'enabled' => (bool) env('EVENT_RSVP_STOREFRONT_ENABLED', true),
        'public_key' => env('EVENT_RSVP_STOREFRONT_PUBLIC_KEY'),
        'page_slug' => env('EVENT_RSVP_PAGE_SLUG', 'reserve-your-seats'),
    ],

    'waitlist' => [
        'admin_notify_emails' => array_values(array_filter(array_map(
            static fn (string $email): string => trim($email),
            explode(',', (string) env('EVENT_RSVP_WAITLIST_ADMIN_EMAILS', '')),
        ))),
    ],

    /*
    | Shopify account emails that may exceed max_reservations_per_customer
    | (operator helping customers book under their own login). Matched case-insensitively
    | against the resolved customer email (request body, shopify_customers, or orders).
    */
    'unlimited_reservation_emails' => array_values(array_unique(array_filter(array_map(
        static fn (string $email): string => strtolower(trim($email)),
        explode(',', (string) env(
            'EVENT_RSVP_UNLIMITED_RESERVATION_EMAILS',
            'poming.lam@gmail.com',
        )),
    )))),

    'defaults' => [
        'seat_capacity' => max(1, (int) env('EVENT_RSVP_DEFAULT_SEAT_CAPACITY', 40)),
        'hold_buffer_minutes' => max(0, (int) env('EVENT_RSVP_DEFAULT_HOLD_BUFFER_MINUTES', 15)),
        'max_party_size' => max(1, (int) env('EVENT_RSVP_DEFAULT_MAX_PARTY_SIZE', 4)),
        'max_duration_minutes' => null,
        'max_reservations_per_customer' => null,
    ],

    /*
    | Storefront confirm dialog: customers must accept this agreement version
    | before a reservation can be created. Server stamps accepted_at in UTC.
    */
    'agreement' => [
        'current_version' => env('EVENT_RSVP_AGREEMENT_VERSION', 'reservation-v1'),
    ],

];
