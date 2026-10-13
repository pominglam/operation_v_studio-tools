import { expect, test } from './fixtures';

test('products table header stays below the app nav while rows scroll', async ({ page }) => {
    await page.goto('/products');

    const table = page.getByTestId('products-table');
    const header = page.getByTestId('products-table-header');
    const rows = table.locator('tbody tr');
    await expect.poll(() => rows.count()).toBeGreaterThan(5);
    await expect(rows.first()).toBeVisible();

    await rows.nth(5).scrollIntoViewIfNeeded();

    await expect(rows.first()).not.toBeInViewport();
    await expect(header).toBeInViewport();
    await expect(header).toHaveCSS('position', 'sticky');

    const navBottom = await page
        .locator('header.sticky')
        .first()
        .evaluate((element) => element.getBoundingClientRect().bottom);
    const headerTop = await header.evaluate((element) => element.getBoundingClientRect().top);
    expect(headerTop).toBeGreaterThanOrEqual(navBottom - 1);
});

test('taxonomy review header stays visible while its rows scroll', async ({ page }) => {
    await page.goto('/products/taxonomy');

    const table = page.getByTestId('taxonomy-review-table');
    const scroller = page.getByTestId('taxonomy-review-table-scroll');
    const header = page.getByTestId('taxonomy-review-table-header');
    const rows = table.locator('tbody tr');
    await expect.poll(() => rows.count()).toBeGreaterThan(5);

    await scroller.scrollIntoViewIfNeeded();
    await scroller.evaluate((element) => {
        element.scrollTop = element.scrollHeight;
    });

    await expect(rows.first()).not.toBeInViewport();
    await expect(header).toBeInViewport();
    await expect(header).toHaveCSS('position', 'sticky');
});

test('purchase orders header stays visible while history rows scroll', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 420 });
    await page.goto('/purchase-orders');

    const table = page.getByTestId('purchase-orders-table');
    const scroller = page.getByTestId('purchase-orders-table-scroll');
    const header = page.getByTestId('purchase-orders-table-header');
    const rows = table.locator('tbody tr');
    await expect.poll(() => rows.count()).toBeGreaterThan(2);

    await scroller.scrollIntoViewIfNeeded();
    await scroller.evaluate((element) => {
        element.scrollTop = element.scrollHeight;
    });

    await expect(rows.first()).not.toBeInViewport();
    await expect(header).toBeInViewport();
    await expect(header).toHaveCSS('position', 'sticky');
});

test('Shopify orders header stays visible while order rows scroll', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 500 });
    await page.goto('/orders');

    const table = page.getByTestId('shopify-orders-table');
    const scroller = page.getByTestId('shopify-orders-table-scroll');
    const header = page.getByTestId('shopify-orders-table-header');
    const rows = table.locator('tbody > tr').filter({ hasNotText: 'Loading lines' });
    await expect.poll(() => rows.count()).toBeGreaterThan(5);

    await scroller.scrollIntoViewIfNeeded();
    await scroller.evaluate((element) => {
        element.scrollTop = element.scrollHeight;
    });

    await expect(rows.first()).not.toBeInViewport();
    await expect(header).toBeInViewport();
    await expect(header).toHaveCSS('position', 'sticky');
});

test('special orders header stays visible while order rows scroll', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 500 });
    await page.goto('/special-orders');

    const table = page.getByTestId('special-orders-table');
    const scroller = page.getByTestId('special-orders-table-scroll');
    const header = page.getByTestId('special-orders-table-header');
    const rows = table.locator('tbody > tr');
    await expect.poll(() => rows.count()).toBeGreaterThan(5);

    await scroller.scrollIntoViewIfNeeded();
    await scroller.evaluate((element) => {
        element.scrollTop = element.scrollHeight;
    });

    await expect(rows.first()).not.toBeInViewport();
    await expect(header).toBeInViewport();
    await expect(header).toHaveCSS('position', 'sticky');
});

