import { expect, test, type Page } from '@playwright/test';

const STOREFRONT =
    process.env.STOREFRONT_BASE_URL ??
    process.env.E2E_STOREFRONT_URL ??
    'https://operationvstudio.com';
const EVENT_PATH = '/pages/model-kit-competition-2026';
const RULES_PATH = '/pages/model-kit-competition-2026-rules';

const EVENT_ANCHORS = [
    'event-overview',
    'competition',
    'expo',
    'come-check-it-out',
    'be-part-of-it',
] as const;
const RULES_ANCHORS = [
    'participation-rules',
    'model-entry-rules',
    'competition-categories',
    'ootb-under-30',
    'ootb-over-30',
    'open-small-scale',
    'open-large-scale',
    'fan-favourite',
    'judging-criteria',
    'out-of-the-box-judging',
    'open-judging',
    'bonus-entry-title',
    'event-details',
] as const;

async function open(page: Page, path: string): Promise<void> {
    if (path.includes('#')) {
        await page.goto('about:blank');
    }
    const response = await page.goto(`${STOREFRONT}${path}`, {
        waitUntil: 'domcontentloaded',
    });
    expect(response?.status() ?? 0).toBeGreaterThanOrEqual(200);
    expect(response?.status() ?? 500).toBeLessThan(400);
    await page
        .addStyleTag({
            content:
                '#PBarNextFrame,#PBarNextFrameWrapper,#PreviewBarContainer{display:none!important} cart-drawer:not(.active){pointer-events:none!important}',
        })
        .catch(() => {});
    await page.waitForTimeout(500);
}

async function expectAnchorVisible(page: Page, id: string): Promise<void> {
    await expect(page).toHaveURL(new RegExp(`#${id}$`));
    await page.waitForTimeout(700);
    const state = await page.evaluate((targetId) => {
        const target = document.getElementById(targetId);
        const header = document.querySelector('sticky-header');
        const toc = document.querySelector('.ovs-content__aside');
        const targetRect = target?.getBoundingClientRect();
        const headerRect = header?.getBoundingClientRect();
        const tocRect = toc?.getBoundingClientRect();
        const mobile = matchMedia('(max-width: 749px)').matches;
        const tocIsSticky =
            mobile &&
            Boolean(
                headerRect && tocRect && tocRect.top >= 0 && tocRect.top <= headerRect.bottom + 1,
            );
        const coverBottom = Math.max(
            headerRect?.bottom ?? 0,
            tocIsSticky ? (tocRect?.bottom ?? 0) : 0,
        );

        return {
            targetTop: targetRect?.top ?? -1,
            coverBottom,
            mobile,
            overflow: document.documentElement.scrollWidth - document.documentElement.clientWidth,
        };
    }, id);

    expect(state.targetTop).toBeGreaterThanOrEqual(state.coverBottom);
    if (id !== 'event-overview') {
        expect(state.targetTop).toBeLessThanOrEqual(state.coverBottom + 64);
    }
    if (state.mobile) {
        expect(state.overflow).toBeLessThanOrEqual(0);
    }
}

async function clickTocAnchor(page: Page, id: string, mobile: boolean): Promise<void> {
    if (mobile) {
        const disclosure = page.locator('.ovs-content__toc-disclosure');
        if (!(await disclosure.getAttribute('open'))) {
            await page.locator('.ovs-content__toc-summary').click();
        }
    }
    await page.locator(`.ovs-content__toc-link[href="#${id}"]`).click();
    await expectAnchorVisible(page, id);
}

