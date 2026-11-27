import { expect, test } from '@playwright/test';

import {
    flattenSearchIntentCollectionHopCases,
    flattenSearchIntentDirectNavCases,
    flattenSearchIntentSubmitCases,
    isOperatorFlaggedCase,
    loadStorefrontSearchIntentManifest,
    operatorFlaggedSkipTitle,
    type SearchIntentSubmitCase,
    type SearchIntentTitleMatch,
} from './helpers/storefront-search-intent-manifest';

const STOREFRONT_BASE_URL =
    process.env.STOREFRONT_BASE_URL ??
    process.env.E2E_STOREFRONT_URL ??
    'https://operationvstudio.com';

const manifest = loadStorefrontSearchIntentManifest();
const SUBMIT_CASES = flattenSearchIntentSubmitCases(manifest);
const COLLECTION_HOP_CASES = flattenSearchIntentCollectionHopCases(manifest);
const DIRECT_NAV_CASES = flattenSearchIntentDirectNavCases(manifest);

async function clearSearchSession(page: import('@playwright/test').Page): Promise<void> {
    await page.evaluate(() => sessionStorage.removeItem('ovs_search_display_query'));
}

async function openTemplateSearchSurface(
    page: import('@playwright/test').Page,
    viewport: 'desktop' | 'mobile' = 'desktop',
): Promise<void> {
    if (viewport === 'mobile') {
        await page.setViewportSize({ width: 390, height: 844 });
    } else {
        await page.setViewportSize({ width: 1400, height: 900 });
    }

    await page.goto(`${STOREFRONT_BASE_URL}/search`, { waitUntil: 'domcontentloaded' });
    await clearSearchSession(page);

    const searchInput = page.locator('#Search-In-Template');
    await expect(searchInput).toBeVisible({ timeout: 15000 });
}

async function waitForSearchReady(
    page: import('@playwright/test').Page,
    titleMatch?: SearchIntentTitleMatch,
    expectProductTokenSearch?: boolean,
): Promise<number> {
    const expectGuard = Boolean(titleMatch);
    const expectProductToken = titleMatch === 'product_token' || Boolean(expectProductTokenSearch);
    await page.waitForFunction(
        ({ guardRequired, productToken }) => {
            const root = document.querySelector('[data-ovs-search-telemetry-root]');
            if (!root) {
                return false;
            }
            const gridList = document.querySelector('#product-grid ul.product-grid, #product-grid');
            const gridBlocked =
                gridList instanceof HTMLElement && getComputedStyle(gridList).visibility === 'hidden';
            if (gridBlocked) {
                return false;
            }
            if (productToken) {
                return root.getAttribute('data-ovs-product-token-search-applied') === '1';
            }
            if (guardRequired && root.getAttribute('data-ovs-guard-filter-applied') === '1') {
                return true;
            }
            if (root.getAttribute('data-ovs-taxonomy-search-applied') === '1') {
                return true;
            }
            if (root.getAttribute('data-ovs-product-token-search-applied') === '1') {
                return true;
            }
            if (root.getAttribute('data-ovs-guard-filter-applied') === '1') {
                return true;
            }
            return document.querySelectorAll('#product-grid li.grid__item:not([hidden])').length > 0;
        },
        { guardRequired: expectGuard, productToken: expectProductToken },
        { timeout: expectProductToken ? 45000 : 22000 },
    );

    await page.waitForTimeout(400);

    const visibleCount = await page.evaluate(() => {
        const root = document.querySelector('[data-ovs-search-telemetry-root]');
        const fromAttr = root?.getAttribute('data-ovs-search-guard-visible-count');
        if (fromAttr) {
            return Number.parseInt(fromAttr, 10);
        }
        return document.querySelectorAll('#product-grid li.grid__item:not([hidden])').length;
    });

    return visibleCount;
}