test('special-order competitor prices header stays visible while retailer rows scroll', async ({
    page,
}) => {
    await page.goto('/special-orders');
    const detailPath = await page
        .getByRole('link', { name: 'Shooting Star Dragon', exact: true })
        .getAttribute('href');
    expect(detailPath).toBeTruthy();
    await page.goto(detailPath!);

    const table = page.getByTestId('special-order-competitor-prices-table');
    const scroller = page.getByTestId('special-order-competitor-prices-scroll');
    const header = page.getByTestId('special-order-competitor-prices-header');
    const rows = table.locator('tbody > tr');
    await expect.poll(() => rows.count()).toBeGreaterThan(5);

    await scroller.scrollIntoViewIfNeeded();
    await scroller.evaluate((element) => {
        element.scrollTop = element.scrollHeight;
    });

    await expect(rows.first()).not.toBeInViewport();
    await expect(header).toBeInViewport();
    await expect(header).toHaveCSS('position', 'sticky');
});

test('inventory check summary tables keep their headers visible while rows scroll', async ({
    page,
}) => {
    const summaryRows = Array.from({ length: 14 }, (_, index) => ({
        handle: `e2e-handle-${index + 1}`,
        vendor: 'E2E vendor',
        sku: `E2E-INVENTORY-${index + 1}`,
        reason: `E2E reason ${index + 1}`,
    }));
    const historyRows = Array.from({ length: 14 }, (_, index) => ({
        id: `e2e-inventory-session-${String(index + 1).padStart(2, '0')}`,
        name: null,
        notes: null,
        source: 'csv',
        workflow_state: 'draft',
        created_by_role: 'admin',
        applied_at: null,
        created_at: '2026-09-30T12:00:00-04:00',
        updated_at: '2026-09-30T12:00:00-04:00',
        counts: { items: 1, matched: 0, unmatched: 1, ambiguous: 0, applied: 0 },
    }));

    await page.route('**/api/v1/inventory-check?**', async (route) => {
        await route.fulfill({
            json: {
                data: historyRows,
                meta: { current_page: 1, last_page: 1, per_page: 50, total: 14 },
            },
        });
    });
    await page.route('**/api/v1/products/import-inventory-check', async (route) => {
        await route.fulfill({
            json: {
                inventory_check: { id: 1, uuid: 'e2e-inventory-import' },
                uploaded_file_path: 'e2e.csv',
                rows_parsed: 42,
                matched: 14,
                applied: 0,
                not_applied: 14,
                unmatched: 14,
                ambiguous: 14,
                not_applied_rows: summaryRows,
                unmatched_rows: summaryRows,
                ambiguous_rows: summaryRows,
            },
        });
    });

    await page.goto('/inventory-check');

    const assertStickyTable = async (prefix: string): Promise<void> => {
        const table = page.getByTestId(`${prefix}-table`);
        const scroller = page.getByTestId(`${prefix}-scroll`);
        const header = page.getByTestId(`${prefix}-header`);
        const rows = table.locator('tbody > tr');
        await expect.poll(() => rows.count()).toBeGreaterThan(5);
        await scroller.scrollIntoViewIfNeeded();
        await scroller.evaluate((element) => {
            element.scrollTop = element.scrollHeight;
        });
        await expect(rows.first()).not.toBeInViewport();
        await expect(header).toBeInViewport();
        await expect(header).toHaveCSS('position', 'sticky');
    };

    await assertStickyTable('inventory-check-history');

    await page.locator('input[type="file"]').setInputFiles({
        name: 'e2e-inventory-check.csv',
        mimeType: 'text/csv',
        buffer: Buffer.from('Handle,Vendor,SKU,Quantity\\ne2e,E2E,E2E-INVENTORY,1\\n'),
    });
    await page.getByRole('button', { name: 'Import CSV' }).click();

    await assertStickyTable('inventory-check-not-applied');
    await assertStickyTable('inventory-check-unmatched');
    await assertStickyTable('inventory-check-ambiguous');
});

