import { expect, test } from '@playwright/test';

const STOREFRONT =
    process.env.STOREFRONT_BASE_URL ??
    process.env.E2E_STOREFRONT_URL ??
    'https://operationvstudio.com';
const RSVP_PAGE = '/pages/reserve-your-seats';
const E2E_OPENING_ID = '11111111-1111-4111-8111-111111111111';
const E2E_CUSTOMER_GID = 'gid://shopify/Customer/e2e-rsvp';

/** Fit-options slots for the E2E opening (12:00–21:00 America/Toronto). */
function e2eFitSlots(): Array<{
    starts_at: string;
    ends_at: string;
    duration_minutes: number;
}> {
    const slots: Array<{ starts_at: string; ends_at: string; duration_minutes: number }> = [];
    const fmt = (mins: number): string => {
        const hh = String(Math.floor(mins / 60)).padStart(2, '0');
        const mm = String(mins % 60).padStart(2, '0');
        return `2026-11-21T${hh}:${mm}:00-05:00`;
    };
    const openStart = 12 * 60;
    const openEnd = 21 * 60;
    for (let start = openStart; start < openEnd; start += 30) {
        for (let dur = 30; start + dur <= openEnd; dur += 30) {
            slots.push({
                starts_at: fmt(start),
                ends_at: fmt(start + dur),
                duration_minutes: dur,
            });
        }
    }
    return slots;
}