async function assertSearchProductGridIntegrity(
    page: import('@playwright/test').Page,
    minVisibleForRowLayout = 0,
): Promise<void> {
    const ok = await page.evaluate((minVisible) => {
        const container = document.getElementById('product-grid');
        if (!container) {
            return false;
        }

        const orphanListItems = Array.from(container.children).filter((node) => node.tagName === 'LI');
        if (orphanListItems.length > 0) {
            return false;
        }

        const list =
            container.tagName === 'UL'
                ? container
                : container.querySelector('ul.product-grid, ul.grid');
        if (!(list instanceof HTMLElement)) {
            return false;
        }

        if (minVisible >= 2 && window.innerWidth >= 990) {
            const visible = [...list.querySelectorAll('li.grid__item:not([hidden])')];
            if (visible.length >= 2) {
                const first = visible[0].getBoundingClientRect();
                const second = visible[1].getBoundingClientRect();
                const sameRow = Math.abs(first.top - second.top) < 80;
                const sideBySide = second.left > first.left + 40;
                if (!sameRow || !sideBySide) {
                    return false;
                }
            }
        }

        return true;
    }, minVisibleForRowLayout);

    expect(ok).toBe(true);
}

async function readVisibleProductTitles(page: import('@playwright/test').Page): Promise<string[]> {
    return page.evaluate(() => {
        const titles: string[] = [];
        document.querySelectorAll('#product-grid li.grid__item').forEach((item) => {
            if (item instanceof HTMLElement && item.hidden) {
                return;
            }
            const link = item.querySelector('.card__heading a');
            const text = link?.textContent?.trim() ?? '';
            if (text !== '') {
                titles.push(text);
            }
        });

        return titles;
    });
}

async function assertTitlePurity(
    page: import('@playwright/test').Page,
    titleMatch: SearchIntentTitleMatch | undefined,
    submitQuery: string,
    filterPhraseKey: string | undefined,
): Promise<void> {
    if (!titleMatch) {
        return;
    }

    await page.evaluate(
        ({ titleMatch, submitQuery, filterPhraseKey }) => {
            const phraseKey = (filterPhraseKey || submitQuery).trim().toLowerCase();
            document.querySelectorAll('#product-grid li.grid__item').forEach((item) => {
                if (item instanceof HTMLElement && item.hidden) {
                    return;
                }
                const link = item.querySelector('.card__heading a');
                const text = link?.textContent?.trim() ?? '';
                if (text === '') {
                    return;
                }
                let ok = true;
                if (titleMatch === 'product_token') {
                    const domFn = window.OVS_rowMatchesProductTokenFromDom;
                    if (typeof domFn === 'function') {
                        ok = domFn(text, phraseKey, item);
                    } else {
                        const tokenFn = window.OVS_titleContainsToken;
                        const normFn = window.OVS_normalizeSearchTitle;
                        if (typeof tokenFn !== 'function' || typeof normFn !== 'function') {
                            throw new Error('Missing OVS_titleContainsToken for product_token');
                        }
                        ok = tokenFn(normFn(text), phraseKey);
                    }
                } else {
                    const fn =
                        titleMatch === 'grade_kit'
                            ? window.OVS_titleMatchesGradeKit
                            : titleMatch === 'subline_kit'
                              ? window.OVS_titleMatchesSublineKit
                              : window.OVS_titleMatchesProductGuard;
                    if (typeof fn !== 'function') {
                        throw new Error(`Missing OVS title matcher for ${titleMatch}`);
                    }
                    ok =
                        (titleMatch === 'grade_kit' || titleMatch === 'subline_kit') &&
                        typeof fn === 'function' &&
                        fn.length >= 3
                            ? fn(text, phraseKey, item)
                            : fn(text, phraseKey);
                }
                if (!ok) {
                    throw new Error(`Title failed ${titleMatch}: ${text}`);
                }
            });
        },
        {
            titleMatch,
            submitQuery,
            filterPhraseKey,
        },
    );
}

async function assertListingCtaMin(page: import('@playwright/test').Page, min: number): Promise<void> {
    const result = await page.evaluate(() => {
        let count = 0;
        let addToCartMissingSpinner = 0;
        document.querySelectorAll('#product-grid li.grid__item:not([hidden])').forEach((item) => {
            const hasQuickAdd = item.querySelector('.quick-add .quick-add__submit, .quick-add a.quick-add__submit');
            if (hasQuickAdd) {
                count += 1;
            }
            // Regression: product-token search used to omit .loading__spinner; product-form.js
            // then threw on submit and left .button.loading (transparent label / dead CTA).
            item.querySelectorAll('product-form button.quick-add__submit[name="add"]:not([disabled])').forEach(
                (btn) => {
                    const label = (btn.textContent || '').replace(/\s+/g, ' ').trim().toLowerCase();
                    if (label.includes('add to cart') && !btn.querySelector('.loading__spinner')) {
                        addToCartMissingSpinner += 1;
                    }
                },
            );
        });
        return { count, addToCartMissingSpinner };
    });
    expect(result.addToCartMissingSpinner).toBe(0);
    expect(result.count).toBeGreaterThanOrEqual(min);
}

