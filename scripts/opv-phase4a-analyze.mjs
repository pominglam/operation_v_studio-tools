import { readFileSync } from 'node:fs';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const p = join(dirname(fileURLToPath(import.meta.url)), '../storage/app/opv-phase4a-crawl-audit.json');
const d = JSON.parse(readFileSync(p, 'utf8'));
const pages = Object.values(d.pages);
const norm = (u) => u.replace(/\/+$/, '').split('#')[0];

const byStatus = {};
for (const x of pages) byStatus[x.status] = (byStatus[x.status] || 0) + 1;
console.log('status breakdown', byStatus);

console.log(
  '404',
  pages.filter((x) => x.status === 404).map((x) => x.url),
);
console.log('429 count', pages.filter((x) => x.status === 429).length);

const search = pages.filter((x) => x.url.includes('/search'));
console.log(
  'search',
  search.map((x) => ({ u: x.url, robots: x.robots, status: x.status, canon: x.canonical })),
);

const pag = pages.filter((x) => x.url.includes('page='));
console.log(
  'pagination samples',
  pag.slice(0, 12).map((x) => ({ u: x.url, canon: x.canonical, robots: x.robots })),
);

const selfCanonFilter = pages.filter((x) => {
  if (!x.url.includes('?') || x.status !== 200 || !x.canonical) return false;
  return norm(x.url) === norm(x.canonical);
});
console.log('filtered self-canonical (BAD)', selfCanonFilter.length, selfCanonFilter.slice(0, 15).map((x) => x.url));

for (const h of ['30mm', '30ms', '30-minutes-missions', '30-minutes-sisters', 'gunpla', 'miscellaneous', 'beginner-kits']) {
  const u = `https://operationvstudio.com/collections/${h}`;
  const x = d.pages[u];
  console.log(h, x ? { status: x.status, canon: x.canonical, empty: x.emptyCollection, in: x.inlinks, robots: x.robots } : 'missing');
}

console.log(
  'empty collections',
  pages.filter((x) => x.status === 200 && x.emptyCollection).map((x) => ({ u: x.url, in: x.inlinks })),
);

const linkToRedirect = [];
for (const [url, page] of Object.entries(d.pages)) {
  if (page.redirectChain?.length) linkToRedirect.push(url);
}
console.log('pages fetched after redirect chain', linkToRedirect);

// internal links pointing to legacy from outlinks - scan
const legacyUrls = new Set(['https://operationvstudio.com/collections/30mm', 'https://operationvstudio.com/collections/30ms', 'https://operationvstudio.com/collections/gunpla']);
let refsLegacy = 0;
for (const page of pages) {
  // outlinks not stored fully - use inlinks on legacy
}
for (const u of legacyUrls) {
  const x = d.pages[u];
  if (x) console.log('legacy inlinks', u, x.inlinks);
}
