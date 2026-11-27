import { expect, type Page } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

import {
    loadStorefrontMkCollectionFiltersManifest,
    type MkFiltersManifest,
} from './storefront-mk-collection-filters-manifest';
import { loadStorefrontTsCollectionFiltersManifest } from './storefront-ts-collection-filters-manifest';

const HELPERS_DIR = path.dirname(fileURLToPath(import.meta.url));
const PRICING_TOOL_ROOT = path.resolve(HELPERS_DIR, '../../..');

export const LISTING_CTA_SELECTOR = [
    'button.quick-add__submit',
    'a.quick-add__submit',
    'button.product-form__submit',
    'button[name="add"]',
].join(', ');

/** Canonical listing/PDP CTA copy (visible button text only). */
export const LISTING_CTA_LABEL =
    /^(Add to cart|Sold out|Preorder|Preorder full|Preorder closed|Choose options)$/i;

export const LISTING_CTA_VIEWPORTS = [
    { name: 'mobile', width: 390, height: 844 },
    { name: 'desktop', width: 1400, height: 900 },
] as const;

function pdpSubmitButton(page: Page) {
    return page
        .locator(
            '.product__info-container button.product-form__submit, product-info button.product-form__submit, .product .product-form__buttons button[name="add"]',
        )
        .first();
}

export type ListingCtaExpectation = {
    titleContains: string;
    cta: string;
};

export type ListingCtaCase = {
    name: string;
    path: string;
    gridSelector?: string;
    waitForMkFilters?: boolean;
    requireFullIndex?: boolean;
    allowEmpty?: boolean;
    expectMinVisibleProducts?: number;
    expectCardCtas?: ListingCtaExpectation[];
    expectNoCtas?: boolean;
    expectNoVisibleText?: string[];
    needsPreorderFullFixture?: boolean;
};

export type ListingCtaMatrixCase = NonNullable<MkFiltersManifest['listingCtaMatrixCases']>[number];

function themeRoot(): string {
    const fromEnv = process.env.OVS_SHOPIFY_THEME_PATH?.trim();
    if (fromEnv && fs.existsSync(fromEnv)) {
        return path.resolve(fromEnv);
    }

    return path.resolve(HELPERS_DIR, '../../../../ovs-shopify-theme');
}

export function readMkFilterHandlesFromTheme(): string[] {
    const liquid = fs.readFileSync(
        path.join(themeRoot(), 'snippets/ovs-model-kit-filter-handles.liquid'),
        'utf8',
    );
    const match = liquid.match(/ovs_mk_filter_handles_csv\s*=\s*'([^']+)'/);

    return (match?.[1] ?? '')
        .split(',')
        .map((handle) => handle.trim())
        .filter((handle) => handle !== '');
}

function mergeListingCtaCases(cases: ListingCtaCase[]): ListingCtaCase[] {
    const byPath = new Map<string, ListingCtaCase>();
    for (const listingCase of cases) {
        const existing = byPath.get(listingCase.path);
        byPath.set(listingCase.path, existing ? { ...existing, ...listingCase } : listingCase);
    }

    return [...byPath.values()];
}

export function flattenMkListingCtaCases(): ListingCtaCase[] {
    const manifest = loadStorefrontMkCollectionFiltersManifest();
    const named = manifest.listingCtaCases ?? [];
    const generated: ListingCtaCase[] = [
        {
            name: 'Model kits hub',
            path: '/collections/model-kits',
            waitForMkFilters: true,
        },
        ...readMkFilterHandlesFromTheme().map((handle) => ({
            name: `MK ${handle}`,
            path: `/collections/${handle}`,
            allowEmpty: true,
        })),
        {
            name: 'Pre-orders',
            path: '/collections/pre-orders',
            allowEmpty: false,
        },
        {
            name: 'Homepage featured listings have no CTA',
            path: '/',
            gridSelector: 'ul.product-grid',
            expectNoCtas: true,
        },
        {
            name: 'Search SNAA',
            path: '/search?q=snaa',
            gridSelector: 'ul.product-grid',
            allowEmpty: true,
        },
        {
            name: 'Keychains',
            path: '/collections/keychain',
            allowEmpty: true,
        },
        {
            name: 'CCS Toys',
            path: '/collections/ccs-toys',
            allowEmpty: true,
        },
    ];

    return mergeListingCtaCases([...generated, ...named]);
}