async function assertAddToCartWorks(page: import('@playwright/test').Page): Promise<void> {
    const before = await page.evaluate(() => {
        const bubble = document.querySelector('.cart-count-bubble span[aria-hidden="true"]');
        return bubble ? Number.parseInt((bubble.textContent || '0').trim(), 10) || 0 : 0;
    });

    const clicked = await page.evaluate(() => {
        const btn = document.querySelector(
            '#product-grid li.grid__item:not([hidden]) product-form button.quick-add__submit[name="add"]:not([disabled])',
        ) as HTMLButtonElement | null;
        if (!btn || !btn.querySelector('.loading__spinner')) {
            return false;
        }
        btn.click();
        return true;
    });
    expect(clicked).toBe(true);

    await page.waitForFunction(
        (prev) => {
            const drawer = document.querySelector('cart-drawer');
            const open = drawer?.classList.contains('active') || drawer?.hasAttribute('open');
            const bubble = document.querySelector('.cart-count-bubble span[aria-hidden="true"]');
            const count = bubble ? Number.parseInt((bubble.textContent || '0').trim(), 10) || 0 : 0;
            const stuckLoading = document.querySelector(
                'product-form button.quick-add__submit.loading[aria-disabled="true"]',
            );
            return Boolean(open || count > prev) && !stuckLoading;
        },
        before,
        { timeout: 15000 },
    );
}

async function assertProductImagesMin(page: import('@playwright/test').Page, min: number): Promise<void> {
    const imageCount = await page.evaluate(() => {
        let count = 0;
        document.querySelectorAll('#product-grid li.grid__item:not([hidden])').forEach((item) => {
            const img = item.querySelector('.card__media img') as HTMLImageElement | null;
            if (!img) {
                return;
            }
            const src = (img.currentSrc || img.src || '').trim();
            if (src !== '' && !src.endsWith('/') && img.naturalWidth !== 0) {
                count += 1;
                return;
            }
            // naturalWidth can be 0 while still loading; require a non-empty http(s) src.
            if (/^https?:\/\//i.test(src) || src.startsWith('//') || src.includes('cdn/shop')) {
                count += 1;
            }
        });
        return count;
    });
    expect(imageCount).toBeGreaterThanOrEqual(min);
}

async function assertProductTokenPaginationHorizontal(page: import('@playwright/test').Page): Promise<void> {
    const ok = await page.evaluate(() => {
        const list = document.querySelector('[data-ovs-product-token-pagination] .pagination__list');
        if (!(list instanceof HTMLElement)) {
            return false;
        }
        const items = [...list.querySelectorAll('li')].filter((li) => li.querySelector('a, span'));
        if (items.length < 2) {
            return true;
        }
        const first = items[0].getBoundingClientRect();
        const second = items[1].getBoundingClientRect();
        return Math.abs(first.top - second.top) < 24 && second.left > first.left + 20;
    });
    expect(ok).toBe(true);
}

