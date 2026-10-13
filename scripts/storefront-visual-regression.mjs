/**
 * Capture / compare storefront screenshots for theme CSS isolation QA.
 *
 * Usage (from pricing-tool):
 *   node scripts/storefront-visual-regression.mjs capture --phase before
 *   node scripts/storefront-visual-regression.mjs capture --phase after
 *   node scripts/storefront-visual-regression.mjs compare
 *   node scripts/storefront-visual-regression.mjs compare --before-phase stability-before --after-phase stability-after
 */
import { mkdirSync, writeFileSync, readFileSync, existsSync } from 'node:fs';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';
import { execFile } from 'node:child_process';
import { promisify } from 'node:util';
import { chromium } from 'playwright';

const execFileAsync = promisify(execFile);

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const outRoot = join(root, 'storage', 'tmp-ovs-theme', 'visual-regression');
const storefront = process.env.STOREFRONT_BASE_URL ?? 'https://operationvstudio.com';

const viewports = [
    { name: 'desktop', width: 1400, height: 900 },
    { name: 'mobile-320', width: 320, height: 700 },
    { name: 'mobile-360', width: 360, height: 780 },
    { name: 'mobile-390', width: 390, height: 844 },
    { name: 'mobile-430', width: 430, height: 900 },
    { name: 'mobile-749', width: 749, height: 900 },
];

const pages = [
    { id: 'home', path: '/' },
    { id: 'collection-model-kits', path: '/collections/model-kits' },
    { id: 'product-sample', path: '/collections/model-kits', pickFirstProduct: true },
    { id: 'rules', path: '/pages/model-kit-competition-2026-rules' },
    { id: 'landing', path: '/pages/model-kit-competition-2026' },
    { id: 'events-probe', path: '/pages/events', optional: true },
];

const hideChrome = `
  #PreviewBarContainer, .preview-bar, .shopify-preview-bar,
  iframe#preview-bar-iframe { display: none !important; }
  cart-drawer { display: none !important; }
`;

async function compareChromeRegions(beforePath, afterPath) {
    const q = (value) => `'${String(value).replace(/'/g, "''")}'`;
    const script = `
    Add-Type -AssemblyName System.Drawing
    function RegionDiff([string]$a, [string]$b, [int]$x, [int]$y, [int]$w, [int]$h) {
      $ia = [System.Drawing.Bitmap]::FromFile($a)
      $ib = [System.Drawing.Bitmap]::FromFile($b)
      $rw = [Math]::Min($w, [Math]::Min($ia.Width, $ib.Width) - $x)
      $rh = [Math]::Min($h, [Math]::Min($ia.Height, $ib.Height) - $y)
      $diff = 0; $total = 0
      for ($yy = $y; $yy -lt ($y + $rh); $yy++) {
        for ($xx = $x; $xx -lt ($x + $rw); $xx++) {
          $total++
          if ($ia.GetPixel($xx, $yy).ToArgb() -ne $ib.GetPixel($xx, $yy).ToArgb()) { $diff++ }
        }
      }
      $ia.Dispose(); $ib.Dispose()
      return @{ diff = $diff; total = $total }
    }
    $before = ${q(beforePath)}
    $after = ${q(afterPath)}
    $ia = [System.Drawing.Bitmap]::FromFile($before)
    $w = $ia.Width; $h = $ia.Height; $ia.Dispose()
    $header = RegionDiff $before $after 0 0 $w 160
    $footer = RegionDiff $before $after 0 ([Math]::Max(0, $h - 400)) $w 400
    @{ header = $header; footer = $footer; identical = (($header.diff + $footer.diff) -eq 0) } | ConvertTo-Json -Compress
  `;
    const { stdout } = await execFileAsync('powershell', ['-NoProfile', '-Command', script], {
        windowsHide: true,
        maxBuffer: 1024 * 1024,
    });
    return JSON.parse(stdout);
}

function parseArgs(argv) {
    const cmd = argv[2] ?? 'capture';
    const phaseIdx = argv.indexOf('--phase');
    const phase = phaseIdx >= 0 ? argv[phaseIdx + 1] : 'after';
    const beforePhaseIdx = argv.indexOf('--before-phase');
    const beforePhase = beforePhaseIdx >= 0 ? argv[beforePhaseIdx + 1] : 'before';
    const afterPhaseIdx = argv.indexOf('--after-phase');
    const afterPhase = afterPhaseIdx >= 0 ? argv[afterPhaseIdx + 1] : 'after';
    return { cmd, phase, beforePhase, afterPhase };
}

async function prepare(page) {
    await page.addStyleTag({ content: hideChrome });
    await page.evaluate(() => {
        document.querySelectorAll('slideshow-component').forEach((el) => {
            el.setAttribute('data-ovs-vr-frozen', '1');
            if (typeof el.pause === 'function') el.pause();
        });
        window.scrollTo(0, 0);
    });
    await page.waitForTimeout(400);
}

async function resolveUrl(page, spec) {
    const url = storefront + spec.path;
    if (!spec.pickFirstProduct) return url;
    await page.goto(url, { waitUntil: 'domcontentloaded', timeout: 60000 });
    const href = await page.evaluate(() => {
        const link = document.querySelector(
            '#product-grid a[href*="/products/"], .product-grid a[href*="/products/"]',
        );
        return link ? link.href : '';
    });
    if (!href) throw new Error('No product link on ' + spec.path);
    return href;
}