export function flattenTsListingCtaCases(): ListingCtaCase[] {
    const manifest = loadStorefrontTsCollectionFiltersManifest();
    const named = manifest.listingCtaCases ?? [];
    const generated: ListingCtaCase[] = [
        {
            name: 'Tools and supplies hub',
            path: '/collections/tools-and-supplies',
            allowEmpty: true,
        },
        ...manifest.collectionsWithCheckboxFilters.map((collection) => ({
            name: `T&S ${collection.handle}`,
            path: collection.path,
            allowEmpty: true,
        })),
        ...(manifest.listingUniquenessCases ?? []).map((listingCase) => ({
            name: listingCase.name,
            path: listingCase.path,
        })),
    ];

    return mergeListingCtaCases([...generated, ...named]);
}

export function flattenMkListingCtaMatrixCases(): ListingCtaMatrixCase[] {
    return loadStorefrontMkCollectionFiltersManifest().listingCtaMatrixCases ?? [];
}

function phpCli(): { cmd: string; prefixArgs: string[] } {
    if (process.env.E2E_PHP_BIN?.trim()) {
        return { cmd: process.env.E2E_PHP_BIN.trim(), prefixArgs: [] };
    }

    return {
        cmd: 'docker',
        prefixArgs: ['exec', '-w', '/var/www/html', 'pricing-tool-php', 'php'],
    };
}

export function armPreorderFullFixture(): void {
    const { cmd, prefixArgs } = phpCli();
    const script = 'scripts/e2e-storefront-cta-preorder-full-fixture.php';
    execFileSync(cmd, [...prefixArgs, script, 'arm'], {
        cwd: PRICING_TOOL_ROOT,
        stdio: ['ignore', 'pipe', 'pipe'],
        encoding: 'utf8',
        timeout: 180_000,
    });
}

/** Poll live PDP until Liquid shows Preorder full (Shopify inventory CDN lag). */
export async function waitForArmedPreorderFullOnPdp(page: Page): Promise<void> {
    const base = process.env.STOREFRONT_BASE_URL ?? process.env.E2E_STOREFRONT_URL ?? 'https://operationvstudio.com';
    const url = `${base}/products/option-parts-set-quick-01-tactical-kit`;
    const deadline = Date.now() + 90_000;
    let lastText = '';
    while (Date.now() < deadline) {
        await page.goto(`${url}?_=${Date.now()}`, { waitUntil: 'domcontentloaded' });
        const button = pdpSubmitButton(page);
        if ((await button.count()) === 0) {
            await page.waitForTimeout(2500);
            continue;
        }
        await expect(button).toBeVisible({ timeout: 10000 });
        // isolate.js may patch Preorder → Preorder full after /products/{handle}.js
        await page.waitForTimeout(1500);
        lastText = ((await button.innerText()) || '').replace(/\s+/g, ' ').trim();
        if (/preorder full/i.test(lastText)) {
            return;
        }
        await page.waitForTimeout(3000);
    }
    throw new Error(
        `Timed out waiting for Tactical Kit PDP to show Preorder full after fixture arm (last="${lastText}")`,
    );
}

export function restorePreorderFullFixture(): void {
    const { cmd, prefixArgs } = phpCli();
    const script = 'scripts/e2e-storefront-cta-preorder-full-fixture.php';
    try {
        execFileSync(cmd, [...prefixArgs, script, 'restore'], {
            cwd: PRICING_TOOL_ROOT,
            stdio: ['ignore', 'pipe', 'pipe'],
            encoding: 'utf8',
            timeout: 180_000,
        });
    } catch {
        // Restore is best-effort when arm never ran.
    }
}

async function ensureCardTitlesVisible(
    page: Page,
    gridSelector: string,
    titles: string[],
): Promise<void> {
    if (titles.length === 0) {
        return;
    }
    for (let pageNo = 0; pageNo < 8; pageNo += 1) {
        const missing = await page.evaluate(
            ({ selector, needles }) => {
                const roots = [...document.querySelectorAll(selector)];
                const text = roots
                    .flatMap((root) => [...root.querySelectorAll('.grid__item .card__heading, .grid__item a[href*="/products/"]')])
                    .map((el) => (el.textContent || '').replace(/\s+/g, ' ').trim().toLowerCase())
                    .join('\n');
                return needles.filter((needle) => !text.includes(needle.toLowerCase()));
            },
            { selector: gridSelector, needles: titles },
        );
        if (missing.length === 0) {
            return;
        }
        const next = page.locator('a.pagination__item--next, a[aria-label="Next page"]').first();
        if ((await next.count()) === 0) {
            return;
        }
        await next.click();
        await page.waitForTimeout(1200);
    }
}