async function assertSearchOutcome(
    page: import('@playwright/test').Page,
    opts: {
        titleMatch?: SearchIntentTitleMatch;
        submitQuery: string;
        filterPhraseKey?: string;
        minVisibleProducts?: number;
        expectVisibleTextAny?: string[];
        expectAbsentVisibleTextAny?: string[];
        expectProductTokenSearch?: boolean;
        expectListingCtaMin?: number;
        expectAddToCartWorks?: boolean;
        expectProductImagesMin?: number;
        expectProductTokenPaginationHorizontal?: boolean;
        expectShopifyPaginationHiddenWhenFiltered?: boolean;
        expectSearchResultsEmptyMessage?: boolean;
    },
): Promise<{ visibleCount: number; titles: string[] }> {
    const visibleCount = await waitForSearchReady(page, opts.titleMatch, opts.expectProductTokenSearch);
    const minVisible = opts.minVisibleProducts ?? 1;
    expect(visibleCount).toBeGreaterThanOrEqual(minVisible);

    const titles = await readVisibleProductTitles(page);
    expect(titles.length).toBeGreaterThanOrEqual(minVisible);

    if (page.url().includes('/search') && minVisible >= 1) {
        const searchChrome = await page.evaluate(() => {
            const sidebar = document.querySelector('#main-search-filters');
            const gridList = document.querySelector('#product-grid ul.product-grid');
            return {
                facetsHidden:
                    !sidebar ||
                    (sidebar instanceof HTMLElement && getComputedStyle(sidebar).display === 'none'),
                gridVisible:
                    gridList instanceof HTMLElement && getComputedStyle(gridList).visibility !== 'hidden',
            };
        });
        expect(searchChrome.facetsHidden).toBe(true);
        expect(searchChrome.gridVisible).toBe(true);
    }

    await assertTitlePurity(page, opts.titleMatch, opts.submitQuery, opts.filterPhraseKey);

    if (opts.expectVisibleTextAny?.length) {
        const joined = titles.join('\n');
        const anyHit = opts.expectVisibleTextAny.some((needle) => joined.includes(needle));
        expect(anyHit).toBe(true);
    }

    if (opts.expectAbsentVisibleTextAny?.length) {
        for (const forbidden of opts.expectAbsentVisibleTextAny) {
            for (const title of titles) {
                expect(title).not.toContain(forbidden);
            }
        }
    }

    if (opts.expectProductTokenSearch) {
        await page.waitForFunction(
            () => {
                const root = document.querySelector('[data-ovs-search-telemetry-root]');
                if (!root) {
                    return false;
                }
                const cacheNode = document.getElementById('ovs-mk-index-cache');
                let cacheLen = 0;
                try {
                    const parsed = JSON.parse(cacheNode?.textContent || '{}');
                    cacheLen = Array.isArray(parsed.p) ? parsed.p.length : 0;
                } catch {
                    cacheLen = 0;
                }
                if (cacheLen < 50) {
                    return false;
                }
                return root.getAttribute('data-ovs-product-token-search-applied') === '1';
            },
            undefined,
            { timeout: 30000 },
        );

        const tokenState = await page.evaluate(() => {
            const root = document.querySelector('[data-ovs-search-telemetry-root]');
            const total = Number.parseInt(root?.getAttribute('data-ovs-search-index-total-matches') ?? '0', 10);
            const customPagination = document.querySelector('[data-ovs-product-token-pagination]');
            const shopifyPagination = document.querySelector(
                '.template-search .pagination-wrapper:not([data-ovs-product-token-pagination])',
            );
            const sidebar = document.querySelector('#main-search-filters');
            const sidebarHidden =
                !sidebar ||
                (sidebar instanceof HTMLElement &&
                    (sidebar.hidden === true || getComputedStyle(sidebar).display === 'none'));
            return {
                applied: root?.getAttribute('data-ovs-product-token-search-applied') === '1',
                productTokenLayout: root?.getAttribute('data-ovs-search-product-token-layout') === '1',
                hasNote: Boolean(document.getElementById('ovs-search-facet-honesty-note')),
                sidebarHidden,
                totalMatches: total,
                customPaginationVisible: customPagination instanceof HTMLElement && !customPagination.hidden,
                shopifyPaginationHidden:
                    !shopifyPagination ||
                    (shopifyPagination instanceof HTMLElement && shopifyPagination.hidden === true),
            };
        });
        expect(tokenState.applied).toBe(true);
        expect(tokenState.productTokenLayout).toBe(true);
        expect(tokenState.hasNote).toBe(false);
        expect(tokenState.sidebarHidden).toBe(true);
        expect(tokenState.shopifyPaginationHidden).toBe(true);
        if (tokenState.totalMatches > 24) {
            expect(tokenState.customPaginationVisible).toBe(true);
        }
    }

    if (opts.titleMatch && !opts.expectProductTokenSearch) {
        const domCount = await page.evaluate(() => {
            return document.querySelectorAll('#product-grid li.grid__item:not([hidden])').length;
        });
        expect(domCount).toBe(visibleCount);

        const paginationHidden = await page.evaluate(() => {
            const wrap = document.querySelector('.template-search .pagination-wrapper');
            return !wrap || wrap.hidden === true;
        });
        expect(paginationHidden).toBe(true);
    }

    if (opts.expectShopifyPaginationHiddenWhenFiltered) {
        const orphanPagination = await page.evaluate(() => {
            const visibleCards = document.querySelectorAll('#product-grid li.grid__item:not([hidden])').length;
            const shopifyPagination = document.querySelector(
                '.template-search .pagination-wrapper:not([data-ovs-product-token-pagination])',
            );
            if (visibleCards === 0 && shopifyPagination instanceof HTMLElement && !shopifyPagination.hidden) {
                return true;
            }
            return false;
        });
        expect(orphanPagination).toBe(false);
    }

    if (opts.expectListingCtaMin != null && opts.expectListingCtaMin > 0) {
        await assertListingCtaMin(page, opts.expectListingCtaMin);
    }

    if (opts.expectAddToCartWorks) {
        await assertAddToCartWorks(page);
    }

    if (opts.expectProductImagesMin != null && opts.expectProductImagesMin > 0) {
        await assertProductImagesMin(page, opts.expectProductImagesMin);
    } else if (opts.expectProductTokenSearch) {
        // Product-token grids must never ship title/price-only blank photo boxes.
        await assertProductImagesMin(page, Math.min(opts.minVisibleProducts ?? 1, 4));
    }

    if (opts.expectProductTokenPaginationHorizontal) {
        await assertProductTokenPaginationHorizontal(page);
    }

    if (opts.expectSearchResultsEmptyMessage) {
        const emptyState = await page.evaluate(() => {
            const panel = document.querySelector('[data-ovs-search-results-empty-panel]');
            const latest = panel?.querySelector('[data-ovs-search-empty-link="latest-arrivals"]');
            const catalog = panel?.querySelector('[data-ovs-search-empty-link="all-model-kits"]');
            return {
                text: panel?.textContent?.trim() ?? '',
                latestHref: latest instanceof HTMLAnchorElement ? latest.getAttribute('href') : null,
                catalogHref: catalog instanceof HTMLAnchorElement ? catalog.getAttribute('href') : null,
            };
        });
        expect(emptyState.text.toLowerCase()).toContain('no results found');
        expect(emptyState.text).toContain('You might find what you’re looking for here:');
        expect(emptyState.latestHref).toBe('/collections/model-kits?ovs_mk_latest_arrival=y');
        expect(emptyState.catalogHref).toBe('/collections/model-kits');
    }

    await assertSearchProductGridIntegrity(page, minVisible);

    return { visibleCount, titles };
}

