const urls = [
  'https://operationvstudio.com/collections/all?sort_by=best-selling',
  'https://operationvstudio.com/collections/all?page=2',
];
for (const url of urls) {
  const t = await fetch(url, { headers: { 'User-Agent': 'OPV-Phase4E' } }).then((r) => r.text());
  const canon =
    t.match(/rel=["']canonical["'][^>]+href=["']([^"']+)["']/i)?.[1] ??
    t.match(/href=["']([^"']+)["'][^>]+rel=["']canonical["']/i)?.[1];
  console.log(url, '→ canonical', canon);
}