export async function assertVisibleListingCardsHaveCtas(
    page: Page,
    listingCase: ListingCtaCase,
): Promise<{ count: number; labels: string[] }> {
    const gridSelector = listingCase.gridSelector ?? '#product-grid, ul.product-grid';
    if ((listingCase.expectCardCtas ?? []).length > 0) {
        await ensureCardTitlesVisible(
            page,
            gridSelector,
            (listingCase.expectCardCtas ?? []).map((c) => c.titleContains),
        );
    }
    const result = await page.evaluate(
        ({ selector, ctaSelector }) => {
            const roots = [...document.querySelectorAll(selector)];
            const items = roots
                .flatMap((root) => [...root.querySelectorAll('.grid__item')])
                .filter((item) => {
                    const element = item as HTMLElement;
                    if (element.hasAttribute('hidden') || element.hidden) {
                        return false;
                    }
                    if (window.getComputedStyle(element).display === 'none') {
                        return false;
                    }

                    return Boolean(element.querySelector('a[href*="/products/"]'));
                });

            const missing = items
                .filter((item) => !item.querySelector(ctaSelector))
                .map(
                    (item) =>
                        (item.querySelector('.card__heading, a[href*="/products/"]')?.textContent || '')
                            .replace(/\s+/g, ' ')
                            .trim(),
                );

            const visibleCtaText = (el: Element | null): string =>
                ((el as HTMLElement | null)?.innerText || '').replace(/\s+/g, ' ').trim();

            const labels = items.map((item) => visibleCtaText(item.querySelector(ctaSelector)));

            const cardCtas = items.map((item) => {
                const title = (item.querySelector('.card__heading')?.textContent || '')
                    .replace(/\s+/g, ' ')
                    .trim();
                const cta = visibleCtaText(item.querySelector(ctaSelector));

                return { title, cta };
            });

            return { count: items.length, missing, labels, cardCtas };
        },
        { selector: gridSelector, ctaSelector: LISTING_CTA_SELECTOR },
    );

    if (result.count === 0 && listingCase.allowEmpty) {
        return { count: 0, labels: [] };
    }

    expect(result.count, `${listingCase.name} (${listingCase.path}) had no product cards`).toBeGreaterThan(0);
    if (listingCase.expectMinVisibleProducts !== undefined) {
        expect(result.count).toBeGreaterThanOrEqual(listingCase.expectMinVisibleProducts);
    }

    if (listingCase.expectNoCtas) {
        const withCta = result.cardCtas.filter((card) => card.cta !== '');
        expect(
            withCta,
            `${listingCase.name} homepage cards must not show listing CTAs: ${withCta.map((card) => card.title).join('; ')}`,
        ).toEqual([]);
    }

    if ((listingCase.expectNoVisibleText ?? []).length > 0) {
        const banned = listingCase.expectNoVisibleText ?? [];
        const hits = await page.evaluate(
            ({ selector, phrases }) => {
                const roots = [...document.querySelectorAll(selector)];
                return roots.flatMap((root) => {
                    const text = (root.textContent || '').replace(/\s+/g, ' ');
                    return phrases.filter((phrase) => text.includes(phrase));
                });
            },
            { selector: gridSelector, phrases: banned },
        );
        expect(hits, `${listingCase.name} must not show ${banned.join(', ')}`).toEqual([]);
    }

    if (listingCase.expectNoCtas) {
        return { count: result.count, labels: [] };
    }

    expect(result.missing, `${listingCase.name} cards missing CTA: ${result.missing.join('; ')}`).toEqual([]);

    for (const label of result.labels) {
        expect(label, `${listingCase.name} unexpected CTA "${label}"`).toMatch(LISTING_CTA_LABEL);
    }

    for (const expected of listingCase.expectCardCtas ?? []) {
        const match = result.cardCtas.find((card) =>
            card.title.toLowerCase().includes(expected.titleContains.toLowerCase()),
        );
        expect(match, `${listingCase.name} missing card titled like "${expected.titleContains}"`).toBeTruthy();
        expect(match?.cta, `${expected.titleContains} CTA`).toMatch(new RegExp(expected.cta, 'i'));
    }

    return { count: result.count, labels: result.labels };
}

