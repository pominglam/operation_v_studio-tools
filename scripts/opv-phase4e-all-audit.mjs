const ORIGIN = 'https://operationvstudio.com';

async function fetchNoRedirect(path) {
  const r = await fetch(`${ORIGIN}${path}`, {
    redirect: 'manual',
    headers: { 'User-Agent': 'OPV-Phase4E-All-Audit' },
  });
  const text = r.status === 200 ? await r.text() : '';
  return { status: r.status, location: r.headers.get('location'), text };
}

function parseMeta(text, url) {
  const canonical =
    text.match(/rel=["']canonical["'][^>]+href=["']([^"']+)["']/i)?.[1] ??
    text.match(/href=["']([^"']+)["'][^>]+rel=["']canonical["']/i)?.[1] ??
    null;
  const robots = text.match(/name=["']robots["'][^>]+content=["']([^"']+)["']/i)?.[1] ?? null;
  const title = text.match(/<title[^>]*>([^<]+)/i)?.[1]?.trim() ?? null;
  const metaDesc =
    text.match(/name=["']description["'][^>]+content=["']([^"']*)["']/i)?.[1] ?? null;
  const h1 = text.match(/<h1[^>]*>([^<]+)/i)?.[1]?.trim() ?? null;
  const productCountHint = text.match(/(\d+)\s+products/i)?.[1] ?? null;
  const hasFacets = /facets|FacetFiltersForm|ovs-model-kit/i.test(text);
  const hasPagination = /pagination|page=\d+/i.test(text);
  const sortLinks = [...text.matchAll(/sort_by=([a-z_]+)/gi)].map((m) => m[1]);
  const filterParams = [...text.matchAll(/\?[^"']*(?:filter\.|ovs_|page=)/gi)].length;

  return {
    url,
    canonical,
    robots,
    indexable: !robots || !/noindex/i.test(robots),
    title,
    meta_description: metaDesc,
    h1,
    product_count_hint: productCountHint,
    has_facets: hasFacets,
    has_pagination_markup: hasPagination,
    sort_by_variants: [...new Set(sortLinks)].slice(0, 10),
    query_like_strings: filterParams,
  };
}

async function productCount() {
  let page = 1;
  let total = 0;
  for (;;) {
    const data = await fetch(`${ORIGIN}/collections/all/products.json?limit=250&page=${page}`, {
      headers: { 'User-Agent': 'OPV-Phase4E-All-Audit' },
    }).then((r) => r.json());
    const products = data.products ?? [];
    if (products.length === 0) break;
    total += products.length;
    if (products.length < 250) break;
    page += 1;
    await new Promise((r) => setTimeout(r, 150));
  }
  return { pages: page, total };
}

const idx = await fetch(`${ORIGIN}/sitemap.xml`).then((r) => r.text());
let sitemapListed = idx.includes('/collections/all');
if (!sitemapListed) {
  const maps = [...idx.matchAll(/<loc>([^<]+)<\/loc>/g)].map((m) => m[1]);
  for (const m of maps.filter((u) => u.includes('collection'))) {
    const t = await fetch(m).then((r) => r.text());
    if (t.includes('/collections/all')) {
      sitemapListed = true;
      break;
    }
  }
}

const page = await fetchNoRedirect('/collections/all');
const meta = page.status === 200 ? parseMeta(page.text, `${ORIGIN}/collections/all`) : { error: 'non-200' };
const counts = page.status === 200 ? await productCount() : null;

// Page 2 probe
let page2 = null;
if (page.status === 200) {
  const p2 = await fetchNoRedirect('/collections/all?page=2');
  page2 = { status: p2.status, product_hint: p2.text.match(/(\d+)\s+products/i)?.[1] ?? null };
}

console.log(
  JSON.stringify(
    {
      http: { status: page.status, location: page.location },
      meta,
      products_json: counts,
      page2,
      sitemap_listed: sitemapListed,
      collection_type_hint: {
        handle_all: true,
        ovs_mk_filters: meta.has_facets && /ovs-model-kit/i.test(page.text || ''),
        dawn_facets: /FacetFiltersForm|facets\.js/i.test(page.text || ''),
      },
    },
    null,
    2,
  ),
);