for (const testCase of SUBMIT_CASES) {
    const submitTitle = operatorFlaggedSkipTitle(`search intent submit: ${testCase.id}`, testCase.regressionReview);
    const runSubmit = isOperatorFlaggedCase(testCase.regressionReview) ? test.skip : test;
    runSubmit(submitTitle, async ({ page }) => {
        const surface = testCase.surface ?? 'template';
        await openTemplateSearchSurface(page, surface === 'template-mobile' ? 'mobile' : 'desktop');

        const searchInput = page.locator('#Search-In-Template');
        const started = Date.now();

        await searchInput.fill(testCase.submitQuery);
        await searchInput.press('Enter');

        await page.waitForURL((url) => url.href.includes(testCase.expectPathContains), {
            timeout: 22000,
        });

        if (testCase.id === 'verka-nu' || testCase.id === 'verka-nu-mobile') {
            await page.waitForURL(
                (url) => {
                    const q = (url.searchParams.get('q') ?? '').toLowerCase();
                    return q.includes('verka') || (q.includes('nu') && q.includes('ver'));
                },
                { timeout: 15000 },
            );
        }

        if (testCase.expectUrlQueryContains) {
            expect(page.url()).toContain(testCase.expectUrlQueryContains);
        }

        await assertSearchOutcome(page, {
            titleMatch: testCase.titleMatch,
            submitQuery: testCase.submitQuery,
            filterPhraseKey: testCase.filterPhraseKey,
            minVisibleProducts: testCase.minVisibleProducts,
            expectVisibleTextAny: testCase.expectVisibleTextAny,
            expectAbsentVisibleTextAny: testCase.expectAbsentVisibleTextAny,
            expectProductTokenSearch: testCase.expectProductTokenSearch,
            expectSearchResultsEmptyMessage: testCase.expectSearchResultsEmptyMessage,
            expectListingCtaMin: testCase.expectListingCtaMin,
            expectAddToCartWorks: testCase.expectAddToCartWorks,
            expectProductImagesMin: testCase.expectProductImagesMin,
            expectProductTokenPaginationHorizontal: testCase.expectProductTokenPaginationHorizontal,
            expectShopifyPaginationHiddenWhenFiltered: testCase.expectShopifyPaginationHiddenWhenFiltered,
        });

        const elapsedMs = Date.now() - started;
        test.info().annotations.push({
            type: 'search_submit_to_ready_ms',
            description: String(elapsedMs),
        });

        if (testCase.maxSubmitToReadyMs) {
            expect(elapsedMs).toBeLessThanOrEqual(testCase.maxSubmitToReadyMs);
        }
    });
}

