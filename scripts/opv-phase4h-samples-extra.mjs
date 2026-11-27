const ORIGIN = 'https://operationvstudio.com';
const samples = [
  ['30MM', '/products/30mm-1144-bexm-6-roundnova-ii'],
  ['30MS', '/products/30ms-sis-w00-marical-color-c'],
  ['Pokemon', '/products/pokemon-model-kit-quick-18-sprigatito'],
  ['Kotobukiya', '/products/mirage-c01-gaea'],
  ['MODEROID', '/products/moderoid-sidegr-edelstein-ii-zwei'],
  ['SNAA', '/products/snaa-1100-yr-05-nether-emperor-fa-type-model-kit'],
  ['Tools', '/products/ms-104'],
  ['Preorder', '/products/gundam-double-x-30th-anniversary'],
];

for (const [label, path] of samples) {
  const html = await fetch(ORIGIN + path, { headers: { 'User-Agent': 'OPV-4H' } }).then((r) => r.text());
  const nav = html.match(/<nav[^>]*ovs-pdp-breadcrumb[^>]*>[\s\S]*?<\/nav>/i)?.[0] ?? '';
  const items = [];
  for (const m of nav.matchAll(/<a[^>]+href=["']([^"']+)["'][^>]*>([^<]+)</gi)) {
    items.push(`${m[2].trim()} → ${new URL(m[1], ORIGIN).pathname}`);
  }
  const cur = nav.match(/aria-current=["']page["'][^>]*>([^<]+)/i)?.[1]?.trim();
  if (cur) items.push(cur);
  const pj = await fetch(ORIGIN + path + '.json').then((r) => r.json());
  const tagStr = pj.product?.tags ?? '';
  const tags = tagStr.split(',').map((t) => t.trim()).filter(Boolean);
  const taxTags = tags.filter((t) => /^(mk:|misc:|ts:)/.test(t));
  console.log(
    JSON.stringify({
      label,
      path,
      visible: items.length > 0,
      trail: items,
      jsonld: html.includes('BreadcrumbList'),
      tax_tags: taxTags.slice(0, 15),
    }),
  );
  await new Promise((r) => setTimeout(r, 200));
}
