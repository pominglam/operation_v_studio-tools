/**
 * Read-only OPV storefront image audit (Phase 1). Run: node scripts/opv-image-seo-audit.mjs
 */
import { chromium } from '@playwright/test';
import { writeFileSync } from 'node:fs';

const BASE = 'https://operationvstudio.com';
const COLLECTIONS = [
  '/collections/high-grade-hg',
  '/collections/real-grade-rg',
  '/collections/master-grade-mg',
  '/collections/30-minutes-missions',
  '/collections/30-minutes-sisters',
  '/collections/pokemon',
  '/collections/tools-and-supplies',
];

const WEAK_FILENAME =
  /(?:^|[\/_-])(?:IMG[_-]?\d+|DSC\d+|image[_-]?\d+|photo[_-]?\d+|\d{8,})(?:\.|$)/i;

function classifyFilename(url) {
  try {
    const path = new URL(url).pathname.split('/').pop() || '';
    const base = decodeURIComponent(path.replace(/\?.*$/, ''));
    if (!base || base.length < 3) return 'system';
    if (/^[a-f0-9-]{20,}\.(jpg|jpeg|png|webp|gif)$/i.test(base)) return 'system';
    if (WEAK_FILENAME.test(base)) return 'weak';
    if (
      /^(hg|rg|mg|pg|eg|sd|30mm|30ms|pokemon|bandai|gundam|tamiya|mr\.|g-tool|ovs-)/i.test(
        base,
      ) ||
      base.split(/[-_]/).filter((p) => p.length > 2).length >= 3
    ) {
      return 'good';
    }
    if (/\.(jpg|jpeg|png|webp)$/i.test(base) && base.length > 12) return 'acceptable';
    if (/^\d+\.(jpg|png)$/i.test(base)) return 'weak';
    return 'acceptable';
  } catch {
    return 'system';
  }
}

function classifyAlt(alt, context) {
  const a = (alt ?? '').trim();
  if (a === '') return context === 'decorative' ? 'decorative' : 'missing';
  const lower = a.toLowerCase();
  if (['image', 'product image', 'product', 'photo', 'picture', 'gunpla'].includes(lower)) {
    return 'generic';
  }
  if (/\b(gundam|gunpla|bandai|hg|rg|mg)\b.*\b(gundam|gunpla|bandai|hg|rg|mg)\b/i.test(a) && a.length > 80) {
    return 'keyword_stuffed';
  }
  if (a.length >= 8) return 'good';
  return 'generic';
}

function extFromUrl(url) {
  const m = url.match(/\.(png|jpe?g|webp|avif|gif)(\?|$)/i);
  return m ? m[1].toLowerCase() : 'other';
}