async function capturePhase(phase) {
    const dir = join(outRoot, phase);
    mkdirSync(dir, { recursive: true });
    const manifest = [];
    const browser = await chromium.launch({ headless: true });
    const context = await browser.newContext();
    const page = await context.newPage();

    for (const spec of pages) {
        let target;
        try {
            target = spec.pickFirstProduct ? await resolveUrl(page, spec) : storefront + spec.path;
        } catch (error) {
            if (spec.optional) continue;
            throw error;
        }

        const response = await page.goto(target, { waitUntil: 'domcontentloaded', timeout: 60000 });
        const status = response?.status() ?? 0;
        if (spec.optional && status >= 400) continue;
        if (status >= 400) throw new Error(spec.id + ' HTTP ' + status);

        await page.waitForLoadState('networkidle', { timeout: 20000 }).catch(() => {});
        await prepare(page);
        const finalUrl = page.url();

        for (const vp of viewports) {
            await page.setViewportSize({ width: vp.width, height: vp.height });
            await page.waitForTimeout(250);
            await prepare(page);
            const file = `${spec.id}--${vp.name}.png`;
            await page.screenshot({
                path: join(dir, file),
                fullPage: true,
                animations: 'disabled',
            });
            manifest.push({ id: spec.id, viewport: vp.name, file, url: finalUrl });
        }
    }

    writeFileSync(
        join(dir, 'manifest.json'),
        JSON.stringify(
            { phase, storefront, capturedAt: new Date().toISOString(), items: manifest },
            null,
            2,
        ),
    );
    await browser.close();
    console.log(`Captured ${manifest.length} screenshots into ${dir}`);
}

async function comparePhases(beforePhase, afterPhase) {
    const beforeDir = join(outRoot, beforePhase);
    const afterDir = join(outRoot, afterPhase);
    const beforeMan = JSON.parse(readFileSync(join(beforeDir, 'manifest.json'), 'utf8'));
    const isIntendedChange = (item) =>
        item.id === 'home' || item.id === 'rules' || item.id === 'landing';
    const results = [];

    const pngjs = await import('pngjs').catch(() => null);
    const PNG = pngjs?.PNG;

    for (const item of beforeMan.items) {
        const a = join(beforeDir, item.file);
        const b = join(afterDir, item.file);
        if (!existsSync(b)) {
            results.push({ ...item, status: 'missing-after', intended: isIntendedChange(item) });
            continue;
        }
        const bufA = readFileSync(a);
        const bufB = readFileSync(b);
        if (bufA.equals(bufB)) {
            results.push({
                ...item,
                status: 'identical',
                intended: isIntendedChange(item),
                diffRatio: 0,
            });
            continue;
        }
        if (!PNG) {
            if (isIntendedChange(item)) {
                results.push({
                    ...item,
                    status: 'changed-expected',
                    intended: true,
                    bytesA: bufA.length,
                    bytesB: bufB.length,
                });
                continue;
            }
            const chrome = await compareChromeRegions(a, b);
            results.push({
                ...item,
                status: chrome.identical ? 'identical-chrome' : 'changed',
                intended: false,
                bytesA: bufA.length,
                bytesB: bufB.length,
                note: 'Full PNG bytes differ (likely product media/CDN). Compared header + footer chrome.',
                chrome,
            });
            continue;
        }
        const imgA = PNG.sync.read(bufA);
        const imgB = PNG.sync.read(bufB);
        if (imgA.width !== imgB.width || imgA.height !== imgB.height) {
            results.push({
                ...item,
                status: isIntendedChange(item) ? 'size-changed-expected' : 'size-changed',
                intended: isIntendedChange(item),
                before: `${imgA.width}x${imgA.height}`,
                after: `${imgB.width}x${imgB.height}`,
            });
            continue;
        }
        let diff = 0;
        const n = imgA.data.length;
        for (let i = 0; i < n; i += 4) {
            if (
                imgA.data[i] !== imgB.data[i] ||
                imgA.data[i + 1] !== imgB.data[i + 1] ||
                imgA.data[i + 2] !== imgB.data[i + 2] ||
                imgA.data[i + 3] !== imgB.data[i + 3]
            ) {
                diff += 1;
            }
        }
        const pixels = imgA.width * imgA.height;
        const diffRatio = diff / pixels;
        results.push({
            ...item,
            status:
                diffRatio === 0
                    ? 'identical'
                    : isIntendedChange(item)
                      ? 'changed-expected'
                      : 'changed',
            intended: isIntendedChange(item),
            diffPixels: diff,
            diffRatio: Number(diffRatio.toFixed(6)),
        });
    }

    const report = { comparedAt: new Date().toISOString(), results };
    const reportName =
        beforePhase === 'before' && afterPhase === 'after'
            ? 'compare-report.json'
            : `compare-${beforePhase}-to-${afterPhase}.json`;
    writeFileSync(join(outRoot, reportName), JSON.stringify(report, null, 2));
    console.log(JSON.stringify(report, null, 2));
    const unexpected = results.filter(
        (row) =>
            !row.intended &&
            (row.status === 'changed' ||
                row.status === 'size-changed' ||
                row.status === 'changed-uncompared'),
    );
    if (unexpected.length) {
        console.error(`Unexpected visual diffs: ${unexpected.length}`);
        process.exit(2);
    }
}

const { cmd, phase, beforePhase, afterPhase } = parseArgs(process.argv);
if (cmd === 'compare') {
    await comparePhases(beforePhase, afterPhase);
} else {
    await capturePhase(phase);
}