for (const hopCase of COLLECTION_HOP_CASES) {
    const hopTitle = operatorFlaggedSkipTitle(`search intent collection hop: ${hopCase.id}`, hopCase.regressionReview);
    const runHop = isOperatorFlaggedCase(hopCase.regressionReview) ? test.skip : test;
    runHop(hopTitle, async ({ page }) => {
        await openTemplateSearchSurface(page);

        const searchInput = page.locator('#Search-In-Template');
        await searchInput.fill(hopCase.submitQuery);
        await searchInput.press('Enter');

        await page.waitForURL((url) => url.href.includes(hopCase.expectPathContains), {
            timeout: 22000,
        });
    });
}

for (const navCase of DIRECT_NAV_CASES) {
    const navTitle = operatorFlaggedSkipTitle(`search intent direct nav: ${navCase.id}`, navCase.regressionReview);
    const runNav = isOperatorFlaggedCase(navCase.regressionReview) ? test.skip : test;
    runNav(navTitle, async ({ page }) => {
        await page.goto(`${STOREFRONT_BASE_URL}${navCase.path}`, { waitUntil: 'domcontentloaded' });
        // Phrase-shape may rewrite unquoted ?q= into a quoted canonical (second navigation).
        if (navCase.path.includes('/search?q=') && !navCase.path.includes('%22')) {
            await page.waitForURL(
                (url) => {
                    const q = url.searchParams.get('q') ?? '';
                    return q.startsWith('"') || url.pathname.includes('/search');
                },
                { timeout: 10000 },
            );
        }
        await clearSearchSession(page);

        if (navCase.path.includes('page=2')) {
            await page.waitForURL(
                (url) => {
                    const pageNum = url.searchParams.get('page');
                    return pageNum === null || pageNum === '1';
                },
                { timeout: 20000 },
            );
        }

        if (navCase.poisonSessionDisplayQuery) {
            await page.evaluate((displayQuery) => {
                sessionStorage.setItem('ovs_search_display_query', displayQuery);
            }, navCase.poisonSessionDisplayQuery);
            await page.reload({ waitUntil: 'domcontentloaded' });
        }

        if (navCase.expectSearchInputContains) {
            const inputValue = await page.locator('#Search-In-Template').inputValue();
            expect(inputValue.toLowerCase()).toContain(navCase.expectSearchInputContains.toLowerCase());
        }

        if (navCase.expectSearchInputMustNotContain) {
            const inputValue = await page.locator('#Search-In-Template').inputValue();
            expect(inputValue.toLowerCase()).not.toContain(
                navCase.expectSearchInputMustNotContain.toLowerCase(),
            );
        }

        const started = Date.now();

        await assertSearchOutcome(page, {
            titleMatch: navCase.titleMatch,
            submitQuery: navCase.seedSessionDisplayQuery ?? navCase.filterPhraseKey ?? '',
            filterPhraseKey: navCase.filterPhraseKey,
            minVisibleProducts: navCase.minVisibleProducts,
            expectVisibleTextAny: navCase.expectVisibleTextAny,
            expectAbsentVisibleTextAny: navCase.expectAbsentVisibleTextAny,
            expectProductTokenSearch: navCase.expectProductTokenSearch,
            expectListingCtaMin: navCase.expectListingCtaMin,
            expectProductTokenPaginationHorizontal: navCase.expectProductTokenPaginationHorizontal,
            expectShopifyPaginationHiddenWhenFiltered: navCase.expectShopifyPaginationHiddenWhenFiltered,
            expectSearchResultsEmptyMessage: navCase.expectSearchResultsEmptyMessage,
        });

        const elapsedMs = Date.now() - started;
        test.info().annotations.push({
            type: 'search_direct_nav_to_ready_ms',
            description: String(elapsedMs),
        });

        if (navCase.maxReadyMs) {
            expect(elapsedMs).toBeLessThanOrEqual(navCase.maxReadyMs);
        }
    });
}