test('event pages cross-link and expose the correct breadcrumb hierarchy', async ({ page }) => {
    await page.setViewportSize({ width: 1400, height: 900 });
    await open(page, EVENT_PATH);
    await page.getByRole('link', { name: 'FULL COMPETITION RULES & JUDGING' }).click();
    await expect(page).toHaveURL(`${STOREFRONT}${RULES_PATH}`);
    await expect(page.getByRole('heading', { level: 1, name: 'Rules & Judging' })).toBeVisible();
    await page.goBack();
    await expect(page).toHaveURL(`${STOREFRONT}${EVENT_PATH}`);
    await expect(page.locator('.ovs-content__crumbs [aria-current="page"]')).toHaveText(
        'Model Competition & Expo 2026',
    );
    await expect(
        page.locator('.ovs-content__crumbs a', {
            hasText: 'Model Competition & Expo 2026',
        }),
    ).toHaveCount(0);
    await page.locator('.ovs-content__crumb-home-link').click();
    await expect(page).toHaveURL(`${STOREFRONT}/`);
    await page.goBack();
    await expect(page).toHaveURL(`${STOREFRONT}${EVENT_PATH}`);

    await open(page, RULES_PATH);
    const eventBreadcrumb = page.locator(`.ovs-content__crumbs a[href="${EVENT_PATH}"]`);
    await expect(eventBreadcrumb).toHaveText('Model Competition & Expo 2026');
    await expect(page.locator('.ovs-content__crumbs [aria-current="page"]')).toHaveText(
        'Rules & Judging',
    );
    await expect(page.locator('.ovs-content__crumbs').getByText('Events')).not.toHaveAttribute(
        'href',
    );
    await page.locator('.ovs-content__crumb-home-link').click();
    await expect(page).toHaveURL(`${STOREFRONT}/`);
    await page.goBack();
    await expect(page).toHaveURL(`${STOREFRONT}${RULES_PATH}`);

    await eventBreadcrumb.click();
    await expect(page).toHaveURL(`${STOREFRONT}${EVENT_PATH}`);
    await page.goBack();
    await expect(page).toHaveURL(`${STOREFRONT}${RULES_PATH}`);

    await page.getByRole('link', { name: 'Back to Competition & Expo' }).first().click();
    await expect(page).toHaveURL(`${STOREFRONT}${EVENT_PATH}`);
    await page.goBack();
    await expect(page).toHaveURL(`${STOREFRONT}${RULES_PATH}`);

    await page.getByRole('link', { name: '[ LEARN MORE ABOUT THE EXPO ]' }).click();
    await expectAnchorVisible(page, 'expo');
    await page.goBack();
    await expect(page).toHaveURL(`${STOREFRONT}${RULES_PATH}`);
});

for (const viewport of [
    { name: 'desktop', width: 1400, height: 900 },
    { name: 'mobile', width: 390, height: 844 },
]) {
    test(`${viewport.name} TOCs and direct fragments reach unobscured targets`, async ({
        page,
    }) => {
        await page.setViewportSize({ width: viewport.width, height: viewport.height });
        const mobile = viewport.width < 750;

        for (const path of [
            { name: 'COMPETE', id: 'competition' },
            { name: 'EXHIBIT', id: 'expo' },
            { name: 'COME CHECK IT OUT', id: 'come-check-it-out' },
        ]) {
            await open(page, EVENT_PATH);
            await page.getByRole('link', { name: path.name, exact: true }).click();
            await expectAnchorVisible(page, path.id);
            await page.goBack();
            await expect(page).toHaveURL(`${STOREFRONT}${EVENT_PATH}`);
        }

        await open(page, EVENT_PATH);
        const winnerExpoLink = page.locator('.ovs-content__callout a[href="#expo"]');
        await winnerExpoLink.scrollIntoViewIfNeeded();
        await winnerExpoLink.click();
        await expectAnchorVisible(page, 'expo');

        await open(page, EVENT_PATH);
        for (const id of EVENT_ANCHORS) {
            await clickTocAnchor(page, id, mobile);
        }

        await open(page, RULES_PATH);
        for (const id of RULES_ANCHORS) {
            await clickTocAnchor(page, id, mobile);
        }

        for (const id of ['competition', 'expo', 'come-check-it-out', 'be-part-of-it']) {
            await open(page, `${EVENT_PATH}#${id}`);
            await expectAnchorVisible(page, id);
        }
        for (const id of ['competition-categories', 'judging-criteria', 'event-details']) {
            await open(page, `${RULES_PATH}#${id}`);
            await expectAnchorVisible(page, id);
        }
    });
}

