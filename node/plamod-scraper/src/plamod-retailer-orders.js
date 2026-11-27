/* eslint-disable no-console */
const fs = require('fs');
const path = require('path');
const { chromium } = require('playwright');
const { ensureLoggedInQuick } = require('./plamod');

function storageRoot() {
  return String(process.env.PLAMOD_STORAGE_ROOT || path.resolve(__dirname, '..', '..', 'storage', 'app', 'private'));
}

function parseOrderDetailsCsv(csvText) {
  const sub = csvText.match(/^Subtotal,([\d.]+)/m);
  const qty = csvText.match(/^Total Qty Ordered,(\d+)/m);
  const shipping = csvText.match(/^Shipping Cost,([\d.]+)/m);
  const status = csvText.match(/^Order Status,(.+)$/m);
  const date = csvText.match(/^Order Date,"([^"]+)"/m);
  const lineRows = csvText.split('\n').filter((l) => /^\d+,\d{7}/.test(l.trim())).length;

  let orderedDate = null;
  if (date && date[1]) {
    const m = date[1].match(/([A-Za-z]+)\s+(\d{1,2}),\s+(\d{4})/);
    if (m) {
      const ts = Date.parse(`${m[1]} ${m[2]}, ${m[3]}`);
      if (!Number.isNaN(ts)) {
        orderedDate = new Date(ts).toISOString().slice(0, 10);
      }
    }
  }

  return {
    subtotal: sub ? sub[1] : null,
    qty_ordered: qty ? Number(qty[1]) : null,
    shipping_cost: shipping ? shipping[1] : null,
    order_status: status ? status[1].trim() : null,
    ordered_date: orderedDate,
    line_rows: lineRows,
  };
}

async function listOrderIdsOnTab(page, baseUrl, status) {
  await page.goto(`${baseUrl}/retailer/orders?status=${status}`, { waitUntil: 'networkidle', timeout: 90_000 });
  await page.waitForTimeout(2000);
  return page.evaluate(() => {
    const body = document.body.innerText || '';
    const rows = [];
    const re = /#(\d{8,})\s+([A-Za-z]{3}\s+\d{1,2},\s+\d{4})/g;
    let m;
    while ((m = re.exec(body)) !== null) {
      rows.push({ id: m[1], ordered: m[2] });
    }
    const uniq = new Map();
    for (const r of rows) uniq.set(r.id, r);
    return [...uniq.values()];
  });
}

async function exportOrderCsv(page, baseUrl, orderId) {
  await page.goto(`${baseUrl}/retailer/orders/${orderId}`, { waitUntil: 'domcontentloaded', timeout: 45_000 });
  await page.waitForTimeout(1500);
  const body = await page.evaluate(() => document.body?.innerText ?? '');
  if (/order not found/i.test(body)) {
    return { order_id: orderId, state: 'not_found' };
  }

  const destPath = path.join(storageRoot(), 'plamod', 'order_exports', `plamod-order-${orderId}.csv`);
  fs.mkdirSync(path.dirname(destPath), { recursive: true });

  let download;
  try {
    [download] = await Promise.all([
      page.waitForEvent('download', { timeout: 25_000 }),
      page.getByRole('button', { name: /csv|download/i }).first().click(),
    ]);
  } catch {
    return { order_id: orderId, state: 'csv_timeout' };
  }

  await download.saveAs(destPath);
  const csvText = fs.readFileSync(destPath, 'utf8');
  const summary = parseOrderDetailsCsv(csvText);

  return {
    order_id: orderId,
    state: 'ok',
    csv_storage_path: path.posix.join('plamod', 'order_exports', `plamod-order-${orderId}.csv`),
    ...summary,
  };
}

/**
 * @param {{ probe_order_ids?: string[], save_csv?: boolean }} opts
 */
async function reconcileRetailerPurchaseOrders(opts = {}) {
  const started = Date.now();
  const probeIds = (opts.probe_order_ids || []).map(String);
  const baseUrl = String(process.env.PLAMOD_BASE_URL || 'https://plamod.com').replace(/\/+$/, '');

  const browser = await chromium.launch({ headless: true });
  const context = await browser.newContext({
    acceptDownloads: true,
    viewport: { width: 1400, height: 900 },
    locale: 'en-CA',
    timezoneId: 'America/Toronto',
  });
  const page = await context.newPage();

  try {
    await ensureLoggedInQuick(page, baseUrl, context);

    const inProgress = await listOrderIdsOnTab(page, baseUrl, 'in_progress');
    const completed = await listOrderIdsOnTab(page, baseUrl, 'completed');

    const idSet = new Set(probeIds);
    for (const row of inProgress) idSet.add(row.id);
    for (const row of completed) idSet.add(row.id);

    const orders = {};
    for (const orderId of [...idSet].sort()) {
      orders[orderId] = await exportOrderCsv(page, baseUrl, orderId);
    }

    return {
      ok: true,
      duration_ms: Date.now() - started,
      in_progress: inProgress,
      completed,
      orders,
    };
  } catch (e) {
    return {
      ok: false,
      error_message: String(e?.message || e),
      duration_ms: Date.now() - started,
    };
  } finally {
    await browser.close().catch(() => undefined);
  }
}

module.exports = {
  reconcileRetailerPurchaseOrders,
  parseOrderDetailsCsv,
};
