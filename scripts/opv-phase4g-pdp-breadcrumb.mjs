const ORIGIN = 'https://operationvstudio.com';
const urls = [
  `${ORIGIN}/products/rg-1144-wing-gundam-zero`,
  `${ORIGIN}/products/mg-1100-gundam-barbatos-lupus`,
  `${ORIGIN}/products/30mm-1-144-portanova-dark-gray`,
  `${ORIGIN}/products/pokemon-plamo-collection-quick-ball`,
  `${ORIGIN}/products/bandai-entry-grade-nipper`,
];

for (const url of urls) {
  const html = await fetch(url, { headers: { 'User-Agent': 'OPV-4G-PDP' } }).then((r) => r.text());
  const navBreadcrumbs = html.match(/<nav[^>]*aria-label=["']Breadcrumb["'][^>]*>[\s\S]*?<\/nav>/gi) ?? [];
  const ovsBreadcrumb = html.includes('ovs-ts-breadcrumb');
  const productMain = html.includes('product__info-container');
  const jsonLd = html.includes('BreadcrumbList');
  const productAreaLinks = [];
  const mainMatch = html.match(/<product-info[\s\S]*?<\/product-info>/i)?.[0] ?? html.slice(0, 80000);
  for (const m of mainMatch.matchAll(/href=["'](\/collections\/[^"']+)["']/gi)) {
    productAreaLinks.push(m[1]);
  }
  console.log(
    JSON.stringify({
      url,
      visible_breadcrumb_nav_count: navBreadcrumbs.length,
      ovs_ts_breadcrumb_in_main: ovsBreadcrumb && productMain,
      jsonld_breadcrumb: jsonLd,
      collection_hrefs_in_product_info: [...new Set(productAreaLinks)],
    }),
  );
  await new Promise((r) => setTimeout(r, 200));
}