test('inventory check detail header stays visible while item rows scroll', async ({ page }) => {
    await page.goto('/inventory-check');
    const detailPath = await page
        .getByTestId('inventory-check-history-table')
        .locator('tbody > tr')
        .filter({ hasText: 'inventory_export_barcode' })
        .first()
        .locator('a')
        .getAttribute('href');
    expect(detailPath).toBeTruthy();
    await page.goto(detailPath!);

    const table = page.getByTestId('inventory-check-detail-table');
    const scroller = page.getByTestId('inventory-check-detail-table-scroll');
    const header = page.getByTestId('inventory-check-detail-table-header');
    const rows = table.locator('tbody > tr');
    await expect.poll(() => rows.count()).toBeGreaterThan(5);

    await scroller.scrollIntoViewIfNeeded();
    await scroller.evaluate((element) => {
        element.scrollTop = element.scrollHeight;
    });

    await expect(rows.first()).not.toBeInViewport();
    await expect(header).toBeInViewport();
    await expect(header).toHaveCSS('position', 'sticky');
});

test('price research header stays visible while product rows scroll', async ({ page }) => {
    await page.goto('/price-research');

    const table = page.getByTestId('price-research-table');
    const scroller = page.getByTestId('price-research-table-scroll');
    const header = page.getByTestId('price-research-table-header');
    const rows = table.locator('tbody > tr');
    await expect.poll(() => rows.count()).toBeGreaterThan(5);

    await scroller.scrollIntoViewIfNeeded();
    await scroller.evaluate((element) => {
        element.scrollTop = element.scrollHeight;
    });

    await expect(rows.first()).not.toBeInViewport();
    await expect(header).toBeInViewport();
    await expect(header).toHaveCSS('position', 'sticky');
});

test('price research reports header stays visible while report rows scroll', async ({ page }) => {
    const reports = Array.from({ length: 14 }, (_, index) => ({
        id: index + 1,
        created_at: '2026-09-30T12:00:00-04:00',
        handled_at: null,
        run_id: null,
        product_id: `e2e-product-${index + 1}`,
        sku: `E2E-REPORT-${index + 1}`,
        description: `E2E reported quote ${index + 1}`,
        site_key: 'e2e-site',
        site_name: 'E2E retailer',
        status: 'found',
        availability: 'in_stock',
        currency: 'CAD',
        price: '19.99',
        original_price: null,
        product_url: 'https://example.com/product',
        error_message: null,
        fetched_at: '2026-09-30T12:00:00-04:00',
        note: `E2E note ${index + 1}`,
    }));
    await page.route('**/api/v1/price-research/reports?**', async (route) => {
        await route.fulfill({
            json: {
                data: reports,
                meta: { current_page: 1, last_page: 1, per_page: 50, total: reports.length },
            },
        });
    });
    await page.goto('/price-research/reports');

    const table = page.getByTestId('price-research-reports-table');
    const scroller = page.getByTestId('price-research-reports-table-scroll');
    const header = page.getByTestId('price-research-reports-table-header');
    const rows = table.locator('tbody > tr');
    await expect.poll(() => rows.count()).toBeGreaterThan(5);

    await scroller.scrollIntoViewIfNeeded();
    await scroller.evaluate((element) => {
        element.scrollTop = element.scrollHeight;
    });

    await expect(rows.first()).not.toBeInViewport();
    await expect(header).toBeInViewport();
    await expect(header).toHaveCSS('position', 'sticky');
});

