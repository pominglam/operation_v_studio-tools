<?php

declare(strict_types=1);

use App\Models\EventRsvpOpening;
use App\Models\EventRsvpReservation;
use App\Models\EventRsvpWaitlistEntry;
use App\Models\Shopify\ShopifyCustomer;
use App\Models\Shopify\ShopifyOrder;
use App\Services\EventRsvp\EventRsvpCapacityService;
use App\Services\Maintenance\ExternalAccessAuthService;
use App\Services\Maintenance\ExternalAccessSettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

function eventRsvpOpening(array $overrides = []): EventRsvpOpening
{
    return EventRsvpOpening::query()->create([
        'title' => 'Table space — Saturday',
        'event_date' => '2026-12-06',
        'starts_at' => '2026-12-06 12:00:00',
        'ends_at' => '2026-12-06 21:00:00',
        'seat_capacity' => 40,
        'hold_buffer_minutes' => 15,
        'max_party_size' => 4,
        'max_duration_minutes' => null,
        'max_reservations_per_customer' => null,
        'booking_mode' => EventRsvpOpening::MODE_BETA,
        'accept_new_bookings' => true,
        ...$overrides,
    ]);
}

function eventRsvpStorefrontHeaders(string $customerGid = 'gid://shopify/Customer/9001'): array
{
    return [
        'X-Storefront-Event-Rsvp-Key' => 'test-event-rsvp-key',
        'X-Shopify-Customer-Gid' => $customerGid,
    ];
}

/** @return array{agreement_accepted: bool, agreement_version: string} */
function eventRsvpAgreementPayload(): array
{
    return [
        'agreement_accepted' => true,
        'agreement_version' => 'reservation-v1',
    ];
}

function eventRsvpSeedPriorOrder(string $customerGid = 'gid://shopify/Customer/9001'): void
{
    $suffix = (string) random_int(100000, 999999);
    ShopifyOrder::query()->create([
        'gid' => "gid://shopify/Order/{$suffix}",
        'legacy_numeric_id' => (int) $suffix,
        'name' => "#{$suffix}",
        'customer_gid' => $customerGid,
        'ordered_at_shop_tz' => '2026-11-01 12:00:00',
        'cancelled_at' => null,
        'display_financial_status' => 'PAID',
    ]);
}

beforeEach(function (): void {
    config([
        'event_rsvp.storefront.public_key' => 'test-event-rsvp-key',
        'event_rsvp.waitlist.admin_notify_emails' => ['ops@example.test'],
    ]);
});

it('counts concurrent builder seats per 30-minute block', function (): void {
    $opening = eventRsvpOpening();
    $capacity = app(EventRsvpCapacityService::class);

    for ($i = 0; $i < 12; $i++) {
        EventRsvpReservation::query()->create([
            'event_rsvp_opening_id' => $opening->id,
            'shopify_customer_gid' => 'gid://shopify/Customer/'.(1000 + $i),
            'party_size' => 3,
            'starts_at' => '2026-12-06 12:00:00',
            'ends_at' => '2026-12-06 13:00:00',
            'status' => EventRsvpReservation::STATUS_CONFIRMED,
        ]);
    }

    expect($capacity->canAccommodate(
        $opening,
        3,
        CarbonImmutable::parse('2026-12-06 12:00:00', 'America/Toronto'),
        CarbonImmutable::parse('2026-12-06 13:00:00', 'America/Toronto'),
    ))->toBeTrue();

    EventRsvpReservation::query()->create([
        'event_rsvp_opening_id' => $opening->id,
        'shopify_customer_gid' => 'gid://shopify/Customer/1999',
        'party_size' => 3,
        'starts_at' => '2026-12-06 12:00:00',
        'ends_at' => '2026-12-06 13:00:00',
        'status' => EventRsvpReservation::STATUS_CONFIRMED,
    ]);

    expect($capacity->canAccommodate(
        $opening,
        3,
        CarbonImmutable::parse('2026-12-06 12:00:00', 'America/Toronto'),
        CarbonImmutable::parse('2026-12-06 13:00:00', 'America/Toronto'),
    ))->toBeFalse();
});

