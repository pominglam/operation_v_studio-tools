const coll = 'https://operationvstudio.com/collections/30-minutes-armored-core';
const res = await fetch(coll);
const html = await res.text();
const canonical = html.match(/rel="canonical" href="([^"]+)"/i)?.[1];
const robots = html.match(/name="robots" content="([^"]+)"/i)?.[1];
const pj = await fetch(`${coll}/products.json?limit=250`).then((r) => r.json());
const home = await fetch('https://operationvstudio.com/').then((r) => r.text());
const acIdx = home.indexOf('>Armored Core<');
let currentHref = null;
if (acIdx > -1) {
  const slice = home.slice(Math.max(0, acIdx - 200), acIdx);
  currentHref = slice.match(/href="([^"]+)"/g)?.at(-1)?.replace(/^href="/, '').replace(/"$/, '');
}
console.log(
  JSON.stringify({
    collection: { status: res.status, product_count: pj.products?.length, canonical, robots: robots ?? 'none' },
    live_nav_armored_core_href: currentHref,
  }),
);
