import { readFileSync } from 'node:fs';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const crawlPath = join(dirname(fileURLToPath(import.meta.url)), '../storage/app/opv-phase4a-crawl-audit.json');
const d = JSON.parse(readFileSync(crawlPath, 'utf8'));

const idx = await (await fetch('https://operationvstudio.com/sitemap.xml')).text();
const maps = [...idx.matchAll(/<loc>([^<]+)<\/loc>/g)].map((m) => m[1]);
const urls = new Set();
for (const m of maps) {
  await new Promise((r) => setTimeout(r, 250));
  const t = await (await fetch(m)).text();
  for (const loc of t.matchAll(/<loc>([^<]+)<\/loc>/g)) urls.add(loc[1].replace(/\/+$/, ''));
}

let sm404 = 0;
let smNoindex = 0;
const bad = [];
for (const u of urls) {
  const p = d.pages[u];
  if (!p) continue;
  if (p.status === 404) {
    sm404++;
    bad.push({ u, issue: '404' });
  }
  if ((p.robots || '').includes('noindex')) {
    smNoindex++;
    bad.push({ u, issue: 'noindex' });
  }
}

const legacyInSitemap = [...urls].filter(
  (u) =>
    u.includes('/collections/30mm') ||
    u.includes('/collections/30ms') ||
    u.endsWith('/collections/gunpla'),
);
const aboutPages = [...urls].filter((u) => u.includes('/pages/about'));

console.log(
  JSON.stringify(
    {
      sitemapUrls: urls.size,
      sm404,
      smNoindex,
      legacyInSitemap,
      aboutPages,
      hasAll: [...urls].some((u) => u.includes('/collections/all')),
      badSample: bad.slice(0, 20),
    },
    null,
    2,
  ),
);