async function collectPageImages(page, pageUrl, viewportFold) {
  await page.goto(pageUrl, { waitUntil: 'domcontentloaded', timeout: 90000 });
  await page.waitForTimeout(4000);

  const imgs = await page.evaluate((foldY) => {
    const out = [];
    for (const img of document.querySelectorAll('img')) {
      const r = img.getBoundingClientRect();
      const rectW = Math.round(r.width);
      const rectH = Math.round(r.height);
      out.push({
        currentSrc: img.currentSrc || img.src || '',
        src: img.getAttribute('src') || '',
        alt: img.getAttribute('alt'),
        loading: img.getAttribute('loading'),
        fetchPriority: img.getAttribute('fetchpriority'),
        srcset: img.getAttribute('srcset') || '',
        sizes: img.getAttribute('sizes') || '',
        widthAttr: img.getAttribute('width'),
        heightAttr: img.getAttribute('height'),
        naturalWidth: img.naturalWidth,
        naturalHeight: img.naturalHeight,
        rectW,
        rectH,
        aboveFold: r.top < foldY && r.bottom > 0,
        role: img.closest('header, nav, .header') ? 'nav' : img.closest('.card') ? 'card' : 'other',
      });
    }
    return out;
  }, viewportFold);

  const resources = await page.evaluate(() => {
    return performance
      .getEntriesByType('resource')
      .filter((e) => /\.(png|jpe?g|webp|avif|gif)/i.test(e.name) || /\/cdn\/shop\//i.test(e.name))
      .map((e) => ({
        url: e.name,
        transferSize: e.transferSize,
        encodedBodySize: e.encodedBodySize,
        decodedBodySize: e.decodedBodySize,
      }));
  });

  return { imgs, resources };
}

async function discoverProductUrls(page, collectionPath, maxPerCollection) {
  await page.goto(BASE + collectionPath, { waitUntil: 'domcontentloaded', timeout: 90000 });
  await page.waitForTimeout(2000);
  const links = await page.evaluate(() => {
    const hrefs = new Set();
    for (const a of document.querySelectorAll('a[href*="/products/"]')) {
      const h = a.getAttribute('href');
      if (h && !h.includes('?')) hrefs.add(h.split('#')[0]);
    }
    return [...hrefs];
  });
  return links.slice(0, maxPerCollection);
}

async function headMeta(url) {
  try {
    const res = await fetch(url, { method: 'HEAD', redirect: 'follow' });
    const cl = res.headers.get('content-length');
    const type = res.headers.get('content-type') || '';
    return {
      ok: res.ok,
      status: res.status,
      bytes: cl ? parseInt(cl, 10) : null,
      contentType: type,
    };
  } catch {
    return { ok: false, status: 0, bytes: null, contentType: '' };
  }
}

async function main() {
  const browser = await chromium.launch({ headless: true });
  const context = await browser.newContext({
    viewport: { width: 1400, height: 900 },
    userAgent:
      'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
  });
  const page = await context.newPage();

  const allImages = [];
  const allResources = [];
  const pagesSampled = [];
  const productUrls = new Set();

  const listPages = [{ url: BASE + '/', label: 'home' }];
  for (const c of COLLECTIONS) {
    listPages.push({ url: BASE + c, label: c });
  }

  for (const lp of listPages) {
    pagesSampled.push(lp.url);
    const { imgs, resources } = await collectPageImages(page, lp.url, 700);
    for (const im of imgs) {
      allImages.push({ ...im, pageUrl: lp.url, pageType: lp.label === 'home' ? 'home' : 'collection' });
    }
    for (const r of resources) {
      allResources.push({ ...r, pageUrl: lp.url });
    }
    const discovered = await discoverProductUrls(page, lp.label === 'home' ? COLLECTIONS[0] : lp.label, 4);
    for (const d of discovered) productUrls.add(d.startsWith('http') ? d : BASE + d);
  }

  const extraProducts = [
    '/products/hg-1144-gundam-g-self-equiped-with-perfect-pack',
    '/products/hgfc-master-gundam-fuun-saiki',
  ];
  for (const p of extraProducts) productUrls.add(BASE + p);

  const productList = [...productUrls].slice(0, 24);
  for (const purl of productList) {
    pagesSampled.push(purl);
    const { imgs, resources } = await collectPageImages(page, purl, 700);
    for (const im of imgs) {
      allImages.push({ ...im, pageUrl: purl, pageType: 'product' });
    }
    for (const r of resources) {
      allResources.push({ ...r, pageUrl: purl });
    }
  }

  await browser.close();

  const filenameCounts = { good: 0, acceptable: 0, weak: 0, system: 0 };
  const altCounts = { good: 0, missing: 0, generic: 0, decorative: 0, keyword_stuffed: 0, duplicate: 0 };
  const altByContext = {
    product_primary: { good: 0, missing: 0, generic: 0, other: 0 },
    product_gallery: { good: 0, missing: 0, generic: 0, other: 0 },
    collection_card: { good: 0, missing: 0, generic: 0, other: 0 },
    home: { good: 0, missing: 0, generic: 0, other: 0 },
    nav: { good: 0, missing: 0, generic: 0, other: 0 },
  };
  const altSeen = new Map();
  const formatCounts = { png: 0, jpeg: 0, webp: 0, avif: 0, other: 0 };
  let withSrcset = 0;
  let withSizes = 0;
  let withWh = 0;
  let lazyAboveFold = 0;
  let lcpCandidates = [];

  for (const im of allImages) {
    const src = im.currentSrc || im.src;
    if (!src || src.startsWith('data:')) continue;
    const fn = classifyFilename(src);
    filenameCounts[fn]++;

    const ext = extFromUrl(src);
    if (ext === 'png') formatCounts.png++;
    else if (ext === 'jpg' || ext === 'jpeg') formatCounts.jpeg++;
    else if (ext === 'webp') formatCounts.webp++;
    else if (ext === 'avif') formatCounts.avif++;
    else formatCounts.other++;

    if (im.srcset) withSrcset++;
    if (im.sizes) withSizes++;
    if (im.widthAttr && im.heightAttr) withWh++;

    let ctx = 'other';
    if (im.pageType === 'product' && im.aboveFold && im.naturalWidth > 400) ctx = 'product_primary';
    else if (im.pageType === 'product') ctx = 'product_gallery';
    else if (im.pageType === 'collection' && im.role === 'card') ctx = 'collection_card';
    else if (im.pageType === 'home') ctx = 'home';
    else if (im.role === 'nav') ctx = 'nav';

    const altClass = classifyAlt(im.alt, ctx === 'nav' ? 'decorative' : 'meaningful');
    altCounts[altClass === 'keyword_stuffed' ? 'keyword_stuffed' : altClass]++;
    const bucket = altByContext[ctx] || altByContext.home;
    if (altClass === 'good') bucket.good++;
    else if (altClass === 'missing') bucket.missing++;
    else if (altClass === 'generic') bucket.generic++;
    else bucket.other = (bucket.other || 0) + 1;

    const altKey = (im.alt || '').trim().toLowerCase();
    if (altKey && altKey.length > 5) {
      altSeen.set(altKey, (altSeen.get(altKey) || 0) + 1);
    }

    if (im.loading === 'lazy' && im.aboveFold && im.rectW > 200) lazyAboveFold++;
    if (im.pageType === 'home' && im.aboveFold && im.rectW > 600) {
      lcpCandidates.push({ src, loading: im.loading, fetchPriority: im.fetchPriority, rectW: im.rectW });
    }
    if (im.pageType === 'product' && im.aboveFold && im.naturalWidth > 500) {
      lcpCandidates.push({ src, loading: im.loading, fetchPriority: im.fetchPriority, pageUrl: im.pageUrl });
    }
  }

  for (const [, count] of altSeen) {
    if (count > 8) altCounts.duplicate += count;
  }

  const resourceByUrl = new Map();
  for (const r of allResources) {
    const prev = resourceByUrl.get(r.url);
    if (!prev || r.transferSize > prev.transferSize) {
      resourceByUrl.set(r.url, r);
    }
  }

  const topResources = [...resourceByUrl.entries()]
    .map(([url, r]) => ({ url, ...r }))
    .sort((a, b) => (b.transferSize || b.encodedBodySize || 0) - (a.transferSize || a.encodedBodySize || 0))
    .slice(0, 30);

  const headChecks = [];
  for (const tr of topResources.slice(0, 25)) {
    const clean = tr.url.split(' ')[0];
    const head = await headMeta(clean);
    headChecks.push({ url: clean, ...head, transferSize: tr.transferSize });
  }

  const mismatchSamples = [];
  for (const im of allImages) {
    if (im.naturalWidth > 0 && im.rectW > 0 && im.naturalWidth > im.rectW * 2.5 && im.rectW > 80) {
      mismatchSamples.push({
        pageUrl: im.pageUrl,
        src: (im.currentSrc || im.src).slice(0, 120),
        natural: `${im.naturalWidth}x${im.naturalHeight}`,
        rendered: `${im.rectW}x${im.rectH}`,
        ratio: (im.naturalWidth / im.rectW).toFixed(1),
      });
    }
  }

  const totalFn = Object.values(filenameCounts).reduce((a, b) => a + b, 0);
  const meaningfulAlt = allImages.filter((i) => (i.currentSrc || i.src) && !i.src?.includes('icon'));
  const totalAlt = meaningfulAlt.length;

  const report = {
    pagesSampled: pagesSampled.length,
    productsSampled: productList.length,
    imagesAnalyzed: allImages.filter((i) => i.currentSrc || i.src).length,
    filenamePct: {
      descriptive: (((filenameCounts.good + filenameCounts.acceptable) / totalFn) * 100).toFixed(1),
      weak: ((filenameCounts.weak / totalFn) * 100).toFixed(1),
      system: ((filenameCounts.system / totalFn) * 100).toFixed(1),
    },
    filenameCounts,
    altCounts,
    altByContext,
    formatCounts,
    responsive: {
      srcsetPct: ((withSrcset / totalAlt) * 100).toFixed(1),
      sizesPct: ((withSizes / totalAlt) * 100).toFixed(1),
      widthHeightPct: ((withWh / totalAlt) * 100).toFixed(1),
    },
    lazyAboveFold,
    lcpCandidates: lcpCandidates.slice(0, 8),
    topResources: topResources.slice(0, 20),
    headChecks: headChecks.slice(0, 20),
    mismatchSamples: mismatchSamples.slice(0, 15),
    broken: headChecks.filter((h) => !h.ok && h.status >= 400),
  };

  const outPath = 'storage/app/opv-image-seo-audit.json';
  writeFileSync(outPath, JSON.stringify(report, null, 2));
  console.log('Wrote', outPath);
  console.log(JSON.stringify(report, null, 2));
}

main().catch((e) => {
  console.error(e);
  process.exit(1);
});