test('price research logs header stays visible while crawl rows scroll', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 420 });
    await page.goto('/price-research');
    const logsPath = await page.getByRole('link', { name: 'View logs' }).getAttribute('href');
    expect(logsPath).toBeTruthy();
    await page.goto(logsPath!);

    const table = page.getByTestId('price-research-logs-table');
    const scroller = page.getByTestId('price-research-logs-table-scroll');
    const header = page.getByTestId('price-research-logs-table-header');
    const rows = table.locator('tbody > tr');
    await expect.poll(() => rows.count()).toBeGreaterThan(5);

    await scroller.scrollIntoViewIfNeeded();
    await scroller.evaluate((element) => {
        element.scrollTop = element.scrollHeight;
    });

    await expect(rows.first()).not.toBeInViewport();
    await expect(header).toBeInViewport();
    await expect(header).toHaveCSS('position', 'sticky');
});

test('staff orders header stays visible while daily rows scroll', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 500 });
    await page.goto('/reports/staff-orders');

    const table = page.getByTestId('staff-orders-table');
    const scroller = page.getByTestId('staff-orders-table-scroll');
    const header = page.getByTestId('staff-orders-table-header');
    const rows = table.locator('tbody > tr');
    await expect.poll(() => rows.count()).toBeGreaterThan(5);

    await scroller.scrollIntoViewIfNeeded();
    await scroller.evaluate((element) => {
        element.scrollTop = element.scrollHeight;
    });

    await expect(rows.first()).not.toBeInViewport();
    await expect(header).toBeInViewport();
    await expect(header).toHaveCSS('position', 'sticky');
});

test('inventory by type header stays visible while category rows scroll', async ({ page }) => {
    await page.goto('/reports/inventory-by-main-type');

    const table = page.getByTestId('inventory-by-type-table');
    const scroller = page.getByTestId('inventory-by-type-table-scroll');
    const header = page.getByTestId('inventory-by-type-table-header-anchor');
    const rows = table.locator('tbody > tr');
    await expect.poll(() => rows.count()).toBeGreaterThan(5);

    await scroller.scrollIntoViewIfNeeded();
    await scroller.evaluate((element) => {
        element.scrollTop = element.scrollHeight;
    });

    await expect(rows.first()).not.toBeInViewport();
    await expect(header).toBeInViewport();
    await expect(header).toHaveCSS('position', 'sticky');
});

test('customer retention table headers stay visible while rows scroll', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 420 });
    await page.goto('/reports/customer-retention');

    const assertStickyTable = async (prefix: string): Promise<void> => {
        const table = page.getByTestId(`${prefix}-table`);
        const scroller = page.getByTestId(`${prefix}-table-scroll`);
        const header = page.getByTestId(`${prefix}-table-header`);
        const rows = table.locator('tbody > tr');
        await expect.poll(() => rows.count()).toBeGreaterThan(5);
        await scroller.scrollIntoViewIfNeeded();
        await scroller.evaluate((element) => {
            element.scrollTop = element.scrollHeight;
        });
        await expect(rows.first()).not.toBeInViewport();
        await expect(header).toBeInViewport();
        await expect(header).toHaveCSS('position', 'sticky');
    };

    await assertStickyTable('customer-retention-people');
    await page.getByRole('tab', { name: 'Month by month' }).click();
    await assertStickyTable('customer-retention-monthly');
});

test('preorders header stays visible while offer rows scroll', async ({ page }) => {
    await page.goto('/preorders');

    const table = page.getByTestId('preorders-table');
    const scroller = page.getByTestId('preorders-table-scroll');
    const header = page.getByTestId('preorders-table-header');
    const rows = table.locator('tbody > tr');
    await expect.poll(() => rows.count()).toBeGreaterThan(5);

    await scroller.scrollIntoViewIfNeeded();
    await scroller.evaluate((element) => {
        element.scrollTop = element.scrollHeight;
    });

    await expect(rows.first()).not.toBeInViewport();
    await expect(header).toBeInViewport();
    await expect(header).toHaveCSS('position', 'sticky');
});

