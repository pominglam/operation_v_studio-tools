const ORIGIN = 'https://operationvstudio.com';

const samples = [
  { label: 'HG', path: '/products/hg-1144-gundam-barbatos' },
  { label: 'RG', path: '/products/rg-1144-wing-gundam-zero' },
  { label: 'MG', path: '/products/mg-1100-gundam-barbatos-lupus' },
  { label: '30MM', path: '/products/30mm-1-144-portanova-dark-gray' },
  { label: '30MS', path: '/products/30ms-body-01-color-a' },
  { label: 'Pokemon', path: '/products/pokemon-plamo-collection-quick-ball' },
  { label: 'Kotobukiya', path: '/products/hexa-gear-bulkarm-gladiator' },
  { label: 'MODEROID', path: '/products/moderoid-gunbuster' },
  { label: 'SNAA', path: '/products/snaa-1-144-gundam-astray-red-frame' },
  { label: 'Tools', path: '/products/bandai-entry-grade-nipper' },
  { label: 'Preorder', path: '/products/mg-1100-gundam-barbatos-lupus' },
];

function parseVisibleBreadcrumb(html) {
  const nav =
    html.match(/<nav[^>]*ovs-pdp-breadcrumb[^>]*>[\s\S]*?<\/nav>/i)?.[0] ??
    html.match(/<nav[^>]*aria-label=["']Breadcrumb["'][^>]*>[\s\S]*?<\/nav>/i)?.[0];
  if (!nav) return { present: false, items: [] };
  const items = [];
  for (const m of nav.matchAll(/<a[^>]+href=["']([^"']+)["'][^>]*>([^<]+)</gi)) {
    items.push({ href: m[1], name: m[2].trim() });
  }
  const current = nav.match(/aria-current=["']page["'][^>]*>([^<]+)</i)?.[1]?.trim();
  if (current) items.push({ href: null, name: current });
  return { present: true, items };
}

function parseJsonLdBreadcrumb(html) {
  const blocks = [...html.matchAll(/<script type="application\/ld\+json">([\s\S]*?)<\/script>/gi)];
  for (const b of blocks) {
    try {
      const data = JSON.parse(b[1].trim());
      const list = Array.isArray(data)
        ? data.find((x) => x['@type'] === 'BreadcrumbList')
        : data['@type'] === 'BreadcrumbList'
          ? data
          : null;
      if (!list?.itemListElement) continue;
      const items = list.itemListElement.map((el) => ({
        name: el.name,
        item: el.item ?? null,
      }));
      return { present: true, items };
    } catch {
      /* skip */
    }
  }
  return { present: false, items: [] };
}

function normalizePath(href) {
  if (!href) return null;
  try {
    const u = new URL(href, ORIGIN);
    return u.pathname.replace(/\/$/, '');
  } catch {
    return href;
  }
}

function compare(visible, jsonld) {
  if (!visible.present && !jsonld.present) return { pass: true, note: 'both omitted' };
  if (visible.present !== jsonld.present) return { pass: false, note: 'presence mismatch' };
  const vNames = visible.items.map((i) => i.name);
  const jNames = jsonld.items.map((i) => i.name);
  if (JSON.stringify(vNames) !== JSON.stringify(jNames)) {
    return { pass: false, note: 'name mismatch', vNames, jNames };
  }
  for (let i = 0; i < visible.items.length; i++) {
    const v = visible.items[i];
    const j = jsonld.items[i];
    if (v.href && j.item) {
      if (normalizePath(v.href) !== normalizePath(j.item)) {
        return { pass: false, note: 'href mismatch', index: i, v: v.href, j: j.item };
      }
    }
  }
  return { pass: true };
}

for (const s of samples) {
  const url = ORIGIN + s.path;
  const res = await fetch(url, { headers: { 'User-Agent': 'OPV-4H-PDP' } });
  const body = await res.text();
  const httpStatus = res.status;
  const visible = parseVisibleBreadcrumb(body);
  const jsonld = parseJsonLdBreadcrumb(body);
  const consistency = compare(visible, jsonld);
  const productLd = body.includes('"@type":"Product"') || body.includes('"@type": "Product"');
  const breadcrumbInInfo = body.includes('ovs-pdp-breadcrumb');
  console.log(
    JSON.stringify({
      label: s.label,
      url,
      http: httpStatus,
      visible_breadcrumb: visible.present,
      jsonld_breadcrumb: jsonld.present,
      visible_trail: visible.items.map((i) => i.name).join(' › '),
      jsonld_trail: jsonld.items.map((i) => i.name).join(' › '),
      collection_links_in_breadcrumb: visible.items.filter((i) => i.href?.includes('/collections/')).map((i) => normalizePath(i.href)),
      visible_jsonld_match: consistency.pass,
      consistency_note: consistency.note,
      product_jsonld_present: productLd,
      ovs_pdp_breadcrumb_marker: breadcrumbInInfo,
    }),
  );
  await new Promise((r) => setTimeout(r, 250));
}