it('includes hold buffer minutes in occupancy through the next blocks', function (): void {
    $opening = eventRsvpOpening(['hold_buffer_minutes' => 15]);
    $capacity = app(EventRsvpCapacityService::class);

    EventRsvpReservation::query()->create([
        'event_rsvp_opening_id' => $opening->id,
        'shopify_customer_gid' => 'gid://shopify/Customer/1',
        'party_size' => 40,
        'starts_at' => '2026-12-06 12:00:00',
        'ends_at' => '2026-12-06 13:00:00',
        'status' => EventRsvpReservation::STATUS_CONFIRMED,
    ]);

    expect($capacity->canAccommodate(
        $opening,
        1,
        CarbonImmutable::parse('2026-12-06 13:00:00', 'America/Toronto'),
        CarbonImmutable::parse('2026-12-06 14:00:00', 'America/Toronto'),
    ))->toBeFalse();
});

it('rejects storefront reservation changes after midnight on the event date', function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-06 00:05:00', 'America/Toronto'));

    $opening = eventRsvpOpening();
    eventRsvpSeedPriorOrder();

    $this->withHeaders(eventRsvpStorefrontHeaders())
        ->postJson("/api/v1/storefront/event-rsvp/openings/{$opening->uuid}/reservations", [
            'party_size' => 2,
            'starts_at' => '2026-12-06T12:00:00-05:00',
            'ends_at' => '2026-12-06T14:00:00-05:00',
            'customer_email' => 'builder@example.test',
            'customer_display_name' => 'Alex +1',
            ...eventRsvpAgreementPayload(),
        ])
        ->assertStatus(423);

    CarbonImmutable::setTestNow();
});

it('rejects storefront reservation create without customer gid header', function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-05 10:00:00', 'America/Toronto'));

    $opening = eventRsvpOpening();

    $this->withHeaders([
        'X-Storefront-Event-Rsvp-Key' => 'test-event-rsvp-key',
    ])
        ->postJson("/api/v1/storefront/event-rsvp/openings/{$opening->uuid}/reservations", [
            'party_size' => 2,
            'starts_at' => '2026-12-06T12:00:00-05:00',
            'ends_at' => '2026-12-06T14:00:00-05:00',
            ...eventRsvpAgreementPayload(),
        ])
        ->assertUnauthorized()
        ->assertJsonPath('message', 'Customer login required');

    CarbonImmutable::setTestNow();
});

it('rejects storefront reservation create without agreement acceptance', function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-05 10:00:00', 'America/Toronto'));

    $opening = eventRsvpOpening();
    eventRsvpSeedPriorOrder();

    $this->withHeaders(eventRsvpStorefrontHeaders())
        ->postJson("/api/v1/storefront/event-rsvp/openings/{$opening->uuid}/reservations", [
            'party_size' => 3,
            'starts_at' => '2026-12-06T12:00:00-05:00',
            'ends_at' => '2026-12-06T14:00:00-05:00',
            'customer_email' => 'builder@example.test',
            'customer_display_name' => 'Alex +2',
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['agreement_accepted', 'agreement_version']);

    expect(EventRsvpReservation::query()->count())->toBe(0);

    CarbonImmutable::setTestNow();
});

it('creates a storefront reservation when seats are available', function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-05 10:00:00', 'America/Toronto'));

    $opening = eventRsvpOpening();
    eventRsvpSeedPriorOrder();

    $response = $this->withHeaders(eventRsvpStorefrontHeaders())
        ->postJson("/api/v1/storefront/event-rsvp/openings/{$opening->uuid}/reservations", [
            'party_size' => 3,
            'starts_at' => '2026-12-06T12:00:00-05:00',
            'ends_at' => '2026-12-06T14:00:00-05:00',
            'customer_email' => 'builder@example.test',
            'customer_display_name' => 'Alex +2',
            ...eventRsvpAgreementPayload(),
        ]);

    $response->assertCreated();
    $response->assertJsonPath('data.party_size', 3);
    $response->assertJsonPath('data.agreement_accepted', true);
    $response->assertJsonPath('data.agreement_version', 'reservation-v1');
    expect($response->json('data.agreement_accepted_at'))->not->toBeNull();

    $this->assertDatabaseHas('event_rsvp_reservations', [
        'event_rsvp_opening_id' => $opening->id,
        'party_size' => 3,
        'shopify_customer_gid' => 'gid://shopify/Customer/9001',
        'agreement_accepted' => 1,
        'agreement_version' => 'reservation-v1',
    ]);

    CarbonImmutable::setTestNow();
});

