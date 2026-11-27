const ORIGIN = 'https://operationvstudio.com';
const HANDLES = ['gunpla', '30mm-armored-core', '30-minutes-armored-core', 'model-kits', '30-minutes-missions'];

async function fetchText(url, follow = true) {
  const res = await fetch(url, {
    redirect: follow ? 'follow' : 'manual',
    headers: { 'User-Agent': 'OPV-Phase4C-Legacy-Audit' },
  });
  const text = await res.text();
  return { status: res.status, url: res.url, headers: Object.fromEntries(res.headers), text };
}

function parsePage(text, requestedUrl) {
  const canonical =
    text.match(/rel=["']canonical["'][^>]+href=["']([^"']+)["']/i)?.[1] ??
    text.match(/href=["']([^"']+)["'][^>]+rel=["']canonical["']/i)?.[1] ??
    null;
  const robots = text.match(/name=["']robots["'][^>]+content=["']([^"']+)["']/i)?.[1] ?? null;
  const title = text.match(/<title[^>]*>([^<]+)<\/title>/i)?.[1]?.trim() ?? null;
  const metaDesc =
    text.match(/name=["']description["'][^>]+content=["']([^"']*)["']/i)?.[1] ?? null;
  let h1 =
    text.match(/class="[^"]*collection-hero[^"]*"[^>]*>[\s\S]*?<span[^>]*>([^<]+)</i)?.[1]?.trim() ??
    text.match(/<h1[^>]*>([^<]+)</i)?.[1]?.trim() ??
    null;
  let productCount = null;
  const pm = text.match(/(\d+)\s+products/i);
  if (pm) productCount = Number(pm[1]);
  else if (text.includes('collection--empty') || /No products found/i.test(text)) productCount = 0;

  const inStockHint = (text.match(/"available":true/g) ?? []).length;

  return {
    requestedUrl,
    canonical,
    robots,
    indexable: !robots || !/noindex/i.test(robots),
    title,
    meta_description: metaDesc,
    h1,
    product_count_hint: productCount,
    in_stock_card_hint: inStockHint,
  };
}

const idx = await (await fetch(`${ORIGIN}/sitemap.xml`)).text();
const mapUrls = [...idx.matchAll(/<loc>([^<]+)<\/loc>/g)].map((m) => m[1]);
const collectionUrls = new Set();
for (const m of mapUrls.filter((u) => u.includes('sitemap/collections'))) {
  await new Promise((r) => setTimeout(r, 200));
  const t = await (await fetch(m)).text();
  for (const loc of t.matchAll(/<loc>([^<]+)<\/loc>/g)) collectionUrls.add(loc[1]);
}

const pages = {};
for (const handle of HANDLES) {
  const requested = `${ORIGIN}/collections/${handle}`;
  await new Promise((r) => setTimeout(r, 250));
  const noFollow = await fetchText(requested, false);
  const follow = noFollow.status >= 300 && noFollow.status < 400 ? null : await fetchText(requested, true);
  const body = follow ?? noFollow;
  pages[handle] = {
    http_status_no_redirect: noFollow.status,
    redirect_location: noFollow.headers.location ?? null,
    final_url: body.url,
    final_status: body.status,
    sitemap_listed: collectionUrls.has(requested.replace(/\/+$/, '')),
    ...parsePage(body.text, requested),
  };
}

console.log(JSON.stringify({ generated_at: new Date().toISOString(), pages }, null, 2));