test('store preorders header stays visible while offer rows scroll', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 500 });
    await page.goto('/store-preorders');

    const table = page.getByTestId('store-preorders-table');
    const scroller = page.getByTestId('store-preorders-table-scroll');
    const header = page.getByTestId('store-preorders-table-header');
    const rows = table.locator('tbody > tr');
    await expect.poll(() => rows.count()).toBeGreaterThan(5);

    await scroller.scrollIntoViewIfNeeded();
    await scroller.evaluate((element) => {
        element.scrollTop = element.scrollHeight;
    });

    await expect(rows.first()).not.toBeInViewport();
    await expect(header).toBeInViewport();
    await expect(header).toHaveCSS('position', 'sticky');
});

test('Plamod restock headers stay visible while product rows scroll', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 500 });
    await page.goto('/restocking/plamod');

    const assertStickyTable = async (prefix: string): Promise<void> => {
        const table = page.getByTestId(`${prefix}-table`);
        const scroller = page.getByTestId(`${prefix}-table-scroll`);
        const header = page.getByTestId(`${prefix}-table-header`);
        const rows = table.locator('tbody > tr');
        await expect.poll(() => rows.count()).toBeGreaterThan(5);
        await scroller.scrollIntoViewIfNeeded();
        await scroller.evaluate((element) => {
            element.scrollTop = element.scrollHeight;
        });
        const headerCell = header.locator('th').first();
        await expect(rows.first()).not.toBeInViewport();
        await expect(headerCell).toBeInViewport();
        await expect(headerCell).toHaveCSS('position', 'sticky');
    };

    await assertStickyTable('restock-existing');
    await page.getByTestId('restock-tab-new').click();
    await assertStickyTable('restock-new');
});

test('store events header stays visible while event rows scroll', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 420 });
    await page.goto('/store-events');

    const table = page.getByTestId('store-events-table');
    const scroller = page.getByTestId('store-events-table-scroll');
    const header = page.getByTestId('store-events-table-header');
    const rows = table.locator('tbody > tr');
    await expect.poll(() => rows.count()).toBeGreaterThan(2);

    await scroller.scrollIntoViewIfNeeded();
    await scroller.evaluate((element) => {
        element.scrollTop = element.scrollHeight;
    });

    const headerCell = header.locator('th').first();
    await expect(rows.first()).not.toBeInViewport();
    await expect(headerCell).toBeInViewport();
    await expect(headerCell).toHaveCSS('position', 'sticky');
});

test('Shopify webhook log header stays visible while log rows scroll', async ({ page }) => {
    const logs = Array.from({ length: 14 }, (_, index) => ({
        id: index + 1,
        shop_domain: 'operation-v.myshopify.com',
        topic: 'orders/create',
        shopify_webhook_id: `wh-${index + 1}`,
        request_id: `req-${index + 1}`,
        verification_ok: true,
        processing_status: 'processed',
        verification_error: null,
        processing_error: null,
        created_at: '2026-10-01T12:00:00Z',
    }));
    await page.route('**/api/v1/shopify/webhook-logs?**', async (route) => {
        await route.fulfill({
            json: {
                data: logs,
                meta: { current_page: 1, last_page: 1, per_page: 50, total: logs.length },
            },
        });
    });
    await page.setViewportSize({ width: 1280, height: 420 });
    await page.goto('/shopify/webhooks');

    const table = page.getByTestId('shopify-webhooks-table');
    const scroller = page.getByTestId('shopify-webhooks-table-scroll');
    const header = page.getByTestId('shopify-webhooks-table-header');
    const rows = table.locator('tbody > tr');
    await expect.poll(() => rows.count()).toBeGreaterThan(5);

    await scroller.scrollIntoViewIfNeeded();
    await scroller.evaluate((element) => {
        element.scrollTop = element.scrollHeight;
    });

    const headerCell = header.locator('th').first();
    await expect(rows.first()).not.toBeInViewport();
    await expect(headerCell).toBeInViewport();
    await expect(header).toHaveCSS('position', 'sticky');
});