it('rejects storefront reservations that end after the opening closes', function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-05 10:00:00', 'America/Toronto'));

    $opening = eventRsvpOpening([
        'ends_at' => '2026-12-06 21:00:00',
    ]);

    $this->withHeaders(eventRsvpStorefrontHeaders())
        ->postJson("/api/v1/storefront/event-rsvp/openings/{$opening->uuid}/availability", [
            'party_size' => 2,
            'starts_at' => '2026-12-06T19:00:00-05:00',
            'ends_at' => '2026-12-06T22:00:00-05:00',
        ])
        ->assertStatus(422)
        ->assertJsonPath('message', 'Reservation must fit within opening hours.');

    eventRsvpSeedPriorOrder();

    $this->withHeaders(eventRsvpStorefrontHeaders())
        ->postJson("/api/v1/storefront/event-rsvp/openings/{$opening->uuid}/reservations", [
            'party_size' => 2,
            'starts_at' => '2026-12-06T19:00:00-05:00',
            'ends_at' => '2026-12-06T22:00:00-05:00',
            'customer_email' => 'builder@example.test',
            ...eventRsvpAgreementPayload(),
        ])
        ->assertStatus(422)
        ->assertJsonPath('message', 'Reservation must fit within opening hours.');

    CarbonImmutable::setTestNow();
});

it('stores selected Montreal wall times identically for storefront list and admin door list', function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-05 10:00:00', 'America/Toronto'));

    expect(config('app.timezone'))->toBe('America/Toronto')
        ->and(config('event_rsvp.timezone'))->toBe('America/Toronto')
        ->and(config('database.connections.mysql.timezone'))->toBe('America/Toronto');

    $opening = eventRsvpOpening([
        'ends_at' => '2026-12-06 21:00:00',
    ]);
    eventRsvpSeedPriorOrder();

    $create = $this->withHeaders(eventRsvpStorefrontHeaders())
        ->postJson("/api/v1/storefront/event-rsvp/openings/{$opening->uuid}/reservations", [
            'party_size' => 4,
            'starts_at' => '2026-12-06T20:00:00-05:00',
            'ends_at' => '2026-12-06T21:00:00-05:00',
            'customer_email' => 'builder@example.test',
            'customer_display_name' => 'Po Ming Lam',
            ...eventRsvpAgreementPayload(),
        ])
        ->assertCreated();

    $create->assertJsonPath('data.starts_at', '2026-12-06T20:00:00-05:00')
        ->assertJsonPath('data.ends_at', '2026-12-06T21:00:00-05:00')
        ->assertJsonPath('data.timezone', 'America/Toronto');

    $this->assertDatabaseHas('event_rsvp_reservations', [
        'event_rsvp_opening_id' => $opening->id,
        'party_size' => 4,
        'starts_at' => '2026-12-06 20:00:00',
        'ends_at' => '2026-12-06 21:00:00',
    ]);

    $storefrontList = $this->withHeaders(eventRsvpStorefrontHeaders())
        ->getJson('/api/v1/storefront/event-rsvp/reservations')
        ->assertOk();

    $storefrontList->assertJsonPath('data.0.starts_at', '2026-12-06T20:00:00-05:00')
        ->assertJsonPath('data.0.ends_at', '2026-12-06T21:00:00-05:00')
        ->assertJsonPath('data.0.timezone', 'America/Toronto');

    config(['app.external_access_password' => 'admin-pass']);
    app(ExternalAccessSettingsService::class)->setEnabled(true);
    $cookie = app(ExternalAccessAuthService::class)->cookieValueForRole(ExternalAccessAuthService::ROLE_ADMIN);

    $adminList = $this->withHeader('Host', 'localhost')
        ->withHeader('Cookie', ExternalAccessAuthService::COOKIE_NAME.'='.$cookie)
        ->getJson("/api/v1/event-rsvp/openings/{$opening->uuid}/reservations")
        ->assertOk();

    $adminList->assertJsonPath('data.0.starts_at', '2026-12-06T20:00:00-05:00')
        ->assertJsonPath('data.0.ends_at', '2026-12-06T21:00:00-05:00')
        ->assertJsonPath('data.0.timezone', 'America/Toronto')
        ->assertJsonPath('data.0.customer_display_name', 'Po Ming Lam');

    CarbonImmutable::setTestNow();
});

