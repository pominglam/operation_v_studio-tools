import { readFileSync, writeFileSync } from 'node:fs';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const ORIGIN = 'https://operationvstudio.com';
const __dir = dirname(fileURLToPath(import.meta.url));

const PRIORITY = [
  'model-kits',
  'high-grade-hg',
  'real-grade-rg',
  'master-grade-mg',
  'perfect-grade-pg',
  'entry-grade-eg',
  'sd-gundam',
  '30-minutes-missions',
  '30-minutes-sisters',
  'pokemon',
  'evangelion',
  'tools-and-supplies',
  '30-minutes-armored-core',
  'gundam-universal-century',
  'gundam-seed',
  'paints',
  'nippers-and-knives',
  'gunpla',
];

const EXCLUDE = new Set(['30mm', '30ms', '30mm-armored-core', 'miscellaneous', 'all']);

const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

function normalize(href, base) {
  try {
    const u = new URL(href, base);
    if (!['operationvstudio.com', 'www.operationvstudio.com'].includes(u.hostname)) return null;
    u.hash = '';
    let s = u.toString();
    if (s.endsWith('/') && u.pathname !== '/') s = s.slice(0, -1);
    return s;
  } catch {
    return null;
  }
}

function collectionHandleFromUrl(url) {
  const m = url.match(/\/collections\/([^/?#]+)/);
  return m ? m[1] : null;
}

function classifySource(sourceUrl, anchor) {
  const p = new URL(sourceUrl).pathname;
  if (sourceUrl === `${ORIGIN}/` || p === '/') return 'homepage';
  if (p.includes('/products/')) return 'product_page';
  if (p.includes('/collections/')) return 'collection_page';
  if (p.includes('/pages/') || p.includes('/policies/')) return 'informational_page';
  if (p === '/cart' || p.startsWith('/cart')) return 'cart_system';
  if (p.includes('/search')) return 'search';
  return 'other';
}

function extractAnchors(html, base) {
  const out = [];
  const re = /<a[^>]+href=["']([^"'#]+)["'][^>]*>([\s\S]*?)<\/a>/gi;
  let m;
  while ((m = re.exec(html)) !== null) {
    const url = normalize(m[1], base);
    if (!url) continue;
    const text = m[2].replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 120);
    out.push({ url, text });
  }
  return out;
}

// Theme nav inventory (static parse)
const megaPath = join(__dir, '../../ovs-shopify-theme/snippets/ovs-model-kits-mega-menu-poc.liquid');
const megaHtml = readFileSync(megaPath, 'utf8');
const megaLinks = [...megaHtml.matchAll(/\/collections\/([a-z0-9-]+)/g)].map((m) => m[1]);
const megaSet = new Set(megaLinks);

// Crawl from homepage
const MAX_PAGES = 900;
const DELAY = 100;
const queue = [`${ORIGIN}/`];
const seen = new Set();
const depth = new Map([[`${ORIGIN}/`, 0]]);
/** @type {Map<string, {source:string, anchor:string, type:string, depth:number}[]>} */
const inlinks = new Map();

while (queue.length && seen.size < MAX_PAGES) {
  const url = queue.shift();
  if (!url || seen.has(url)) continue;
  seen.add(url);
  const d = depth.get(url) ?? 0;
  let html = '';
  try {
    const r = await fetch(url, { headers: { 'User-Agent': 'OPV-Phase4G-Audit' } });
    if (!r.headers.get('content-type')?.includes('text/html')) continue;
    html = await r.text();
  } catch {
    continue;
  }
  for (const { url: target, text } of extractAnchors(html, url)) {
    const handle = collectionHandleFromUrl(target);
    if (!handle || EXCLUDE.has(handle)) continue;
    const key = `${ORIGIN}/collections/${handle}`;
    const row = {
      source: url,
      anchor: text,
      type: classifySource(url, text),
      depth: d,
    };
    if (!inlinks.has(key)) inlinks.set(key, []);
    inlinks.get(key).push(row);
    if (!seen.has(target) && !queue.includes(target)) {
      depth.set(target, d + 1);
      queue.push(target);
    }
  }
  await sleep(DELAY);
}

async function productCount(handle) {
  const r = await fetch(`${ORIGIN}/collections/${handle}/products.json?limit=250`, {
    headers: { 'User-Agent': 'OPV-Phase4G-Audit' },
  });
  if (!r.ok) return { status: r.status, count: 0 };
  const j = await r.json();
  return { status: 200, count: (j.products ?? []).length, hasMore: (j.products ?? []).length === 250 };
}

const report = [];
for (const handle of PRIORITY) {
  if (EXCLUDE.has(handle)) continue;
  const url = `${ORIGIN}/collections/${handle}`;
  const links = inlinks.get(url) ?? [];
  const uniqueSources = new Set(links.map((l) => l.source));
  const byType = {};
  for (const l of links) byType[l.type] = (byType[l.type] || 0) + 1;
  const minDepth = links.length ? Math.min(...links.map((l) => l.depth)) : null;
  const mega = megaSet.has(handle);
  const inv = await productCount(handle);
  const anchors = [...new Set(links.map((l) => l.anchor).filter(Boolean))].slice(0, 8);
  report.push({
    handle,
    url,
    inventory_first_page: inv.count,
    inventory_status: inv.status,
    total_inlink_occurrences: links.length,
    unique_source_pages: uniqueSources.size,
    min_crawl_depth_from_home: minDepth,
    inlinks_by_source_type: byType,
    in_mega_menu_theme: mega,
    sample_anchors: anchors,
  });
  await sleep(120);
}

// PDP samples
const pdpSamples = [
  { label: 'HG', path: '/products/rg-1144-wing-gundam-zero' },
  { label: 'RG', path: '/products/rg-1144-wing-gundam-zero' },
  { label: 'MG', path: '/products/mg-1100-gundam-barbatos-lupus' },
  { label: '30MM', path: '/products/30mm-1-144-portanova-dark-gray' },
  { label: '30MS', path: '/products/30ms-body-01-color-a' },
  { label: 'Pokemon', path: '/products/pokemon-plamo-collection-quick-ball' },
  { label: 'Tools', path: '/products/bandai-entry-grade-nipper' },
];

const pdpReport = [];
for (const s of pdpSamples) {
  const pageUrl = ORIGIN + s.path;
  let html = '';
  try {
    html = await fetch(pageUrl, { headers: { 'User-Agent': 'OPV-Phase4G-Audit' } }).then((r) => r.text());
  } catch {
    pdpReport.push({ ...s, error: 'fetch_failed' });
    continue;
  }
  const collectionLinks = extractAnchors(html, pageUrl).filter((a) => a.url.includes('/collections/'));
  const visibleBreadcrumb = /class=["'][^"']*breadcrumb/i.test(html)
    ? extractAnchors(html.match(/<nav[^>]*breadcrumb[\s\S]*?<\/nav>/i)?.[0] ?? '', pageUrl)
    : [];
  pdpReport.push({
    label: s.label,
    url: pageUrl,
    html_collection_links: collectionLinks.slice(0, 15),
    html_breadcrumb_nav_links: visibleBreadcrumb,
    has_jsonld_breadcrumb: html.includes('BreadcrumbList'),
  });
  await sleep(150);
}

// Homepage direct collection links
const homeHtml = await fetch(`${ORIGIN}/`, { headers: { 'User-Agent': 'OPV-Phase4G-Audit' } }).then((r) => r.text());
const homeCollectionLinks = extractAnchors(homeHtml, `${ORIGIN}/`).filter((a) => a.url.includes('/collections/'));
const homeHandles = [...new Set(homeCollectionLinks.map((a) => collectionHandleFromUrl(a.url)).filter(Boolean))];

const outPath = join(__dir, '../storage/app/opv-phase4g-internal-link-audit.json');
writeFileSync(
  outPath,
  JSON.stringify(
    {
      generated_at: new Date().toISOString(),
      crawl_pages: seen.size,
      collections: report.sort((a, b) => a.unique_source_pages - b.unique_source_pages),
      homepage_collection_handles: homeHandles,
      homepage_collection_link_count: homeCollectionLinks.length,
      pdp_samples: pdpReport,
      mega_menu_handle_count: megaSet.size,
    },
    null,
    2,
  ),
);
console.log(outPath);
console.log(JSON.stringify({ crawl_pages: seen.size, collections: report.length }, null, 2));
