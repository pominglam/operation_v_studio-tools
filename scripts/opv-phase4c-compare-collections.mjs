const ORIGIN = 'https://operationvstudio.com';

async function allProductIds(handle) {
  const ids = [];
  let page = 1;
  for (;;) {
    const url = `${ORIGIN}/collections/${handle}/products.json?limit=250&page=${page}`;
    const res = await fetch(url, { headers: { 'User-Agent': 'OPV-Phase4C' } });
    if (!res.ok) break;
    const data = await res.json();
    const products = data.products ?? [];
    if (products.length === 0) break;
    for (const p of products) {
      ids.push(p.id);
    }
    if (products.length < 250) break;
    page += 1;
    await new Promise((r) => setTimeout(r, 200));
  }
  return ids;
}

function stats(ids, productsSample) {
  const inStock = productsSample.filter((p) => p.variants?.some((v) => v.available)).length;
  return { total: ids.length, in_stock_on_page: inStock };
}

async function firstPage(handle) {
  const url = `${ORIGIN}/collections/${handle}/products.json?limit=250`;
  const res = await fetch(url, { headers: { 'User-Agent': 'OPV-Phase4C' } });
  const data = await res.json();
  return data.products ?? [];
}

const pairs = [
  ['gunpla', 'model-kits'],
  ['30mm-armored-core', '30-minutes-armored-core'],
  ['30mm-armored-core', '30-minutes-missions'],
];

const idsByHandle = {};
for (const h of new Set(pairs.flat())) {
  idsByHandle[h] = await allProductIds(h);
  await new Promise((r) => setTimeout(r, 300));
}

const comparisons = [];
for (const [a, b] of pairs) {
  const setA = new Set(idsByHandle[a]);
  const setB = new Set(idsByHandle[b]);
  let inter = 0;
  for (const id of setA) if (setB.has(id)) inter += 1;
  comparisons.push({
    a,
    b,
    count_a: setA.size,
    count_b: setB.size,
    intersection: inter,
    a_subset_of_b: [...setA].every((id) => setB.has(id)),
    b_subset_of_a: [...setB].every((id) => setA.has(id)),
    symmetric_diff: setA.size + setB.size - 2 * inter,
  });
}

const stock = {};
for (const h of Object.keys(idsByHandle)) {
  const products = await firstPage(h);
  const allIds = idsByHandle[h];
  let inStock = 0;
  let page = 1;
  for (;;) {
    const url = `${ORIGIN}/collections/${h}/products.json?limit=250&page=${page}`;
    const res = await fetch(url);
    const data = await res.json();
    const products = data.products ?? [];
    if (products.length === 0) break;
    for (const p of products) {
      if (p.variants?.some((v) => v.available)) inStock += 1;
    }
    if (products.length < 250) break;
    page += 1;
    await new Promise((r) => setTimeout(r, 150));
  }
  stock[h] = { products: allIds.length, in_stock: inStock };
}

console.log(JSON.stringify({ comparisons, stock }, null, 2));