test('category and judging controls use correct dialogs and reciprocal anchors', async ({
    page,
}) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await open(page, RULES_PATH);

    for (const dialog of [
        {
            trigger: 'CATEGORY RULES',
            index: 0,
            title: 'Out-of-the-Box Under 30% Painted — Category Rules',
        },
        {
            trigger: 'CATEGORY RULES',
            index: 1,
            title: 'Out-of-the-Box Over 30% Painted — Category Rules',
        },
        {
            trigger: 'CATEGORY RULES',
            index: 2,
            title: 'Open Small Scale — Category Rules',
        },
        {
            trigger: 'CATEGORY RULES',
            index: 3,
            title: 'Open Large Scale — Category Rules',
        },
        {
            trigger: 'View detailed Out-of-the-Box judging criteria',
            index: 0,
            title: 'Out-of-the-Box Judging — Detailed Criteria',
        },
        {
            trigger: 'View detailed Open judging criteria',
            index: 0,
            title: 'Open Judging — Detailed Criteria',
        },
    ]) {
        const trigger = page.getByRole('button', { name: dialog.trigger }).nth(dialog.index);
        await page.keyboard.press('Tab');
        await trigger.focus();
        const hasVisibleFocus = await trigger.evaluate((element) => {
            const style = getComputedStyle(element);
            return (
                element.matches(':focus-visible') &&
                (style.outlineStyle !== 'none' ||
                    style.boxShadow !== 'none' ||
                    style.textDecorationLine.includes('underline'))
            );
        });
        expect(hasVisibleFocus).toBe(true);
        await page.keyboard.press('Enter');
        const modal = page.getByRole('dialog', { name: dialog.title });
        await expect(modal).toBeVisible();
        await expect(modal).toBeFocused();
        await page.keyboard.press('Escape');
        await expect(modal).toBeHidden();
        await expect(trigger).toBeFocused();
    }

    const closeTrigger = page.getByRole('button', { name: 'CATEGORY RULES' }).first();
    await closeTrigger.click();
    const closeModal = page.getByRole('dialog', {
        name: 'Out-of-the-Box Under 30% Painted — Category Rules',
    });
    await closeModal.getByRole('button', { name: 'Close' }).click();
    await expect(closeModal).toBeHidden();
    await expect(closeTrigger).toBeFocused();

    await page.getByRole('link', { name: 'JUDGING CRITERIA' }).first().click();
    await expectAnchorVisible(page, 'out-of-the-box-judging');
    await page.getByRole('link', { name: 'COMPETITION CATEGORIES' }).first().click();
    await expectAnchorVisible(page, 'competition-categories');
    await page.getByRole('link', { name: 'JUDGING CRITERIA' }).nth(2).click();
    await expectAnchorVisible(page, 'open-judging');
    await page.getByRole('link', { name: 'COMPETITION CATEGORIES' }).nth(1).click();
    await expectAnchorVisible(page, 'competition-categories');
});

test('mobile breadcrumbs remain single-line and DOM navigation targets are valid', async ({
    page,
}) => {
    for (const width of [320, 360, 390, 430]) {
        await page.setViewportSize({ width, height: 844 });
        for (const path of [EVENT_PATH, RULES_PATH]) {
            await open(page, path);
            const integrity = await page.evaluate(() => {
                const ids = [...document.querySelectorAll('[id]')].map((element) => element.id);
                const duplicateIds = ids.filter((id, index) => id && ids.indexOf(id) !== index);
                const fragmentLinks = [
                    ...document.querySelectorAll<HTMLAnchorElement>('a[href^="#"]'),
                ];
                const missingFragments = fragmentLinks
                    .map((link) => link.hash.slice(1))
                    .filter(
                        (id) =>
                            id &&
                            document.querySelectorAll(`#${CSS.escape(decodeURIComponent(id))}`)
                                .length !== 1,
                    );
                const breadcrumb = document.querySelector('.ovs-content__crumbs');
                const breadcrumbStyle = breadcrumb && getComputedStyle(breadcrumb);
                const initialX = window.scrollX;
                const initialY = window.scrollY;
                window.scrollTo(50, initialY);
                const horizontalScroll = window.scrollX;
                window.scrollTo(initialX, initialY);

                return {
                    duplicateIds,
                    missingFragments,
                    emptyHrefs: document.querySelectorAll(
                        '.ovs-content a:not([href]), .ovs-content a[href=""], .ovs-content a[href="#"], .ovs-content a[href^="javascript:"]',
                    ).length,
                    breadcrumbOverflow:
                        (breadcrumb?.scrollWidth ?? 0) - (breadcrumb?.clientWidth ?? 0),
                    breadcrumbLines:
                        breadcrumb && breadcrumbStyle
                            ? Math.round(
                                  breadcrumb.getBoundingClientRect().height /
                                      Number.parseFloat(breadcrumbStyle.lineHeight),
                              )
                            : 0,
                    documentOverflow:
                        document.documentElement.scrollWidth - document.documentElement.clientWidth,
                    horizontalScroll,
                };
            });

            expect(integrity.duplicateIds).toEqual([]);
            expect(integrity.missingFragments).toEqual([]);
            expect(integrity.emptyHrefs).toBe(0);
            expect(integrity.breadcrumbOverflow).toBeLessThanOrEqual(1);
            expect(integrity.breadcrumbLines).toBe(1);
            expect(integrity.horizontalScroll).toBe(0);
            expect(integrity.documentOverflow).toBeLessThanOrEqual(2);
        }
    }
});

