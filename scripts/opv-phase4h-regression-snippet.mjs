const url = 'https://operationvstudio.com/products/hg-1144-gundam-barbatos';
const html = await fetch(url).then((r) => r.text());
const scripts = [...html.matchAll(/<script type="application\/ld\+json">([\s\S]*?)<\/script>/gi)].map((m) => m[1]);
const types = [];
for (const s of scripts) {
  try {
    const d = JSON.parse(s.trim());
    if (Array.isArray(d)) d.forEach((x) => types.push(x['@type']));
    else types.push(d['@type']);
  } catch {
    types.push('parse_error');
  }
}
const prodBlock = scripts.find((s) => s.includes('"@type":"Product"') || s.includes('"@type": "Product"'));
console.log(
  JSON.stringify({
    ld_types: types,
    breadcrumb_scripts: scripts.filter((s) => s.includes('BreadcrumbList')).length,
    product_scripts: scripts.filter((s) => s.includes('"Product"')).length,
    has_brand: prodBlock?.includes('brand') ?? false,
    has_offers: prodBlock?.includes('offers') ?? false,
    has_gtin: /gtin/i.test(prodBlock ?? ''),
    canonical: html.match(/rel="canonical" href="([^"]+)"/)?.[1],
  }),
);
for (const p of ['/collections/model-kits', '/collections/high-grade-hg', '/collections/tools-and-supplies']) {
  const st = await fetch(`https://operationvstudio.com${p}`).then((r) => r.status);
  console.log(p, st);
}
