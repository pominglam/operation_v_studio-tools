const ORIGIN = 'https://operationvstudio.com';
const MAX = 350;
const DELAY = 120;

const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

function normalize(href, base) {
  try {
    const u = new URL(href, base);
    if (!['operationvstudio.com', 'www.operationvstudio.com'].includes(u.hostname)) return null;
    u.hash = '';
    return u.toString().replace(/\/+$/, '');
  } catch {
    return null;
  }
}

function extractLinks(html, base) {
  const links = [];
  const re = /<a[^>]+href=["']([^"'#]+)["']/gi;
  let m;
  while ((m = re.exec(html)) !== null) {
    const n = normalize(m[1], base);
    if (n) links.push(n);
  }
  return links;
}

const idx = await fetch(`${ORIGIN}/sitemap.xml`).then((r) => r.text());
const seeds = new Set([`${ORIGIN}/`, `${ORIGIN}/cart`]);
for (const loc of idx.matchAll(/<loc>([^<]+)<\/loc>/g)) {
  const u = normalize(loc[1], ORIGIN);
  if (u && u.includes('/products/')) seeds.add(u);
  if (seeds.size > 120) break;
}

const queue = [...seeds];
const seen = new Set();
let inlinkCount = 0;
const sources = new Map();

while (queue.length && seen.size < MAX) {
  const url = queue.shift();
  if (!url || seen.has(url)) continue;
  seen.add(url);
  await sleep(DELAY);
  let html = '';
  try {
    const r = await fetch(url, { headers: { 'User-Agent': 'OPV-Phase4F-MiniCrawl' } });
    if (!r.headers.get('content-type')?.includes('text/html')) continue;
    html = await r.text();
  } catch {
    continue;
  }
  for (const link of extractLinks(html, url)) {
    if (link.includes('/collections/all')) {
      inlinkCount += 1;
      sources.set(url, (sources.get(url) || 0) + 1);
    }
    if (!seen.has(link) && !queue.includes(link)) queue.push(link);
  }
}

console.log(
  JSON.stringify(
    {
      pages_crawled: seen.size,
      collections_all_inlink_occurrences: inlinkCount,
      unique_source_pages: sources.size,
      top_sources: [...sources.entries()]
        .sort((a, b) => b[1] - a[1])
        .slice(0, 15)
        .map(([u, c]) => ({ url: u, refs: c })),
    },
    null,
    2,
  ),
);