test('renamed event identity and responsive headings are consistent', async ({ page }) => {
    for (const width of [320, 360, 390, 430]) {
        await page.setViewportSize({ width, height: 844 });

        for (const identity of [
            {
                path: EVENT_PATH,
                heading: 'MODEL COMPETITION & EXPO 2026',
                title: 'Model Competition & Expo 2026',
                breadcrumb: 'Model Competition & Expo 2026',
            },
            {
                path: RULES_PATH,
                heading: 'Rules & Judging',
                title: 'Model Competition & Expo 2026 — Rules & Judging',
                breadcrumb: 'Rules & Judging',
            },
        ]) {
            await open(page, identity.path);
            await expect(page).toHaveTitle(new RegExp(`^${identity.title}`));
            await expect(page.locator('meta[property="og:title"]')).toHaveAttribute(
                'content',
                identity.title,
            );
            await expect(page.locator('meta[name="description"]')).toHaveAttribute(
                'content',
                /Model Competition & Expo/,
            );
            await expect(page.locator('meta[property="og:description"]')).toHaveAttribute(
                'content',
                /Model Competition & Expo/,
            );
            await expect(page.locator('.ovs-content__crumbs [aria-current="page"]')).toHaveText(
                identity.breadcrumb,
            );

            const heading = page.getByRole('heading', { level: 1, name: identity.heading });
            await expect(heading).toBeVisible();
            const layout = await heading.evaluate((element) => {
                const rect = element.getBoundingClientRect();
                const range = document.createRange();
                range.selectNodeContents(element);

                return {
                    hasHardBreak: element.querySelector('br') !== null,
                    lineCount: new Set(
                        [...range.getClientRects()].map((line) => Math.round(line.top)),
                    ).size,
                    left: rect.left,
                    right: rect.right,
                    viewportWidth: window.innerWidth,
                    scrollWidth: element.scrollWidth,
                    clientWidth: element.clientWidth,
                };
            });

            expect(layout.hasHardBreak).toBe(false);
            expect(layout.lineCount).toBeGreaterThanOrEqual(1);
            expect(layout.left).toBeGreaterThanOrEqual(0);
            expect(layout.right).toBeLessThanOrEqual(layout.viewportWidth);
            expect(layout.scrollWidth).toBeLessThanOrEqual(layout.clientWidth + 1);
            await expect(page.locator('body')).not.toContainText(
                'Model Kit Competition & Expo 2026',
            );
            await expect(page.locator('body')).not.toContainText('Model Kit Competition');
        }
    }

    await open(page, EVENT_PATH);
    await expect(page.getByRole('heading', { level: 1 })).toHaveText(
        'MODEL COMPETITION & EXPO 2026',
    );
    await expect(page.locator('.ovs-content__lead')).toContainText(
        "Be part of Operation V Studio's first Model Competition & Expo this December!",
    );
    await expect(page.locator('.ovs-content-hero img').first()).toHaveAttribute(
        'alt',
        'Model Competition & Expo 2026 — Compete, Showcase, Celebrate.',
    );
});

