/**
 * Phase 4A read-only storefront crawl / indexation audit.
 * Usage: node scripts/opv-phase4a-crawl-audit.mjs
 */
import { writeFileSync, mkdirSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const ORIGIN = 'https://operationvstudio.com';
const MAX_URLS = 2200;
const CONCURRENCY = 4;
const DELAY_MS = 180;

const SKIP_PATH_PREFIXES = [
  '/cart',
  '/checkout',
  '/account',
  '/admin',
  '/password',
  '/cdn/',
  '/wpm@',
  '/apps/',
  '.js',
  '.css',
  '.png',
  '.jpg',
  '.webp',
  '.gif',
  '.svg',
  '.xml',
  '.json',
];

const __dirname = dirname(fileURLToPath(import.meta.url));
const OUT = join(__dirname, '../storage/app/opv-phase4a-crawl-audit.json');

const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

function normalizeUrl(href, base) {
  try {
    const u = new URL(href, base);
    if (u.hostname !== 'operationvstudio.com' && u.hostname !== 'www.operationvstudio.com') {
      return null;
    }
    u.hash = '';
    if (u.pathname.endsWith('/') && u.pathname !== '/') {
      u.pathname = u.pathname.replace(/\/+$/, '');
    }
    return u.toString();
  } catch {
    return null;
  }
}

function shouldSkip(url) {
  const u = new URL(url);
  if (u.protocol !== 'https:') return true;
  const p = u.pathname.toLowerCase();
  for (const pref of SKIP_PATH_PREFIXES) {
    if (p.startsWith(pref) || p.includes(pref)) return true;
  }
  return false;
}

function parsePage(html, finalUrl) {
  const canonicalM = html.match(
    /<link[^>]+rel=["']canonical["'][^>]+href=["']([^"']+)["']/i,
  ) || html.match(/href=["']([^"']+)["'][^>]+rel=["']canonical["']/i);
  const robotsM = html.match(
    /<meta[^>]+name=["']robots["'][^>]+content=["']([^"']+)["']/i,
  );
  const titleM = html.match(/<title[^>]*>([^<]*)<\/title>/i);
  const h1Count = (html.match(/<h1[\s>]/gi) || []).length;
  const productCountM =
    html.match(/id=["']ProductCount[^"']*["'][^>]*>([^<]+)</i) ||
    html.match(/class=["'][^"']*product-count[^"']*["'][^>]*>([^<]+)</i);
  const isCollection = finalUrl.includes('/collections/');
  const isSearch = finalUrl.includes('/search');
  const emptyCollection =
    isCollection &&
    (html.includes('collection--empty') ||
      /0\s+products/i.test(productCountM?.[1] || '') ||
      /No products found/i.test(html));

  const links = [];
  const re = /<a[^>]+href=["']([^"'#]+)[^"']*["']/gi;
  let m;
  while ((m = re.exec(html)) !== null) {
    const n = normalizeUrl(m[1], finalUrl);
    if (n && !shouldSkip(n)) links.push(n);
  }

  return {
    canonical: canonicalM ? canonicalM[1].trim() : null,
    robots: robotsM ? robotsM[1].trim().toLowerCase() : null,
    title: titleM ? titleM[1].trim().replace(/\s+/g, ' ') : null,
    h1Count,
    emptyCollection,
    isSearch,
    outlinks: [...new Set(links)],
  };
}

async function fetchUrl(url, redirectChain = []) {
  if (redirectChain.length > 8) {
    return { url, error: 'redirect_loop', chain: redirectChain };
  }
  await sleep(DELAY_MS);
  const res = await fetch(url, {
    redirect: 'manual',
    headers: { 'User-Agent': 'OPV-Phase4A-Crawl-Audit/1.0' },
  });
  const status = res.status;
  const location = res.headers.get('location');
  if (status >= 300 && status < 400 && location) {
    const next = normalizeUrl(location, url) || location;
    return fetchUrl(next, [...redirectChain, { from: url, status, to: next }]);
  }
  const contentType = res.headers.get('content-type') || '';
  let body = '';
  if (contentType.includes('text/html')) {
    body = await res.text();
  }
  return {
    url,
    finalUrl: url,
    status,
    contentType,
    redirectChain,
    html: body,
  };
}

async function fetchSitemapUrls() {
  const urls = new Set();
  const indexRes = await fetch(`${ORIGIN}/sitemap.xml`, {
    headers: { 'User-Agent': 'OPV-Phase4A-Crawl-Audit/1.0' },
  });
  const indexXml = await indexRes.text();
  const childMaps = [...indexXml.matchAll(/<loc>([^<]+)<\/loc>/g)].map((x) => x[1]);
  for (const mapUrl of childMaps.slice(0, 12)) {
    await sleep(100);
    try {
      const r = await fetch(mapUrl, { headers: { 'User-Agent': 'OPV-Phase4A-Crawl-Audit/1.0' } });
      const xml = await r.text();
      for (const m of xml.matchAll(/<loc>([^<]+)<\/loc>/g)) {
        const u = normalizeUrl(m[1], ORIGIN);
        if (u) urls.add(u);
      }
    } catch {
      /* ignore */
    }
  }
  return [...urls];
}

async function main() {
  const seeds = new Set([
    `${ORIGIN}/`,
    `${ORIGIN}/collections/model-kits`,
    `${ORIGIN}/collections/tools-and-supplies`,
    `${ORIGIN}/collections/all`,
    `${ORIGIN}/search?q=gundam`,
    `${ORIGIN}/pages/about-us`,
    `${ORIGIN}/policies/privacy-policy`,
    `${ORIGIN}/policies/refund-policy`,
    `${ORIGIN}/policies/shipping-policy`,
    `${ORIGIN}/policies/terms-of-service`,
    `${ORIGIN}/collections/30mm`,
    `${ORIGIN}/collections/30ms`,
    `${ORIGIN}/collections/30-minutes-missions`,
    `${ORIGIN}/collections/30-minutes-sisters`,
    `${ORIGIN}/collections/gunpla`,
    `${ORIGIN}/collections/high-grade-hg`,
    `${ORIGIN}/collections/model-kits?page=2`,
    `${ORIGIN}/collections/model-kits?ovs_mk_grade=hg`,
    `${ORIGIN}/collections/model-kits?sort_by=best-selling`,
    `${ORIGIN}/collections/paints?ovs_paint_app=hand`,
  ]);

  console.error('Fetching sitemap…');
  const sitemapUrls = await fetchSitemapUrls();
  for (const u of sitemapUrls.slice(0, 400)) seeds.add(u);

  const queue = [...seeds];
  const seen = new Set();
  const pages = {};
  const inlinks = {};

  while (queue.length > 0 && seen.size < MAX_URLS) {
    const batch = [];
    while (batch.length < CONCURRENCY && queue.length > 0 && seen.size + batch.length < MAX_URLS) {
      const u = queue.shift();
      if (!u || seen.has(u) || shouldSkip(u)) continue;
      seen.add(u);
      batch.push(u);
    }
    if (batch.length === 0) break;

    const results = await Promise.all(batch.map((u) => fetchUrl(u)));
    for (const raw of results) {
      if (raw.error) {
        pages[raw.url] = { ...raw, status: 0 };
        continue;
      }
      const parsed =
        raw.html && raw.contentType.includes('text/html')
          ? parsePage(raw.html, raw.finalUrl)
          : { outlinks: [] };
      const key = raw.finalUrl;
      pages[key] = {
        url: key,
        status: raw.status,
        contentType: raw.contentType,
        redirectChain: raw.redirectChain,
        canonical: parsed.canonical ?? null,
        robots: parsed.robots ?? null,
        title: parsed.title ?? null,
        h1Count: parsed.h1Count ?? 0,
        emptyCollection: parsed.emptyCollection ?? false,
        isSearch: parsed.isSearch ?? false,
        outlinkCount: parsed.outlinks?.length ?? 0,
      };

      for (const link of parsed.outlinks || []) {
        inlinks[link] = (inlinks[link] || 0) + 1;
        if (!seen.has(link) && !queue.includes(link)) queue.push(link);
      }
    }
    if (seen.size % 100 === 0) console.error(`Crawled ${seen.size}…`);
  }

  for (const u of Object.keys(pages)) {
    pages[u].inlinks = inlinks[u] || 0;
  }

  const legacyCandidates = [
    '30mm',
    '30ms',
    '30mf',
    '30mp',
    'gunpla',
    'model-kit',
    'model-kits-old',
    'tools-supplies',
    'tools',
    'miscellaneous',
    'misc',
    'pre-orders',
    'preorders',
  ];

  const legacyReports = [];
  for (const handle of legacyCandidates) {
    const r = await fetchUrl(`${ORIGIN}/collections/${handle}`);
    const parsed = r.html ? parsePage(r.html, r.url) : {};
    legacyReports.push({
      handle,
      url: `${ORIGIN}/collections/${handle}`,
      status: r.status,
      redirectChain: r.redirectChain,
      canonical: parsed.canonical ?? null,
      robots: parsed.robots ?? null,
      emptyCollection: parsed.emptyCollection ?? null,
      inlinksFromCrawl: inlinks[`${ORIGIN}/collections/${handle}`] || 0,
    });
  }

  mkdirSync(dirname(OUT), { recursive: true });
  const summary = summarize(pages, sitemapUrls, inlinks);
  const payload = { generatedAt: new Date().toISOString(), summary, legacyReports, pages, sitemapUrlCount: sitemapUrls.length };
  writeFileSync(OUT, JSON.stringify(payload, null, 2));
  console.log(JSON.stringify(summary, null, 2));
  console.error(`Wrote ${OUT}`);
}

function summarize(pages, sitemapUrls, inlinks) {
  const list = Object.values(pages);
  const status = { s200: 0, s3xx: 0, s404: 0, other: 0 };
  let indexable = 0;
  let noindex = 0;
  let canonicalElsewhere = 0;
  let canonicalProblems = 0;
  let linksToRedirect = 0;
  let brokenInternal = 0;
  let soft404 = 0;
  const filterIssues = [];
  const canonicalIssues = [];
  const redirectChains = list.filter((p) => p.redirectChain?.length > 0);

  for (const p of list) {
    if (p.status === 200) status.s200++;
    else if (p.status === 404) status.s404++;
    else if (p.status >= 300 && p.status < 400) status.s3xx++;
    else status.other++;

    const robots = p.robots || '';
    const noindexFlag = robots.includes('noindex');
    if (p.status === 200 && !noindexFlag) indexable++;
    if (noindexFlag) noindex++;

    if (p.canonical && p.url) {
      const canonNorm = normalizeUrl(p.canonical, p.url);
      const selfNorm = normalizeUrl(p.url, p.url);
      if (canonNorm && selfNorm && canonNorm !== selfNorm) {
        canonicalElsewhere++;
        if (p.url.includes('?')) {
          filterIssues.push({ url: p.url, canonical: canonNorm });
        }
      }
      if (canonNorm && pages[canonNorm]?.status === 404) {
        canonicalProblems++;
        canonicalIssues.push({ url: p.url, issue: 'canonical_to_404', canonical: canonNorm });
      }
    } else if (p.status === 200 && p.contentType?.includes('text/html') && !p.isSearch) {
      canonicalProblems++;
      canonicalIssues.push({ url: p.url, issue: 'missing_canonical' });
    }

    if (p.status === 200 && p.emptyCollection) soft404++;

    if (p.url.includes('?') && p.status === 200 && !noindexFlag) {
      const hasOvs = /ovs_/.test(p.url);
      const hasShopifyFilter = /sort_by=|filter\./.test(p.url);
      if ((hasOvs || hasShopifyFilter) && p.canonical) {
        const canonNorm = normalizeUrl(p.canonical, p.url);
        const selfNorm = normalizeUrl(p.url, p.url);
        if (canonNorm === selfNorm) {
          filterIssues.push({ url: p.url, issue: 'filtered_self_canonical' });
        }
      }
    }
  }

  for (const p of list) {
    for (const link of []) {
      /* filled below from graph */
    }
  }

  const sitemapSet = new Set(sitemapUrls.map((u) => normalizeUrl(u, ORIGIN)).filter(Boolean));
  let sitemapInconsistencies = 0;
  for (const u of sitemapSet) {
    const crawled = pages[u];
    if (!crawled) continue;
    if (crawled.status === 404) sitemapInconsistencies++;
    if (crawled.robots?.includes('noindex')) sitemapInconsistencies++;
  }

  const commercialOrphans = [];
  for (const [url, count] of Object.entries(inlinks)) {
    if (count > 1) continue;
    if (!url.includes('/collections/')) continue;
    if (pages[url]?.status === 200 && !(pages[url]?.robots || '').includes('noindex')) {
      commercialOrphans.push({ url, inlinks: count });
    }
  }

  return {
    urlsCrawled: list.length,
    status,
    indexable,
    noindex,
    canonicalElsewhere,
    soft404,
    redirectChainCount: redirectChains.length,
    canonicalProblems,
    filterIssueCount: filterIssues.length,
    filterIssuesSample: filterIssues.slice(0, 25),
    canonicalIssuesSample: canonicalIssues.slice(0, 25),
    sitemapInconsistencies,
    commercialLowInlinkCount: commercialOrphans.length,
    commercialLowInlinkSample: commercialOrphans.slice(0, 30),
  };
}

main().catch((e) => {
  console.error(e);
  process.exit(1);
});
