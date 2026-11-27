const ORIGIN = 'https://operationvstudio.com';

async function probe(path, follow = false) {
  const r = await fetch(`${ORIGIN}${path}`, {
    redirect: follow ? 'follow' : 'manual',
    headers: { 'User-Agent': 'OPV-Phase4D-Verify' },
  });
  return { status: r.status, url: r.url, location: r.headers.get('location') };
}

async function pageMeta(path) {
  const t = await fetch(`${ORIGIN}${path}`, {
    headers: { 'User-Agent': 'OPV-Phase4D-Verify' },
  }).then((r) => r.text());
  const canonical =
    t.match(/rel=["']canonical["'][^>]+href=["']([^"']+)["']/i)?.[1] ??
    t.match(/href=["']([^"']+)["'][^>]+rel=["']canonical["']/i)?.[1] ??
    null;
  const robots = t.match(/name=["']robots["'][^>]+content=["']([^"']+)["']/i)?.[1] ?? null;
  const title = t.match(/<title[^>]*>([^<]+)/i)?.[1]?.trim() ?? null;
  const metaDesc =
    t.match(/name=["']description["'][^>]+content=["']([^"']*)["']/i)?.[1] ?? null;
  const h1 = t.match(/<h1[^>]*>([^<]+)/i)?.[1]?.trim() ?? null;
  const productCountHint = t.match(/(\d+)\s+products/i)?.[1] ?? null;

  return {
    canonical,
    robots,
    indexable: !robots || !/noindex/i.test(robots),
    title,
    meta_description: metaDesc,
    h1,
    product_count_hint: productCountHint,
  };
}

async function productCount(handle) {
  let page = 1;
  let total = 0;
  for (;;) {
    const data = await fetch(
      `${ORIGIN}/collections/${handle}/products.json?limit=250&page=${page}`,
      { headers: { 'User-Agent': 'OPV-Phase4D-Verify' } },
    ).then((r) => r.json());
    const products = data.products ?? [];
    if (products.length === 0) break;
    total += products.length;
    if (products.length < 250) break;
    page += 1;
  }
  return total;
}

const legacyNoFollow = await probe('/collections/30mm-armored-core', false);
const legacyFollow = await probe('/collections/30mm-armored-core', true);
const destination = {
  ...(await pageMeta('/collections/30-minutes-armored-core')),
  products_json: await productCount('30-minutes-armored-core'),
};
const gunplaProbe = await probe('/collections/gunpla', false);
const gunpla = {
  http_status: gunplaProbe.status,
  ...(await pageMeta('/collections/gunpla')),
  products_json: await productCount('gunpla'),
};

const oneHop =
  legacyNoFollow.status === 301 &&
  legacyNoFollow.location?.includes('/collections/30-minutes-armored-core') &&
  legacyFollow.url.includes('/collections/30-minutes-armored-core') &&
  legacyFollow.status === 200;

console.log(
  JSON.stringify(
    {
      one_hop_301: oneHop,
      legacy: { no_follow: legacyNoFollow, follow: legacyFollow },
      destination,
      gunpla_unchanged: gunplaProbe.status === 200,
      gunpla,
    },
    null,
    2,
  ),
);
