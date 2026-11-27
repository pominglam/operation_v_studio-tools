const handles = ['hg-1144-gundam-barbatos', 'ms-104', '30mm-1144-bexm-6-roundnova-ii'];
for (const h of handles) {
  const html = await fetch(`https://operationvstudio.com/products/${h}`).then((r) => r.text());
  const title = html.match(/<title>([^<]+)<\/title>/i)?.[1];
  const meta = html.match(/<meta name="description" content="([^"]*)"/i)?.[1];
  console.log(JSON.stringify({ handle: h, title, meta_len: meta?.length ?? 0, meta_preview: meta?.slice(0, 120) }));
}
