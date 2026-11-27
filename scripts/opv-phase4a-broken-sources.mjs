import { readFileSync } from 'node:fs';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const p = join(dirname(fileURLToPath(import.meta.url)), '../storage/app/opv-phase4a-crawl-audit.json');
const d = JSON.parse(readFileSync(p, 'utf8'));

const targets = new Set([
  'https://operationvstudio.com/pages/about-us',
  'https://operationvstudio.com/policies/shipping-policy',
  'https://operationvstudio.com/collections/30mm',
  'https://operationvstudio.com/collections/30ms',
  'https://operationvstudio.com/collections/gunpla',
  'https://operationvstudio.com/collections/all',
]);

const sources = {};
for (const t of targets) sources[t] = [];

for (const page of Object.values(d.pages)) {
  if (!page.outlinkCount) continue;
  // outlinks not stored - re-parse unavailable; use inlinks inverse
}

for (const [url, count] of Object.entries(
  Object.fromEntries(
    Object.values(d.pages).map((pg) => {
      /* inlinks stored on page */
      return [];
    }),
  ),
)) {}

// inlinks map: built during crawl on each page key
const inlinks = {};
for (const [url, page] of Object.entries(d.pages)) {
  inlinks[url] = page.inlinks || 0;
}

for (const t of targets) {
  console.log(t, 'inlinks', inlinks[t] ?? 0);
}

const allPages = Object.values(d.pages).filter((x) => x.url.includes('/collections/all'));
console.log('/collections/all pages crawled', allPages.length, 'max page', Math.max(...allPages.map((x) => parseInt(x.url.match(/page=(\d+)/)?.[1] || '1', 10))));

const sitemapMissing = [];
const indexableCollections = Object.values(d.pages).filter(
  (x) => x.url.includes('/collections/') && !x.url.includes('?') && x.status === 200 && !(x.robots || '').includes('noindex'),
);
console.log('clean collection URLs in crawl', indexableCollections.length);

const noCanonical = Object.values(d.pages).filter((x) => x.status === 200 && !x.canonical && x.contentType?.includes('text/html'));
console.log('200 HTML missing canonical sample', noCanonical.slice(0, 15).map((x) => x.url));
