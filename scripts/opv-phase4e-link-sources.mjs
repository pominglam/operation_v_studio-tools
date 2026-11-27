import { readFileSync } from 'node:fs';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const ORIGIN = 'https://operationvstudio.com';
const crawlPath = join(dirname(fileURLToPath(import.meta.url)), '../storage/app/opv-phase4a-crawl-audit.json');
const d = JSON.parse(readFileSync(crawlPath, 'utf8'));

const samples = [
  `${ORIGIN}/`,
  `${ORIGIN}/collections/model-kits`,
  `${ORIGIN}/collections/paints`,
  `${ORIGIN}/cart`,
  `${ORIGIN}/404-test-path-opv`,
];
for (const [url] of Object.entries(d.pages)) {
  if (url.includes('/products/') && samples.length < 8) samples.push(url);
}

async function countAllLinks(url) {
  const r = await fetch(url, { headers: { 'User-Agent': 'OPV-Phase4E' }, redirect: 'follow' });
  const html = await r.text();
  const hrefs = [...html.matchAll(/href=["']([^"']+)["']/gi)].map((m) => m[1]);
  const allRefs = hrefs.filter((h) => h.includes('/collections/all'));
  return {
    url,
    status: r.status,
    all_link_count: allRefs.length,
    unique_all_hrefs: [...new Set(allRefs)],
  };
}

const live = [];
for (const u of samples) {
  live.push(await countAllLinks(u));
  await new Promise((r) => setTimeout(r, 200));
}

// Inlink histogram by URL pattern
const byPattern = { product: 0, collection: 0, page: 0, policy: 0, other: 0 };
for (const [url, page] of Object.entries(d.pages)) {
  if ((page.inlinks || 0) === 0) continue;
  // pages that link TO all - we don't have reverse map; use pages with outlinks - can't
}
// Reverse inlinks: approximate from crawl - pages whose outlinks included all - no html stored

// Count pages that were discovered FROM /collections/all (children)
let fromAll = 0;
for (const url of Object.keys(d.pages)) {
  if (url.startsWith(`${ORIGIN}/collections/all`)) fromAll++;
}

console.log(
  JSON.stringify(
    {
      crawl_all_inlinks_field: d.pages[`${ORIGIN}/collections/all`]?.inlinks,
      crawl_all_pagination_urls: fromAll,
      live_samples: live,
    },
    null,
    2,
  ),
);
