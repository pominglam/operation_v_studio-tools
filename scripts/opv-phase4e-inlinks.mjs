import { readFileSync } from 'node:fs';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const p = join(dirname(fileURLToPath(import.meta.url)), '../storage/app/opv-phase4a-crawl-audit.json');
const d = JSON.parse(readFileSync(p, 'utf8'));

const target = 'https://operationvstudio.com/collections/all';
const allEntry = d.pages[target] ?? null;

const sources = [];
for (const [url, page] of Object.entries(d.pages ?? {})) {
  const html = page.html ?? '';
  if (!html.includes('/collections/all')) continue;
  const matches = html.match(/\/collections\/all[^"'<\s]*/g) ?? [];
  sources.push({
    url,
    status: page.status,
    link_refs: matches.length,
    sample_hrefs: [...new Set(matches)].slice(0, 5),
  });
}
sources.sort((a, b) => b.link_refs - a.link_refs);

const allPagination = Object.keys(d.pages).filter((u) => u.includes('/collections/all'));
const inlinkField = allEntry?.inlinks ?? null;

console.log(
  JSON.stringify(
    {
      target_inlinks_field: inlinkField,
      pages_linking_to_all: sources.length,
      total_href_occurrences: sources.reduce((s, x) => s + x.link_refs, 0),
      top_sources: sources.slice(0, 40),
      pagination_urls_in_crawl: allPagination.length,
      pagination_samples: allPagination.slice(0, 8).concat(allPagination.slice(-3)),
      all_page_meta: allEntry
        ? {
            status: allEntry.status,
            canonical: allEntry.canonical,
            robots: allEntry.robots,
            inlinks: allEntry.inlinks,
            outlinkCount: allEntry.outlinkCount,
            emptyCollection: allEntry.emptyCollection,
          }
        : null,
    },
    null,
    2,
  ),
);
