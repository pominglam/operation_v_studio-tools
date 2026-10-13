import { expect, test } from './fixtures';

test('employee inventory count page scans and edits quantities', async ({
    page,
    request,
    trackE2EProductId,
}) => {
    const uniq = `${Date.now()}-${Math.random().toString(16).slice(2)}`;
    const sku = `E2E-EMP-COUNT-${uniq}`;
    const barcode = `98765${Date.now()}`.slice(0, 13);

    const create = await request.post('/api/v1/products', {
        data: {
            sku,
            barcode,
            description: `Employee count ${uniq}`,
            vendor: 'Plamod',
            available: 2,
        },
    });
    const createBody = await create.text();
    expect(create.ok(), `Create failed: HTTP ${create.status()} body=${createBody}`).toBeTruthy();
    const id = (((JSON.parse(createBody) as any) ?? null)?.data?.id as string | undefined) ?? '';
    trackE2EProductId(id);

    await page.goto('/employee/inventory-count');
    await expect(page.getByTestId('employee-scan-input')).toBeVisible();
    const sessionId = await page.evaluate(() =>
        window.localStorage.getItem('employee_inventory_count_session_id'),
    );
    expect(sessionId).toBeTruthy();

    await page.getByTestId('employee-scan-input').fill(barcode);
    await page.getByTestId('employee-scan-submit').click();

    await expect(page.locator('tr', { hasText: sku }).first()).toBeVisible();

    const line = page.locator('tr', { hasText: sku }).first();
    await expect(line).toBeVisible();
    await expect(line.locator('input[type="number"]')).toHaveValue('1');

    await line.getByRole('button', { name: '+' }).click();
    await expect(line.locator('input[type="number"]')).toHaveValue('2');

    await line.locator('input[type="number"]').fill('7');
    await line.locator('input[type="number"]').dispatchEvent('change');
    await expect(line.locator('input[type="number"]')).toHaveValue('7');

    await line.getByRole('button', { name: 'Remove' }).click();
    await expect(page.locator('tr', { hasText: sku })).toHaveCount(0);

    const cleanup = await request.delete(`/api/v1/inventory-check/${sessionId}`);
    expect(cleanup.ok(), 'Employee count session cleanup failed').toBeTruthy();
});

test('employee inventory count table header stays visible while rows scroll', async ({
    page,
    request,
    trackE2EProductId,
}) => {
    const uniq = `${Date.now()}-${Math.random().toString(16).slice(2)}`;
    const products: Array<{ barcode: string }> = [];
    for (const index of Array.from({ length: 16 }, (_, value) => value)) {
        const sku = `E2E-EMP-STICKY-${index}-${uniq}`;
        const barcode = `86${Date.now()}${String(index).padStart(2, '0')}`.slice(-13);
        const response = await request.post('/api/v1/products', {
            data: {
                sku,
                barcode,
                description: `Employee sticky row ${index} ${uniq}`,
                vendor: 'Plamod',
                available: index,
            },
        });
        const body = await response.json();
        expect(response.ok(), `Create row ${index} failed`).toBeTruthy();
        trackE2EProductId(String(body.data.id));
        products.push({ barcode });
    }

    await page.goto('/employee/inventory-count');
    await expect(page.getByTestId('employee-scan-input')).toBeVisible();
    const sessionId = await page.evaluate(() =>
        window.localStorage.getItem('employee_inventory_count_session_id'),
    );
    expect(sessionId).toBeTruthy();

    for (const product of products) {
        const response = await request.post(
            `/api/v1/inventory-check/employee/sessions/${sessionId}/scan`,
            { data: { barcode: product.barcode } },
        );
        expect(response.ok(), `Scan ${product.barcode} failed`).toBeTruthy();
    }

    await page.reload();
    const table = page.getByTestId('employee-inventory-count-table');
    const scroller = page.getByTestId('employee-inventory-count-table-scroll');
    const header = page.getByTestId('employee-inventory-count-table-header');
    const rows = table.locator('tbody tr');
    await expect(rows).toHaveCount(16);
    await scroller.evaluate((element) => {
        element.scrollTop = element.scrollHeight;
    });

    await expect(rows.first()).not.toBeInViewport();
    await expect(header).toBeInViewport();
    await expect(header).toHaveCSS('position', 'sticky');

    const cleanup = await request.delete(`/api/v1/inventory-check/${sessionId}`);
    expect(cleanup.ok(), 'Employee sticky session cleanup failed').toBeTruthy();
});