test('event heroes and homepage slide two use the competition banners', async ({ page }) => {
    for (const viewport of [
        {
            width: 1400,
            height: 900,
            eventSelector: '.ovs-content-hero__media--desktop img',
            homepageAsset: 'ovs-competition-2026-banner-desktop.jpg',
            eventAsset: 'ovs-competition-2026-banner-desktop.jpg',
            minimumEventNaturalHeight: 300,
            maximumEventNaturalHeight: 400,
        },
        {
            width: 390,
            height: 844,
            eventSelector: '.ovs-content-hero__media--mobile img',
            homepageAsset: 'ovs-competition-2026-banner-mobile.jpg',
            eventAsset: 'ovs-competition-2026-banner-mobile.jpg',
            minimumEventNaturalHeight: 700,
            maximumEventNaturalHeight: 735,
        },
    ]) {
        await page.setViewportSize({ width: viewport.width, height: viewport.height });
        await open(page, '/');
        const homepageSlides = page
            .locator('#MainContent slideshow-component')
            .first()
            .locator('.slideshow__slide img');
        await expect(homepageSlides).toHaveCount(2);
        await expect(homepageSlides.nth(0)).not.toHaveAttribute(
            'src',
            new RegExp(viewport.homepageAsset),
        );
        await expect(homepageSlides.nth(1)).toHaveAttribute(
            'src',
            new RegExp(viewport.homepageAsset),
        );
        await expect(homepageSlides.nth(1)).toHaveAttribute(
            'alt',
            'Model Competition & Expo 2026 — Compete, Showcase, Celebrate.',
        );

        for (const path of [EVENT_PATH, RULES_PATH]) {
            await open(page, path);
            const hero = page.locator(viewport.eventSelector);
            await expect(hero).toBeVisible();
            await expect(hero).toHaveAttribute(
                'alt',
                'Model Competition & Expo 2026 — Compete, Showcase, Celebrate.',
            );
            await expect(hero).toHaveAttribute('src', new RegExp(viewport.eventAsset));
            await expect
                .poll(() => hero.evaluate((image: HTMLImageElement) => image.naturalHeight))
                .toBeGreaterThanOrEqual(viewport.minimumEventNaturalHeight);
            await expect
                .poll(() => hero.evaluate((image: HTMLImageElement) => image.naturalHeight))
                .toBeLessThanOrEqual(viewport.maximumEventNaturalHeight);
            await expect(page.locator('.ovs-content-hero__wip')).toHaveCount(0);
        }
    }
});

test('event social and GBWC links open their configured external destinations', async ({
    page,
}) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await open(page, EVENT_PATH);

    for (const link of [
        {
            name: /Instagram Opens in a new window/,
            destination: 'https://www.instagram.com/operation_v_studio/',
        },
        {
            name: /Facebook Opens in a new window/,
            destination: 'https://www.facebook.com/operation.v.studio',
        },
        {
            name: /GUNPLA BUILDERS WORLD CUP Opens in a new window/,
            destination: 'https://gbwc.bandai-hobby.net/en/',
        },
    ]) {
        const anchor = page.getByRole('link', { name: link.name });
        await expect(anchor).toHaveAttribute('target', '_blank');
        await expect(anchor).toHaveAttribute('rel', 'noopener noreferrer');
        const popupPromise = page.waitForEvent('popup');
        await anchor.click();
        const popup = await popupPromise;
        await popup.waitForLoadState('domcontentloaded').catch(() => {});
        expect(popup.url()).toContain(new URL(link.destination).hostname);
        await popup.close();
    }
});

test('complete event journeys A through E', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });

    await open(page, EVENT_PATH);
    await page.getByRole('link', { name: 'COMPETE', exact: true }).click();
    await expectAnchorVisible(page, 'competition');
    await page.getByRole('link', { name: 'FULL COMPETITION RULES & JUDGING' }).click();
    await expect(page).toHaveURL(`${STOREFRONT}${RULES_PATH}`);
    await clickTocAnchor(page, 'competition-categories', true);
    await page.getByRole('link', { name: 'JUDGING CRITERIA' }).first().click();
    await expectAnchorVisible(page, 'out-of-the-box-judging');
    await page.getByRole('link', { name: 'COMPETITION CATEGORIES' }).first().click();
    await expectAnchorVisible(page, 'competition-categories');
    await page.getByRole('link', { name: 'Back to Competition & Expo' }).last().click();
    await expect(page).toHaveURL(`${STOREFRONT}${EVENT_PATH}`);

    await page.getByRole('link', { name: 'EXHIBIT', exact: true }).click();
    await expectAnchorVisible(page, 'expo');
    await open(page, RULES_PATH);
    await page.getByRole('link', { name: '[ LEARN MORE ABOUT THE EXPO ]' }).click();
    await expectAnchorVisible(page, 'expo');

    await open(page, EVENT_PATH);
    await page.getByRole('link', { name: 'COME CHECK IT OUT', exact: true }).click();
    await expectAnchorVisible(page, 'come-check-it-out');

    await open(page, RULES_PATH);
    await page.locator(`.ovs-content__crumbs a[href="${EVENT_PATH}"]`).click();
    await expect(page).toHaveURL(`${STOREFRONT}${EVENT_PATH}`);

    for (const viewport of [
        { width: 390, height: 844 },
        { width: 1400, height: 900 },
    ]) {
        await page.setViewportSize(viewport);
        await open(page, `${EVENT_PATH}#expo`);
        await expectAnchorVisible(page, 'expo');
        await open(page, `${RULES_PATH}#judging-criteria`);
        await expectAnchorVisible(page, 'judging-criteria');
    }
});