test.describe('Table space RSVP', () => {
    test.beforeEach(async ({ page }) => {
        // Apply signed-in attrs as soon as the RSVP root exists — before deferred theme boot.
        await page.addInitScript((customerGid) => {
            const apply = (): void => {
                const root = document.querySelector('[data-ovs-event-rsvp-root]');
                if (!(root instanceof HTMLElement)) {
                    return;
                }
                root.setAttribute('data-shopify-customer-gid', customerGid);
                root.setAttribute('data-customer-orders-count', '2');
                root.setAttribute('data-customer-email', 'e2e-rsvp@example.test');
                root.setAttribute('data-customer-display-name', 'E2E Builder');
                document
                    .querySelector('[data-customer-signed-in]')
                    ?.setAttribute('data-customer-signed-in', 'true');
            };
            if (document.querySelector('[data-ovs-event-rsvp-root]')) {
                apply();
                return;
            }
            const mo = new MutationObserver(() => {
                if (document.querySelector('[data-ovs-event-rsvp-root]')) {
                    apply();
                    mo.disconnect();
                }
            });
            mo.observe(document.documentElement, { childList: true, subtree: true });
        }, E2E_CUSTOMER_GID);

        await page.route('**/storefront/event-rsvp/bootstrap', async (route) => {
            await route.fulfill({
                status: 200,
                contentType: 'application/json',
                body: JSON.stringify({
                    data: {
                        openings: [
                            {
                                id: E2E_OPENING_ID,
                                title: 'E2E Build Weekend',
                                event_date: '2026-11-21',
                                starts_at: '2026-11-21T12:00:00-05:00',
                                ends_at: '2026-11-21T21:00:00-05:00',
                                max_party_size: 4,
                                max_duration_minutes: null,
                            },
                        ],
                    },
                }),
            });
        });

        await page.route(
            `**/storefront/event-rsvp/openings/${E2E_OPENING_ID}/fit-options`,
            async (route) => {
                if (route.request().method() !== 'POST') {
                    await route.continue();
                    return;
                }
                await route.fulfill({
                    status: 200,
                    contentType: 'application/json',
                    body: JSON.stringify({ data: { slots: e2eFitSlots() } }),
                });
            },
        );

        await page.route(
            `**/storefront/event-rsvp/openings/${E2E_OPENING_ID}/availability`,
            async (route) => {
                if (route.request().method() !== 'POST') {
                    await route.continue();
                    return;
                }

                await route.fulfill({
                    status: 200,
                    contentType: 'application/json',
                    body: JSON.stringify({
                        data: {
                            available: true,
                            alternative_starts: [],
                        },
                    }),
                });
            },
        );

        await page.route(
            `**/storefront/event-rsvp/openings/${E2E_OPENING_ID}/reservations`,
            async (route) => {
                if (route.request().method() !== 'POST') {
                    await route.continue();
                    return;
                }

                const gidHeader =
                    route.request().headers()['x-shopify-customer-gid'] ??
                    route.request().headers()['X-Shopify-Customer-Gid'];
                expect(gidHeader).toBe(E2E_CUSTOMER_GID);

                const post = route.request().postDataJSON() as {
                    party_size: number;
                    starts_at: string;
                    ends_at: string;
                    agreement_accepted?: boolean;
                    agreement_version?: string;
                };
                expect(post.agreement_accepted).toBe(true);
                expect(post.agreement_version).toBe('reservation-v1');

                await route.fulfill({
                    status: 201,
                    contentType: 'application/json',
                    body: JSON.stringify({
                        data: {
                            id: '22222222-2222-4222-8222-222222222222',
                            party_size: post.party_size,
                            starts_at: post.starts_at,
                            ends_at: post.ends_at,
                            status: 'confirmed',
                            agreement_accepted: true,
                            agreement_version: 'reservation-v1',
                            agreement_accepted_at: '2026-11-09T18:00:00+00:00',
                        },
                    }),
                });
            },
        );

        // Prefetch on page init hits this; keep empty unless a test overrides.
        await page.route('**/storefront/event-rsvp/reservations', async (route) => {
            if (route.request().method() !== 'GET') {
                await route.continue();
                return;
            }
            await route.fulfill({
                status: 200,
                contentType: 'application/json',
                body: JSON.stringify({ data: [] }),
            });
        });
    });

    async function seedSignedInCustomer(page: import('@playwright/test').Page): Promise<void> {
        const root = page.locator('[data-ovs-event-rsvp-root]');
        await expect(root).toBeAttached({ timeout: 20_000 });
        await root.evaluate((el, customerGid) => {
            el.setAttribute('data-shopify-customer-gid', customerGid);
            el.setAttribute('data-customer-orders-count', '2');
            el.setAttribute('data-customer-email', 'e2e-rsvp@example.test');
            el.setAttribute('data-customer-display-name', 'E2E Builder');
            document
                .querySelector('[data-customer-signed-in]')
                ?.setAttribute('data-customer-signed-in', 'true');
        }, E2E_CUSTOMER_GID);
    }

    async function waitForIntroReady(page: import('@playwright/test').Page): Promise<void> {
        await seedSignedInCustomer(page);
        const reserveNow = page.locator('[data-rsvp-next]').first();
        await expect(reserveNow).toBeEnabled({ timeout: 20_000 });
    }

    async function assertFullyInViewport(
        page: import('@playwright/test').Page,
        locator: import('@playwright/test').Locator,
        label: string,
    ): Promise<void> {
        await expect(locator, label).toBeVisible();
        const box = await locator.boundingBox();
        expect(box, `${label} bounding box`).toBeTruthy();
        const vp = page.viewportSize();
        expect(vp, 'viewport').toBeTruthy();
        if (!box || !vp) {
            return;
        }
        expect(box.y, `${label} top`).toBeGreaterThanOrEqual(-1);
        expect(box.y + box.height, `${label} bottom`).toBeLessThanOrEqual(vp.height + 1);
        expect(box.x, `${label} left`).toBeGreaterThanOrEqual(-1);
        expect(box.x + box.width, `${label} right`).toBeLessThanOrEqual(vp.width + 1);
    }

    async function confirmReservationForName(page: import('@playwright/test').Page): Promise<void> {
        const nameInput = page.locator('[data-rsvp-reservation-for]');
        await expect(nameInput).toBeVisible({ timeout: 15_000 });
        if (!(await nameInput.inputValue()).trim()) {
            await nameInput.fill('E2E Builder');
        }
        await page.locator('[data-rsvp-reservation-for-ok]').click();
    }

    async function pickStartAndUntil(
        page: import('@playwright/test').Page,
        startLabel: RegExp,
        untilLabel: RegExp,
    ): Promise<void> {
        const startTrigger = page.locator('[data-rsvp-start-trigger]');
        await expect(startTrigger).toBeVisible({ timeout: 15_000 });
        await expect(startTrigger).toBeEnabled();
        await startTrigger.click();

        const picker = page.locator('[data-rsvp-slot-picker-dialog]');
        await expect
            .poll(async () => picker.evaluate((el) => (el as HTMLDialogElement).open))
            .toBe(true);
        await picker.locator('button').filter({ hasText: startLabel }).first().click();

        await expect(page.locator('[data-rsvp-slot-picker-title]')).toHaveText(/Until/i, {
            timeout: 5_000,
        });
        await expect(page.locator('[data-rsvp-slot-picker-hint]')).toContainText(/Starting/i);
        await expect
            .poll(async () => picker.evaluate((el) => (el as HTMLDialogElement).open))
            .toBe(true);
        await picker.locator('button').filter({ hasText: untilLabel }).first().click();
        await expect
            .poll(async () => picker.evaluate((el) => (el as HTMLDialogElement).open))
            .toBe(false);
    }

    async function fillVisitThroughDuration(page: import('@playwright/test').Page): Promise<void> {
        await waitForIntroReady(page);
        await page.locator('[data-rsvp-next]').first().click();

        const dayGrid = page.locator('[data-rsvp-day-grid]');
        const dayCard = dayGrid.locator('button:not([disabled])').first();
        await expect(dayCard).toBeVisible({ timeout: 20_000 });
        await dayCard.click();

        await page.locator('[data-rsvp-party-row] button').first().click();
        await pickStartAndUntil(page, /12:00\s*p\.?m\.?/i, /2:00\s*p\.?m\.?/i);
        await confirmReservationForName(page);
    }

    test('mobile visit dock keeps Back and Confirm fully in viewport', async ({ page }) => {
        await page.setViewportSize({ width: 390, height: 844 });

        const response = await page.goto(
            `${STOREFRONT}${RSVP_PAGE}?e2e-dock=${Date.now()}`,
            { waitUntil: 'domcontentloaded' },
        );
        expect(response?.status() ?? 500).toBeLessThan(400);

        await fillVisitThroughDuration(page);

        const dock = page.locator('[data-rsvp-summary-live]');
        await expect(dock).toBeVisible();
        await expect(dock).toContainText(/E2E Build Weekend|Build Weekend|Reserving on/i);

        const back = dock.locator('[data-rsvp-back]');
        const confirm = dock.locator('[data-rsvp-confirm]');
        await assertFullyInViewport(page, back, 'dock Back after full visit answers');
        await assertFullyInViewport(page, confirm, 'dock Confirm after full visit answers');

        const geometry = await dock.evaluate((el) => {
            const live = el.getBoundingClientRect();
            const backBtn = el.querySelector('[data-rsvp-back]')?.getBoundingClientRect();
            const confirmBtn = el.querySelector('[data-rsvp-confirm]')?.getBoundingClientRect();
            const cs = getComputedStyle(el);
            return {
                liveBottom: live.bottom,
                viewportH: window.innerHeight,
                backBottom: backBtn?.bottom ?? -1,
                confirmBottom: confirmBtn?.bottom ?? -1,
                position: cs.position,
                maxHeight: cs.maxHeight,
                zIndex: Number.parseInt(cs.zIndex, 10),
                isMobileDocked: el.classList.contains('is-mobile-docked'),
                parentIsBody: el.parentElement === document.body,
                parentIsVisitPanel: Boolean(el.closest('[data-rsvp-panel="visit"]')),
            };
        });
        expect(geometry.position).toBe('fixed');
        expect(geometry.isMobileDocked).toBe(true);
        expect(geometry.parentIsBody).toBe(true);
        expect(geometry.zIndex).toBeGreaterThanOrEqual(1001);
        expect(geometry.parentIsVisitPanel).toBe(false);
        expect(geometry.maxHeight === 'none' || geometry.maxHeight === '').toBeTruthy();
        expect(geometry.liveBottom).toBeLessThanOrEqual(geometry.viewportH + 1);
        expect(geometry.backBottom).toBeLessThanOrEqual(geometry.viewportH + 1);
        expect(geometry.confirmBottom).toBeLessThanOrEqual(geometry.viewportH + 1);

        const dockFlag = await page.locator('[data-ovs-event-rsvp-root]').getAttribute('data-rsvp-dock');
        expect(dockFlag).toBe('on');
    });

    test('mobile visit dock survives hard refresh mid-flow', async ({ page }) => {
        await page.setViewportSize({ width: 390, height: 844 });

        const response = await page.goto(
            `${STOREFRONT}${RSVP_PAGE}?e2e-dock-refresh=${Date.now()}`,
            { waitUntil: 'domcontentloaded' },
        );
        expect(response?.status() ?? 500).toBeLessThan(400);

        await fillVisitThroughDuration(page);

        const dock = page.locator('[data-rsvp-summary-live]');
        await expect(dock).toBeVisible();
        await expect(dock.locator('[data-rsvp-confirm]')).toBeVisible();

        await page.reload({ waitUntil: 'domcontentloaded' });

        await expect
            .poll(async () => page.locator('[data-ovs-event-rsvp-root]').getAttribute('data-rsvp-step'), {
                timeout: 20_000,
            })
            .toBe('visit');

        await expect(dock).toBeVisible({ timeout: 20_000 });
        await expect(dock).toContainText(/Reserving on/i);

        const back = dock.locator('[data-rsvp-back]');
        const confirm = dock.locator('[data-rsvp-confirm]');
        await expect(back).toBeVisible();
        await expect(confirm).toBeVisible();
        await assertFullyInViewport(page, back, 'dock Back after refresh');
        await assertFullyInViewport(page, confirm, 'dock Confirm after refresh');

        // Scroll policy into view (post-restore focus target) — dock must stay fixed in viewport.
        await page.locator('[data-rsvp-visit-question="policy"]').scrollIntoViewIfNeeded();
        await expect
            .poll(async () => {
                const box = await confirm.boundingBox();
                const vp = page.viewportSize();
                if (!box || !vp) return false;
                return box.y >= -1 && box.y + box.height <= vp.height + 1;
            })
            .toBe(true);
        await assertFullyInViewport(page, back, 'dock Back after scroll to policy');
        await assertFullyInViewport(page, confirm, 'dock Confirm after scroll to policy');

        const afterScroll = await dock.evaluate((el) => {
            const live = el.getBoundingClientRect();
            const confirmBtn = el.querySelector('[data-rsvp-confirm]')?.getBoundingClientRect();
            const cs = getComputedStyle(el);
            return {
                position: cs.position,
                zIndex: Number.parseInt(cs.zIndex, 10),
                isMobileDocked: el.classList.contains('is-mobile-docked'),
                parentIsBody: el.parentElement === document.body,
                hidden: (el as HTMLElement).hidden,
                liveBottom: live.bottom,
                confirmBottom: confirmBtn?.bottom ?? -1,
                viewportH: window.innerHeight,
                inlinePosition: (el as HTMLElement).style.getPropertyValue('position'),
            };
        });
        expect(afterScroll.hidden).toBe(false);
        expect(afterScroll.position).toBe('fixed');
        expect(afterScroll.isMobileDocked).toBe(true);
        expect(afterScroll.parentIsBody).toBe(true);
        expect(afterScroll.zIndex).toBeGreaterThanOrEqual(1001);
        expect(afterScroll.inlinePosition).toBe('fixed');
        expect(afterScroll.confirmBottom).toBeLessThanOrEqual(afterScroll.viewportH + 1);
        expect(afterScroll.liveBottom).toBeLessThanOrEqual(afterScroll.viewportH + 1);
    });

    test('intro stays interactive while openings bootstrap; loading shows on visit step', async ({
        page,
    }) => {
        let releaseBootstrap: (() => void) | undefined;
        const bootstrapGate = new Promise<void>((resolve) => {
            releaseBootstrap = resolve;
        });

        await page.unroute('**/storefront/event-rsvp/bootstrap');
        await page.route('**/storefront/event-rsvp/bootstrap', async (route) => {
            await bootstrapGate;
            await route.fulfill({
                status: 200,
                contentType: 'application/json',
                body: JSON.stringify({
                    data: {
                        openings: [
                            {
                                id: E2E_OPENING_ID,
                                title: 'E2E Build Weekend',
                                event_date: '2026-11-21',
                                starts_at: '2026-11-21T12:00:00-05:00',
                                ends_at: '2026-11-21T21:00:00-05:00',
                                max_party_size: 4,
                                max_duration_minutes: null,
                            },
                        ],
                    },
                }),
            });
        });

        const response = await page.goto(
            `${STOREFRONT}${RSVP_PAGE}?e2e-intro-load=${Date.now()}`,
            { waitUntil: 'domcontentloaded' },
        );
        expect(response?.status() ?? 500).toBeLessThan(400);

        const root = page.locator('[data-ovs-event-rsvp-root]');
        const welcome = page.locator('[data-rsvp-panel="welcome"]');
        const reserveNow = page.locator('[data-rsvp-next]').first();
        const myReservations = page.locator('[data-rsvp-intro-my-reservations]').first();

        await expect(reserveNow).toBeEnabled({ timeout: 10_000 });
        await expect(myReservations).toBeEnabled();
        await expect(welcome).not.toHaveClass(/is-loading/);
        await expect(welcome).toHaveAttribute('aria-busy', 'false');
        await expect
            .poll(async () =>
                welcome.locator('.ovs-event-rsvp__welcome-grid').evaluate((el) => {
                    const opacity = Number.parseFloat(getComputedStyle(el).opacity);
                    return Number.isFinite(opacity) ? opacity : 1;
                }),
            )
            .toBeGreaterThan(0.9);

        await seedSignedInCustomer(page);
        await reserveNow.click();
        await expect
            .poll(async () => root.getAttribute('data-rsvp-step'), { timeout: 10_000 })
            .toBe('visit');

        // Intro must stay interactive while bootstrap is gated (already asserted above).
        // Embedded openings may paint day cards immediately; otherwise show skeletons.
        const dayGrid = page.locator('[data-rsvp-day-grid]');
        const skeleton = dayGrid.locator('.ovs-event-rsvp__day-card--skeleton').first();
        const liveCard = dayGrid.locator('button:not([disabled])').first();
        await expect
            .poll(async () => {
                if (await skeleton.isVisible().catch(() => false)) return 'skeleton';
                if (await liveCard.isVisible().catch(() => false)) return 'card';
                return 'none';
            }, { timeout: 10_000 })
            .not.toBe('none');

        releaseBootstrap?.();

        const dayCard = dayGrid.locator('button:not([disabled])').first();
        await expect(dayCard).toBeVisible({ timeout: 20_000 });
        await expect(dayGrid.locator('.ovs-event-rsvp__day-card--skeleton')).toHaveCount(0);
    });

    test('primary action: confirm reservation opens success dialog', async ({ page }) => {
        const response = await page.goto(
            `${STOREFRONT}${RSVP_PAGE}?e2e=${Date.now()}`,
            { waitUntil: 'domcontentloaded' },
        );
        expect(response?.status() ?? 500).toBeLessThan(400);

        await fillVisitThroughDuration(page);

        await page.getByRole('button', { name: 'Confirm reservation' }).click();
        const reserveDialog = page.locator('[data-rsvp-reserve-dialog]');
        await expect(reserveDialog).toHaveAttribute('open', '');

        const reserveConfirm = page.locator('[data-rsvp-reserve-now]');
        await expect(reserveConfirm).toBeDisabled();
        await page.locator('[data-rsvp-agreement-checkbox]').check();
        await expect(reserveConfirm).toBeEnabled();
        await reserveConfirm.click();

        await expect(reserveConfirm).not.toHaveText('Reserving…', { timeout: 20_000 });

        const successDialog = page.locator('[data-rsvp-success-dialog]');
        await expect
            .poll(async () => successDialog.evaluate((el) => (el as HTMLDialogElement).open))
            .toBe(true);
        await expect(page.locator('[data-rsvp-success-dialog] h2')).toContainText(/You.re booked/);
    });

    test('selected 8pm–9pm Montreal times match POST body and My reservations list', async ({
        page,
    }) => {
        let posted: {
            starts_at?: string;
            ends_at?: string;
            party_size?: number;
            agreement_accepted?: boolean;
            agreement_version?: string;
        } = {};

        await page.unroute(`**/storefront/event-rsvp/openings/${E2E_OPENING_ID}/reservations`);
        await page.route(
            `**/storefront/event-rsvp/openings/${E2E_OPENING_ID}/reservations`,
            async (route) => {
                if (route.request().method() !== 'POST') {
                    await route.continue();
                    return;
                }
                posted = route.request().postDataJSON() as typeof posted;
                await route.fulfill({
                    status: 201,
                    contentType: 'application/json',
                    body: JSON.stringify({
                        data: {
                            id: '22222222-2222-4222-8222-222222222222',
                            party_size: posted.party_size,
                            starts_at: posted.starts_at,
                            ends_at: posted.ends_at,
                            status: 'confirmed',
                            timezone: 'America/Toronto',
                        },
                    }),
                });
            },
        );

        await page.route('**/storefront/event-rsvp/reservations', async (route) => {
            if (route.request().method() !== 'GET') {
                await route.continue();
                return;
            }
            await route.fulfill({
                status: 200,
                contentType: 'application/json',
                body: JSON.stringify({
                    data: [
                        {
                            id: '22222222-2222-4222-8222-222222222222',
                            opening_id: E2E_OPENING_ID,
                            opening_title: 'E2E Build Weekend',
                            event_date: '2026-11-21',
                            opening_ends_at: '2026-11-21T21:00:00-05:00',
                            party_size: posted.party_size ?? 2,
                            starts_at: posted.starts_at ?? '2026-11-21T20:00:00-05:00',
                            ends_at: posted.ends_at ?? '2026-11-21T21:00:00-05:00',
                            customer_display_name: 'E2E Builder',
                            status: 'confirmed',
                            timezone: 'America/Toronto',
                        },
                    ],
                }),
            });
        });

        const response = await page.goto(
            `${STOREFRONT}${RSVP_PAGE}?e2e-tz=${Date.now()}`,
            { waitUntil: 'domcontentloaded' },
        );
        expect(response?.status() ?? 500).toBeLessThan(400);

        await waitForIntroReady(page);
        await page.locator('[data-rsvp-next]').first().click();

        const dayCard = page.locator('[data-rsvp-day-grid] button:not([disabled])').first();
        await expect(dayCard).toBeVisible({ timeout: 20_000 });
        await dayCard.click();

        await page.locator('[data-rsvp-party-row] button').filter({ hasText: '2' }).click();
        await pickStartAndUntil(page, /8:00\s*p\.?m\.?/i, /9:00\s*p\.?m\.?/i);
        await confirmReservationForName(page);

        await page.getByRole('button', { name: 'Confirm reservation' }).click();
        const reserveDialog = page.locator('[data-rsvp-reserve-dialog]');
        await expect(reserveDialog).toContainText(/8:00\s*p\.?m\.?/i);
        await expect(reserveDialog).toContainText(/9:00\s*p\.?m\.?/i);

        const reserveConfirm = page.locator('[data-rsvp-reserve-now]');
        await expect(reserveConfirm).toBeDisabled();
        await page.locator('[data-rsvp-agreement-checkbox]').check();
        await expect(reserveConfirm).toBeEnabled();
        await reserveConfirm.click();
        await expect
            .poll(async () =>
                page.locator('[data-rsvp-success-dialog]').evaluate((el) => (el as HTMLDialogElement).open),
            )
            .toBe(true);

        expect(posted.starts_at).toMatch(/2026-11-21T20:00:00-0[45]:00/);
        expect(posted.ends_at).toMatch(/2026-11-21T21:00:00-0[45]:00/);
        expect(posted.agreement_accepted).toBe(true);
        expect(posted.agreement_version).toBe('reservation-v1');

        // Admin door-list formatter (same America/Toronto Intl as ERP) must match posted wall clock.
        const adminDoorLabel = await page.evaluate((isoPair) => {
            const fmt = (iso: string) =>
                new Date(iso).toLocaleString('en-CA', {
                    dateStyle: 'medium',
                    timeStyle: 'short',
                    timeZone: 'America/Toronto',
                });
            return `${fmt(isoPair.starts)} – ${fmt(isoPair.ends)}`;
        }, { starts: posted.starts_at!, ends: posted.ends_at! });
        expect(adminDoorLabel).toMatch(/8:00\s*p\.?m\.?/i);
        expect(adminDoorLabel).toMatch(/9:00\s*p\.?m\.?/i);

        await page.locator('[data-rsvp-success-close]').click();
        await page.locator('[data-rsvp-intro-my-reservations]').first().click();

        const myList = page.locator('[data-rsvp-res-list]');
        await expect(myList).toBeVisible({ timeout: 15_000 });
        await expect(myList).toContainText(/8:00\s*p\.?m\.?\s+to\s+9:00\s*p\.?m\.?/i);
        await expect(myList).toContainText(/E2E Builder|For E2E/i);
    });

    test('My reservations is prefetched before the dialog opens', async ({ page }) => {
        let getCount = 0;
        await page.unroute('**/storefront/event-rsvp/reservations');
        await page.route('**/storefront/event-rsvp/reservations', async (route) => {
            if (route.request().method() !== 'GET') {
                await route.continue();
                return;
            }
            getCount += 1;
            await new Promise((resolve) => setTimeout(resolve, 250));
            await route.fulfill({
                status: 200,
                contentType: 'application/json',
                body: JSON.stringify({
                    data: [
                        {
                            id: '33333333-3333-4333-8333-333333333333',
                            opening_id: E2E_OPENING_ID,
                            opening_title: 'E2E Prefetch Weekend',
                            event_date: '2026-11-21',
                            opening_ends_at: '2026-11-21T21:00:00-05:00',
                            party_size: 2,
                            starts_at: '2026-11-21T14:00:00-05:00',
                            ends_at: '2026-11-21T16:00:00-05:00',
                            customer_display_name: 'E2E Prefetch',
                            status: 'confirmed',
                            timezone: 'America/Toronto',
                        },
                    ],
                }),
            });
        });

        await page.setViewportSize({ width: 990, height: 900 });
        const response = await page.goto(`${STOREFRONT}${RSVP_PAGE}?e2e-res-preload=${Date.now()}`, {
            waitUntil: 'domcontentloaded',
        });
        expect(response?.status() ?? 500).toBeLessThan(400);

        await waitForIntroReady(page);
        await expect.poll(() => getCount, { timeout: 15_000 }).toBeGreaterThanOrEqual(1);
        const getsBeforeOpen = getCount;

        await page.locator('[data-rsvp-intro-my-reservations]').first().click();
        const dialog = page.locator('[data-rsvp-res-dialog]');
        await expect
            .poll(async () => dialog.evaluate((el) => (el as HTMLDialogElement).open))
            .toBe(true);

        await expect(page.locator('[data-rsvp-res-empty]')).not.toContainText(
            /Loading your reservations/i,
        );
        await expect(page.locator('[data-rsvp-res-list]')).toContainText(/E2E Prefetch Weekend/i);
        await expect(page.locator('[data-rsvp-res-list]')).toContainText(/For E2E Prefetch/i);
        expect(getCount).toBe(getsBeforeOpen);
    });

    test('eligible customer (orders > 0) skips eligibility dialog', async ({ page }) => {
        await page.setViewportSize({ width: 990, height: 900 });
        const response = await page.goto(`${STOREFRONT}${RSVP_PAGE}?e2e-elig-ok=${Date.now()}`, {
            waitUntil: 'domcontentloaded',
        });
        expect(response?.status() ?? 500).toBeLessThan(400);

        await waitForIntroReady(page);
        await page.locator('[data-ovs-event-rsvp-root]').evaluate((root) => {
            root.setAttribute('data-customer-orders-count', '3');
            root.setAttribute('data-shopify-customer-gid', 'gid://shopify/Customer/e2e-rsvp');
            document
                .querySelector('[data-customer-signed-in]')
                ?.setAttribute('data-customer-signed-in', 'true');
        });

        await page.locator('[data-rsvp-next]').first().click();

        const eligibility = page.locator('[data-rsvp-eligibility-dialog]');
        await expect
            .poll(async () => eligibility.evaluate((el) => (el as HTMLDialogElement).open))
            .toBe(false);
        await expect(page.locator('[data-rsvp-day-grid] button').first()).toBeVisible({
            timeout: 15_000,
        });
        await expect(eligibility).not.toContainText(/You’re ready to reserve|You.re ready to reserve/i);
    });

    test('zero-order account sees blocked eligibility options, not Continue', async ({ page }) => {
        await page.setViewportSize({ width: 990, height: 900 });
        const response = await page.goto(`${STOREFRONT}${RSVP_PAGE}?e2e-elig-zero=${Date.now()}`, {
            waitUntil: 'domcontentloaded',
        });
        expect(response?.status() ?? 500).toBeLessThan(400);

        await waitForIntroReady(page);
        await page.locator('[data-ovs-event-rsvp-root]').evaluate((root) => {
            root.setAttribute('data-customer-orders-count', '0');
            root.setAttribute('data-shopify-customer-gid', 'gid://shopify/Customer/e2e-rsvp');
            document
                .querySelector('[data-customer-signed-in]')
                ?.setAttribute('data-customer-signed-in', 'true');
        });

        await page.locator('[data-rsvp-next]').first().click();

        const eligibility = page.locator('[data-rsvp-eligibility-dialog]');
        await expect
            .poll(async () => eligibility.evaluate((el) => (el as HTMLDialogElement).open))
            .toBe(true);
        await expect(eligibility).toContainText(/at least one order/i);
        await expect(eligibility).toContainText(/Place an order/i);
        await expect(eligibility).toContainText(/Ask a friend/i);
        await expect(eligibility).toContainText(/Walk in/i);
        await expect(eligibility).toContainText(/first-come, first-served/i);
        await expect(eligibility.locator('[data-rsvp-eligibility-continue]')).toBeHidden();
        await expect(eligibility.locator('[data-rsvp-eligibility-shop]')).toBeVisible();
        await expect(eligibility.locator('[data-rsvp-eligibility-login]')).toBeHidden();
        await expect(page.locator('[data-rsvp-panel="visit"]')).toBeHidden();
    });

    test('guest sees blocked eligibility with Log in + Place an order', async ({ page }) => {
        await page.setViewportSize({ width: 990, height: 900 });
        const response = await page.goto(`${STOREFRONT}${RSVP_PAGE}?e2e-elig-guest=${Date.now()}`, {
            waitUntil: 'domcontentloaded',
        });
        expect(response?.status() ?? 500).toBeLessThan(400);

        await waitForIntroReady(page);
        await page.locator('[data-ovs-event-rsvp-root]').evaluate((root) => {
            root.removeAttribute('data-shopify-customer-gid');
            root.setAttribute('data-customer-orders-count', '0');
            document
                .querySelector('[data-customer-signed-in]')
                ?.setAttribute('data-customer-signed-in', 'false');
        });

        await page.locator('[data-rsvp-next]').first().click();

        const eligibility = page.locator('[data-rsvp-eligibility-dialog]');
        await expect
            .poll(async () => eligibility.evaluate((el) => (el as HTMLDialogElement).open))
            .toBe(true);
        await expect(eligibility).toContainText(/Ask a friend/i);
        await expect(eligibility).toContainText(/Walk in/i);
        await expect(eligibility).toContainText(/Log in/i);
        await expect(eligibility.locator('[data-rsvp-eligibility-login]')).toBeVisible();
        await expect(eligibility.locator('[data-rsvp-eligibility-shop]')).toBeVisible();
        await expect(eligibility.locator('[data-rsvp-eligibility-continue]')).toBeHidden();
    });
});
