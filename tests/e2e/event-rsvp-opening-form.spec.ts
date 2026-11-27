import { expect, test } from './fixtures';

const OPENING_UUID = 'e2e11111-1111-4111-8111-111111111111';

const openingRow = {
    id: OPENING_UUID,
    store_event_id: null,
    title: 'E2E Build Weekend',
    event_date: '2026-11-21',
    starts_at: '2026-11-21T12:00:00-05:00',
    ends_at: '2026-11-21T21:00:00-05:00',
    seat_capacity: 8,
    walk_in_seats: null,
    hold_buffer_minutes: 15,
    max_party_size: 4,
    max_duration_minutes: null,
    max_reservations_per_customer: null,
    booking_mode: 'public',
    accept_new_bookings: true,
    staff_notes: null,
    changes_locked: false,
    confirmed_reservations_count: 0,
    timezone: 'America/Toronto',
};

test('event rsvp opening edit saves walk-in seats without client error', async ({ page }) => {
    let patchBody: Record<string, unknown> | null = null;
    let walkInSeats: number | null = openingRow.walk_in_seats;

    await page.route('**/api/v1/event-rsvp/settings', async (route) => {
        await route.fulfill({
            status: 200,
            contentType: 'application/json',
            body: JSON.stringify({
                data: {
                    default_seat_capacity: 40,
                    default_hold_buffer_minutes: 15,
                    default_max_party_size: 4,
                    default_max_duration_minutes: null,
                    default_max_reservations_per_customer: null,
                    storefront_page_slug: 'reserve-your-seats',
                    waitlist_admin_emails: [],
                    timezone: 'America/Toronto',
                },
            }),
        });
    });

    await page.route(`**/api/v1/event-rsvp/openings/${OPENING_UUID}`, async (route) => {
        if (route.request().method() === 'GET') {
            await route.fulfill({
                status: 200,
                contentType: 'application/json',
                body: JSON.stringify({ data: { ...openingRow, walk_in_seats: walkInSeats } }),
            });
            return;
        }
        if (route.request().method() === 'PATCH') {
            patchBody = route.request().postDataJSON() as Record<string, unknown>;
            walkInSeats =
                typeof patchBody.walk_in_seats === 'number' ? patchBody.walk_in_seats : null;
            await route.fulfill({
                status: 200,
                contentType: 'application/json',
                body: JSON.stringify({
                    data: { ...openingRow, walk_in_seats: walkInSeats },
                }),
            });
            return;
        }
        await route.continue();
    });

    await page.route(`**/api/v1/event-rsvp/openings/${OPENING_UUID}/reservations**`, async (route) => {
        await route.fulfill({
            status: 200,
            contentType: 'application/json',
            body: JSON.stringify({ data: [] }),
        });
    });

    await page.route(`**/api/v1/event-rsvp/openings/${OPENING_UUID}/waitlist**`, async (route) => {
        await route.fulfill({
            status: 200,
            contentType: 'application/json',
            body: JSON.stringify({ data: [] }),
        });
    });

    await page.goto(`/event-rsvp/openings/${OPENING_UUID}/edit`, { waitUntil: 'domcontentloaded' });

    await expect(page.getByRole('heading', { name: /Edit: E2E Build Weekend/ })).toBeVisible({
        timeout: 30_000,
    });

    const walkIn = page.locator('label').filter({ hasText: 'Walk-in seats' }).locator('input');
    await walkIn.fill('12');

    await page.getByRole('button', { name: 'Save' }).click();

    await expect(page).toHaveURL(new RegExp(`/event-rsvp/openings/${OPENING_UUID}$`), {
        timeout: 15_000,
    });
    expect(patchBody).not.toBeNull();
    expect(patchBody?.walk_in_seats).toBe(12);
    await expect(page.getByText('walk-in held')).toBeVisible();
});