it('persists customer email and name from shopify mirror when storefront omits them', function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-05 10:00:00', 'America/Toronto'));

    ShopifyCustomer::query()->create([
        'gid' => 'gid://shopify/Customer/9001',
        'display_name' => 'Pat Builder',
        'email' => 'pat@example.test',
    ]);

    $opening = eventRsvpOpening();
    eventRsvpSeedPriorOrder();

    $this->withHeaders(eventRsvpStorefrontHeaders())
        ->postJson("/api/v1/storefront/event-rsvp/openings/{$opening->uuid}/reservations", [
            'party_size' => 2,
            'starts_at' => '2026-12-06T12:00:00-05:00',
            'ends_at' => '2026-12-06T14:00:00-05:00',
            ...eventRsvpAgreementPayload(),
        ])
        ->assertCreated()
        ->assertJsonPath('data.customer_email', 'pat@example.test')
        ->assertJsonPath('data.customer_display_name', 'Pat Builder');

    $this->assertDatabaseHas('event_rsvp_reservations', [
        'event_rsvp_opening_id' => $opening->id,
        'customer_email' => 'pat@example.test',
        'customer_display_name' => 'Pat Builder',
    ]);

    CarbonImmutable::setTestNow();
});

it('enriches missing reservation identity on staff opening reservations index', function (): void {
    config(['app.external_access_password' => 'admin-pass']);
    app(ExternalAccessSettingsService::class)->setEnabled(true);
    $cookie = app(ExternalAccessAuthService::class)->cookieValueForRole(ExternalAccessAuthService::ROLE_ADMIN);

    ShopifyCustomer::query()->create([
        'gid' => 'gid://shopify/Customer/7777',
        'display_name' => 'Legacy Guest',
        'email' => 'legacy@example.test',
    ]);

    $opening = eventRsvpOpening();
    EventRsvpReservation::query()->create([
        'event_rsvp_opening_id' => $opening->id,
        'shopify_customer_gid' => 'gid://shopify/Customer/7777',
        'party_size' => 2,
        'starts_at' => '2026-12-06 12:00:00',
        'ends_at' => '2026-12-06 14:00:00',
        'status' => EventRsvpReservation::STATUS_CONFIRMED,
    ]);

    $this->withHeader('Host', 'localhost')
        ->withHeader('Cookie', ExternalAccessAuthService::COOKIE_NAME.'='.$cookie)
        ->getJson("/api/v1/event-rsvp/openings/{$opening->uuid}/reservations")
        ->assertOk()
        ->assertJsonPath('data.0.customer_email', 'legacy@example.test')
        ->assertJsonPath('data.0.customer_display_name', 'Legacy Guest');

});

it('updates staff opening with walk in seats', function (): void {
    config(['app.external_access_password' => 'admin-pass']);
    app(ExternalAccessSettingsService::class)->setEnabled(true);
    $cookie = app(ExternalAccessAuthService::class)->cookieValueForRole(ExternalAccessAuthService::ROLE_ADMIN);

    $opening = eventRsvpOpening([
        'seat_capacity' => 8,
        'walk_in_seats' => null,
    ]);

    $this->withHeader('Host', 'localhost')
        ->withHeader('Cookie', ExternalAccessAuthService::COOKIE_NAME.'='.$cookie)
        ->patchJson("/api/v1/event-rsvp/openings/{$opening->uuid}", [
            'title' => $opening->title,
            'event_date' => $opening->event_date->toDateString(),
            'starts_at' => $opening->starts_at->timezone('America/Toronto')->toIso8601String(),
            'ends_at' => $opening->ends_at->timezone('America/Toronto')->toIso8601String(),
            'seat_capacity' => 8,
            'walk_in_seats' => 12,
            'hold_buffer_minutes' => 15,
            'max_party_size' => 4,
            'max_duration_minutes' => null,
            'max_reservations_per_customer' => null,
            'booking_mode' => EventRsvpOpening::MODE_PUBLIC,
            'accept_new_bookings' => true,
            'staff_notes' => null,
        ])
        ->assertOk()
        ->assertJsonPath('data.walk_in_seats', 12);

    $opening->refresh();
    expect($opening->walk_in_seats)->toBe(12);
});

it('lists confirmed reservation counts on staff openings index', function (): void {
    config(['app.external_access_password' => 'admin-pass']);
    app(ExternalAccessSettingsService::class)->setEnabled(true);
    $cookie = app(ExternalAccessAuthService::class)->cookieValueForRole(ExternalAccessAuthService::ROLE_ADMIN);

    $opening = eventRsvpOpening();
    EventRsvpReservation::query()->create([
        'event_rsvp_opening_id' => $opening->id,
        'shopify_customer_gid' => 'gid://shopify/Customer/42',
        'party_size' => 2,
        'starts_at' => '2026-12-06 12:00:00',
        'ends_at' => '2026-12-06 14:00:00',
        'status' => EventRsvpReservation::STATUS_CONFIRMED,
    ]);
    EventRsvpReservation::query()->create([
        'event_rsvp_opening_id' => $opening->id,
        'shopify_customer_gid' => 'gid://shopify/Customer/43',
        'party_size' => 1,
        'starts_at' => '2026-12-06 15:00:00',
        'ends_at' => '2026-12-06 17:00:00',
        'status' => EventRsvpReservation::STATUS_CANCELLED,
    ]);

    $this->withHeader('Host', 'localhost')
        ->withHeader('Cookie', ExternalAccessAuthService::COOKIE_NAME.'='.$cookie)
        ->getJson('/api/v1/event-rsvp/openings')
        ->assertOk()
        ->assertJsonPath('data.0.id', $opening->uuid)
        ->assertJsonPath('data.0.confirmed_reservations_count', 1);
});