export async function assertPdpHasListingCta(
    page: Page,
    path: string,
    expected?: RegExp,
    opts?: { expectDisabled?: boolean; expectClickWorks?: boolean },
): Promise<void> {
    await page.goto(path, { waitUntil: 'domcontentloaded' });
    await waitOutCloudflareChallenge(page);
    const button = pdpSubmitButton(page);
    await expect(button).toBeVisible({ timeout: 15000 });
    if (expected) {
        await expect(button).toContainText(expected);
    }
    if (opts?.expectDisabled) {
        await expect(button).toBeDisabled();
    }
    if (opts?.expectClickWorks) {
        await clickListingOrPdpCta(page, { pdp: true });
    }
}

async function findCardCtaButton(
    page: Page,
    titleContains: string,
    gridSelector: string,
): Promise<ReturnType<Page['locator']>> {
    const titleRe = new RegExp(titleContains.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'), 'i');
    const card = page
        .locator(gridSelector)
        .first()
        .locator('.grid__item')
        .filter({ hasText: titleRe })
        .filter({ has: page.locator('a[href*="/products/"]') })
        .first();
    await expect(card).toBeVisible({ timeout: 20000 });
    // Dawn often duplicates quick-add for card layouts; getByRole skips hidden copies.
    return card.getByRole('button', {
        name: /add to cart|sold out|preorder(?: full| closed)?|choose options/i,
    });
}

async function waitForSearchOrPoGrid(page: Page, matrixCase: ListingCtaMatrixCase): Promise<void> {
    if (matrixCase.surface === 'search') {
        await page.waitForFunction(
            () => {
                const items = document.querySelectorAll(
                    '#product-grid .grid__item a[href*="/products/"], ul.product-grid .grid__item a[href*="/products/"]',
                );
                return items.length > 0;
            },
            undefined,
            { timeout: 30000 },
        );
        await page.waitForTimeout(1200);
        return;
    }

    const grid = page.locator('#product-grid').first();
    if ((await grid.count()) > 0) {
        await expect(grid).not.toHaveClass(/ovs-po-filters-pending/, { timeout: 45000 });
        await page.waitForTimeout(1000);
    }
}

/** Cloudflare intermittent managed challenges break serial CTA matrix runs; wait/reload through them. */
async function waitOutCloudflareChallenge(page: Page): Promise<void> {
    const deadline = Date.now() + 90_000;
    let reloads = 0;
    while (Date.now() < deadline) {
        let challenged = false;
        try {
            challenged = await page.evaluate(() => {
                const text = (document.body?.innerText || '').toLowerCase();
                const hasStorefront = Boolean(
                    document.querySelector(
                        '#product-grid, product-info, .product-form__submit, ul.product-grid, [data-ovs-mk-filters]',
                    ),
                );
                if (hasStorefront) {
                    return false;
                }
                return (
                    text.includes('verify you are human') ||
                    text.includes('just a moment') ||
                    text.includes('checking your browser') ||
                    text.includes('connection needs to be verified')
                );
            });
        } catch {
            await page.waitForLoadState('domcontentloaded').catch(() => undefined);
            await page.waitForTimeout(1500);
            continue;
        }
        if (!challenged) {
            return;
        }

        const checkbox = page.locator('input[type="checkbox"]').first();
        if ((await checkbox.count()) > 0) {
            await checkbox.click({ force: true }).catch(() => undefined);
        }
        await page.waitForTimeout(2500);
        if (reloads < 6) {
            reloads += 1;
            await page.reload({ waitUntil: 'domcontentloaded' }).catch(() => undefined);
            await page.waitForTimeout(1500);
        }
    }
}

export async function assertMatrixListingCta(page: Page, matrixCase: ListingCtaMatrixCase): Promise<void> {
    const base = process.env.STOREFRONT_BASE_URL ?? process.env.E2E_STOREFRONT_URL ?? 'https://operationvstudio.com';
    const url = `${base}${matrixCase.path}`;
    await page.goto(url, { waitUntil: 'domcontentloaded' });
    await waitOutCloudflareChallenge(page);

    if (matrixCase.surface === 'pdp') {
        await assertPdpHasListingCta(page, url, new RegExp(matrixCase.cta, 'i'), {
            expectDisabled: matrixCase.expectDisabled,
            expectClickWorks: matrixCase.expectClickWorks,
        });
        return;
    }

    const gridSelector = matrixCase.gridSelector ?? '#product-grid, ul.product-grid';
    const grid = page.locator(gridSelector).first();
    await expect(grid).toBeVisible({ timeout: 20000 });

    if (matrixCase.requireFullIndex || matrixCase.waitForMkFilters) {
        await page.waitForFunction(
            () => {
                const root = document.querySelector('[data-ovs-mk-filters]');
                if (!root) {
                    return true;
                }
                const ready = (window as unknown as { OVS_MK_FILTERS_READY?: boolean }).OVS_MK_FILTERS_READY;
                const indexDone = (window as unknown as { OVS_MK_INDEX_COMPLETE?: boolean }).OVS_MK_INDEX_COMPLETE;
                if (ready === false) {
                    return false;
                }
                return indexDone !== false;
            },
            undefined,
            { timeout: 90000 },
        );
        await page.waitForTimeout(matrixCase.requireFullIndex ? 3000 : 1500);
    } else {
        await waitForSearchOrPoGrid(page, matrixCase);
    }

    const title = matrixCase.titleContains ?? '';
    expect(title, `${matrixCase.name} needs titleContains`).not.toEqual('');

    // Pre-orders shelf can paginate; walk Next only (Dawn also puts --next on Previous).
    if (matrixCase.path.includes('/collections/pre-orders')) {
        const titleRe = new RegExp(title.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'), 'i');
        for (let pageNo = 0; pageNo < 8; pageNo += 1) {
            await waitForSearchOrPoGrid(page, matrixCase);
            const hit = page
                .locator('#product-grid .grid__item, ul.product-grid .grid__item')
                .filter({ hasText: titleRe })
                .filter({ has: page.locator('a[href*="/products/"]') });
            if ((await hit.count()) > 0) {
                break;
            }
            // Title may already be painted before card wrapper settles.
            if (await page.getByRole('link', { name: titleRe }).first().isVisible().catch(() => false)) {
                break;
            }
            const next = page.getByRole('link', { name: 'Next page' });
            if (!(await next.isVisible().catch(() => false))) {
                break;
            }
            await next.click();
            await page.waitForLoadState('domcontentloaded');
            await page.waitForTimeout(1200);
        }
    }

    let button;
    if (matrixCase.surface === 'search') {
        // Product-token cards may use <button> (ATC/Sold out) or <a class="quick-add__submit"> (Pre-order).
        const escapedTitle = title.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        const escapedCta = matrixCase.cta.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        const named = page.getByRole('button', {
            name: new RegExp(`${escapedCta}.*${escapedTitle}|${escapedTitle}.*${escapedCta}`, 'i'),
        });
        if ((await named.count()) > 0) {
            button = named.first();
        } else {
            const card = page
                .locator('#product-grid .grid__item, ul.product-grid .grid__item, li.grid__item')
                .filter({ hasText: new RegExp(escapedTitle, 'i') })
                .first();
            await expect(card).toBeVisible({ timeout: 20000 });
            button = card.locator('a.quick-add__submit, button.quick-add__submit').first();
        }
        await expect(button).toBeVisible({ timeout: 20000 });
    } else {
        button = await findCardCtaButton(page, title, gridSelector);
        await expect(button).toBeVisible();
    }
    await expect(button).toContainText(new RegExp(matrixCase.cta, 'i'));

    if (matrixCase.expectDisabled) {
        await expect(button).toBeDisabled();
    }

    if (matrixCase.expectClickWorks) {
        await clickListingOrPdpCta(page, {
            titleContains: title,
            gridSelector,
            searchAccessible: matrixCase.surface === 'search',
            cta: matrixCase.cta,
        });
    }

    if (matrixCase.expectOnPhotoBadgeSelector) {
        const card = page
            .locator(gridSelector)
            .first()
            .locator('.grid__item')
            .filter({ hasText: new RegExp(title.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'), 'i') })
            .first();
        const badge = card.locator(matrixCase.expectOnPhotoBadgeSelector).first();
        await expect(badge).toBeVisible();
        const geometry = await card.evaluate((cardEl, selector) => {
            const el = cardEl.querySelector(selector) as HTMLElement | null;
            if (!el) {
                return null;
            }
            const inner = cardEl.querySelector('.card__inner') as HTMLElement | null;
            if (!inner) {
                return { ok: false, reason: 'no card__inner' };
            }
            const style = window.getComputedStyle(el);
            const badgeRect = el.getBoundingClientRect();
            const innerRect = inner.getBoundingClientRect();
            const photoBottom = innerRect.top + innerRect.width;
            const absolute = style.position === 'absolute' || style.position === 'fixed';
            const inPhoto =
                badgeRect.top >= innerRect.top - 4 &&
                badgeRect.bottom <= photoBottom + 8 &&
                badgeRect.left >= innerRect.left - 8 &&
                badgeRect.right <= innerRect.right + 8;

            return { ok: absolute && inPhoto, absolute, inPhoto };
        }, matrixCase.expectOnPhotoBadgeSelector);
        expect(geometry?.ok, `${matrixCase.name} photo badge geometry`).toBe(true);
    }
}

export async function clickListingOrPdpCta(
    page: Page,
    opts: {
        pdp?: boolean;
        titleContains?: string;
        gridSelector?: string;
        searchAccessible?: boolean;
        cta?: string;
    },
): Promise<void> {
    const before = await page.evaluate(() => {
        const bubble = document.querySelector('.cart-count-bubble span[aria-hidden="true"]');
        return bubble ? Number.parseInt((bubble.textContent || '0').trim(), 10) || 0 : 0;
    });

    let clickedLabel = '';
    if (opts.pdp) {
        const button = pdpSubmitButton(page);
        await expect(button).toBeEnabled();
        clickedLabel = ((await button.innerText()) || '').toLowerCase();
        await button.click();
    } else if (opts.searchAccessible) {
        const title = opts.titleContains ?? '';
        const cta = opts.cta ?? 'Add to cart';
        const escapedTitle = title.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        const escapedCta = cta.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        let button = page.getByRole('button', {
            name: new RegExp(`${escapedCta}.*${escapedTitle}|${escapedTitle}.*${escapedCta}`, 'i'),
        });
        if ((await button.count()) === 0) {
            button = page
                .locator('#product-grid .grid__item, ul.product-grid .grid__item, li.grid__item')
                .filter({ hasText: new RegExp(escapedTitle, 'i') })
                .first()
                .locator('a.quick-add__submit, button.quick-add__submit');
        }
        await expect(button.first()).toBeVisible();
        clickedLabel = ((await button.first().innerText()) || '').toLowerCase();
        if (clickedLabel.includes('add to cart')) {
            const hasSpinner = await button.first().locator('.loading__spinner').count();
            expect(hasSpinner, 'Add to cart must include .loading__spinner').toBeGreaterThan(0);
        }
        // Links are always "enabled"; buttons must not be disabled.
        if ((await button.first().evaluate((el) => el.tagName)) === 'BUTTON') {
            await expect(button.first()).toBeEnabled();
        }
        await button.first().click();
    } else {
        const gridSelector = opts.gridSelector ?? '#product-grid, ul.product-grid';
        const title = opts.titleContains ?? '';
        const button = await findCardCtaButton(page, title, gridSelector);
        // MK filter-synthesized cards stay disabled until variant id hydrates from /products/{handle}.js.
        await expect(button).toBeEnabled({ timeout: 45000 });
        clickedLabel = ((await button.innerText()) || '').toLowerCase();
        if (clickedLabel.includes('add to cart')) {
            const hasSpinner = await button.locator('.loading__spinner').count();
            expect(hasSpinner, 'Add to cart must include .loading__spinner').toBeGreaterThan(0);
        }
        await button.click();
    }

    await page.waitForFunction(
        (prev) => {
            const drawer = document.querySelector('cart-drawer');
            const open = drawer?.classList.contains('active') || drawer?.hasAttribute('open');
            const bubble = document.querySelector('.cart-count-bubble span[aria-hidden="true"]');
            const count = bubble ? Number.parseInt((bubble.textContent || '0').trim(), 10) || 0 : 0;
            const stuckLoading = document.querySelector(
                'button.quick-add__submit.loading[aria-disabled="true"], button.product-form__submit.loading[aria-disabled="true"]',
            );
            return Boolean(open || count > prev) && !stuckLoading;
        },
        before,
        { timeout: /preorder|pre-order/.test(clickedLabel) ? 25000 : 15000 },
    );
}
