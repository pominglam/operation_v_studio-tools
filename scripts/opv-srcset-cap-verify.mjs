/**
 * Verify max srcset w descriptor on live pages (read-only).
 * Usage: node scripts/opv-srcset-cap-verify.mjs
 */
import { chromium } from '@playwright/test';

const PAGES = [
  'https://operationvstudio.com/',
  'https://operationvstudio.com/collections/high-grade-hg',
  'https://operationvstudio.com/collections/30-minutes-missions',
  'https://operationvstudio.com/collections/pokemon',
  'https://operationvstudio.com/collections/tools-and-supplies',
  'https://operationvstudio.com/products/hg-1144-gundam-g-self-equiped-with-perfect-pack',
  'https://operationvstudio.com/products/hgbf-1144-lightning-z-gundam',
  'https://operationvstudio.com/products/hgbf-1144-kamiki-burning-gundam',
  'https://operationvstudio.com/products/hgbf-1144-crossbone-gundam-x1-full-cloth-ver-gbf',
];

function maxSrcsetW(srcset) {
  if (!srcset) return 0;
  let max = 0;
  for (const part of srcset.split(',')) {
    const m = part.trim().match(/\s(\d+)w$/);
    if (m) max = Math.max(max, parseInt(m[1], 10));
  }
  return max;
}

async function pageMetrics(page, url) {
  await page.goto(url, { waitUntil: 'domcontentloaded', timeout: 90000 });
  await page.waitForTimeout(3500);
  const data = await page.evaluate(() => {
    const imgs = [...document.querySelectorAll('img')];
    const gallery = imgs.filter((i) => i.closest('.product__media-list, .product__modal-opener'));
    const cards = imgs.filter((i) => i.closest('.card__media'));
    const pick = (list) => {
      const im = list.find((i) => i.srcset) || list[0];
      if (!im) return null;
      return {
        currentSrc: im.currentSrc || im.src,
        srcset: im.getAttribute('srcset') || '',
        alt: im.getAttribute('alt'),
        loading: im.getAttribute('loading'),
      };
    };
    return {
      card: pick(cards),
      gallery: pick(gallery),
      modal: (() => {
        const im = document.querySelector('.product-media-modal img[srcset]');
        return im
          ? {
              currentSrc: im.currentSrc || im.src,
              srcset: im.getAttribute('srcset') || '',
            }
          : null;
      })(),
    };
  });

  const resources = await page.evaluate(() =>
    performance
      .getEntriesByType('resource')
      .filter((e) => /\/cdn\/shop\/files\//.test(e.name) && /\.(png|jpe?g|webp)/i.test(e.name))
      .map((e) => ({ url: e.name.split('?')[0].slice(-40), transferSize: e.transferSize }))
      .sort((a, b) => b.transferSize - a.transferSize)
      .slice(0, 5),
  );

  return {
    url,
    cardMaxW: maxSrcsetW(data.card?.srcset),
    galleryMaxW: maxSrcsetW(data.gallery?.srcset),
    modalMaxW: maxSrcsetW(data.modal?.srcset),
    gallerySrc: data.gallery?.currentSrc?.slice(0, 100),
    modalHasNative: (data.modal?.srcset || '').match(/\s4106w|\s3520w|\s\d{4,}w/g),
    topTransfers: resources,
  };
}

const browser = await chromium.launch({ headless: true });
const page = await browser.newPage({ viewport: { width: 1400, height: 900 } });
const mobile = await browser.newPage({ viewport: { width: 390, height: 844 } });

const desktop = [];
for (const u of PAGES) {
  desktop.push(await pageMetrics(page, u));
}
const mobileHg = await pageMetrics(mobile, PAGES[1]);

await browser.close();
console.log(JSON.stringify({ desktop, mobileHg }, null, 2));