it('requires storefront key on bootstrap', function (): void {
    $this->getJson('/api/v1/storefront/event-rsvp/bootstrap')
        ->assertUnauthorized();

    $this->withHeaders(['X-Storefront-Event-Rsvp-Key' => 'wrong'])
        ->getJson('/api/v1/storefront/event-rsvp/bootstrap')
        ->assertUnauthorized();
});

it('bootstrap lists future Accepting=Off openings and hides event-day openings', function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-05 15:00:00', 'America/Toronto'));

    $futureOff = eventRsvpOpening([
        'title' => 'Future Off',
        'event_date' => '2026-12-12',
        'starts_at' => '2026-12-12 12:00:00',
        'ends_at' => '2026-12-12 21:00:00',
        'accept_new_bookings' => false,
    ]);
    $today = eventRsvpOpening([
        'title' => 'Today Opening',
        'event_date' => '2026-12-05',
        'starts_at' => '2026-12-05 12:00:00',
        'ends_at' => '2026-12-05 21:00:00',
        'accept_new_bookings' => true,
    ]);
    $futureOn = eventRsvpOpening([
        'title' => 'Future On',
        'event_date' => '2026-12-13',
        'starts_at' => '2026-12-13 12:00:00',
        'ends_at' => '2026-12-13 21:00:00',
        'accept_new_bookings' => true,
    ]);

    $response = $this->withHeaders(['X-Storefront-Event-Rsvp-Key' => 'test-event-rsvp-key'])
        ->getJson('/api/v1/storefront/event-rsvp/bootstrap')
        ->assertOk();

    $ids = collect($response->json('data.openings'))->pluck('id')->all();
    expect($ids)->toContain($futureOff->uuid);
    expect($ids)->toContain($futureOn->uuid);
    expect($ids)->not->toContain($today->uuid);

    $offRow = collect($response->json('data.openings'))->firstWhere('id', $futureOff->uuid);
    expect($offRow['accept_new_bookings'])->toBeFalse();

    CarbonImmutable::setTestNow();
});

it('approves waitlist and creates reservation from staff API', function (): void {
    Mail::fake();
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-05 10:00:00', 'America/Toronto'));

    config(['app.external_access_password' => 'admin-pass']);
    app(ExternalAccessSettingsService::class)->setEnabled(true);
    $cookie = app(ExternalAccessAuthService::class)->cookieValueForRole(ExternalAccessAuthService::ROLE_ADMIN);

    $opening = eventRsvpOpening();
    $entry = EventRsvpWaitlistEntry::query()->create([
        'uuid' => (string) Str::uuid(),
        'event_rsvp_opening_id' => $opening->id,
        'shopify_customer_gid' => 'gid://shopify/Customer/8000',
        'customer_email' => 'waitlist@example.test',
        'customer_display_name' => 'Sam +1',
        'party_size' => 2,
        'status' => EventRsvpWaitlistEntry::STATUS_PENDING,
    ]);

    $this->withHeader('Host', 'localhost')
        ->withHeader('Cookie', ExternalAccessAuthService::COOKIE_NAME.'='.$cookie)
        ->postJson("/api/v1/event-rsvp/waitlist/{$entry->uuid}/approve", [
            'starts_at' => '2026-12-06T15:00:00-05:00',
            'ends_at' => '2026-12-06T17:00:00-05:00',
            'reviewed_by' => 'staff@test',
        ])
        ->assertOk()
        ->assertJsonPath('data.status', EventRsvpWaitlistEntry::STATUS_APPROVED);

    $this->assertDatabaseHas('event_rsvp_reservations', [
        'event_rsvp_opening_id' => $opening->id,
        'party_size' => 2,
        'shopify_customer_gid' => 'gid://shopify/Customer/8000',
    ]);

    CarbonImmutable::setTestNow();
});
