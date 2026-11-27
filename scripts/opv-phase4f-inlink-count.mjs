const ORIGIN = 'https://operationvstudio.com';

const sampleUrls = [
  `${ORIGIN}/`,
  `${ORIGIN}/collections/model-kits`,
  `${ORIGIN}/collections/paints`,
  `${ORIGIN}/products/mg-1100-gundam-barbatos-lupus`,
  `${ORIGIN}/cart`,
];

async function countAllLinks(url) {
  const r = await fetch(url, {
    headers: { 'User-Agent': 'OPV-Phase4F-Inlink-Count', 'Cache-Control': 'no-cache' },
    redirect: 'follow',
  });
  const html = await r.text();
  const hrefs = [...html.matchAll(/href=["']([^"']+)["']/gi)].map((m) => m[1]);
  const allRefs = hrefs.filter((h) => h.includes('/collections/all'));
  const rootRefs = hrefs.filter((h) => h === '/' || h === ORIGIN || h === `${ORIGIN}/`);
  return {
    url,
    status: r.status,
    collections_all_count: allRefs.length,
    root_or_home_count: rootRefs.length,
    sample_all_hrefs: [...new Set(allRefs)],
  };
}

const samples = [];
for (const u of sampleUrls) {
  samples.push(await countAllLinks(u));
  await new Promise((r) => setTimeout(r, 250));
}

// Estimate sitewide: if product/collection pages have 0 all links, inlinks drop from ~1596 to few contextual only
const totalAllOnSamples = samples.reduce((s, x) => s + x.collections_all_count, 0);

console.log(
  JSON.stringify(
    {
      generated_at: new Date().toISOString(),
      samples,
      total_collections_all_refs_on_samples: totalAllOnSamples,
      note: 'Phase 4A inlinks ~1596 was crawl-wide; compare sample pages before/after',
    },
    null,
    2,
  ),
);
