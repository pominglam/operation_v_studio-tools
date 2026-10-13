'use strict';

const assert = require('node:assert/strict');

const {
  mergePlamodImageUrlLists,
  extractImageUrlsFromHtml,
  toFullSizePlamodImageUrl,
} = require('../src/plamod');

assert.deepEqual(
  mergePlamodImageUrlLists(
    ['https://images.plamod.com/a.jpg', 'https://images.plamod.com/b.jpg'],
    ['https://images.plamod.com/b.jpg?w=200'],
    extractImageUrlsFromHtml('<img src="https://images.plamod.com/c.jpg" />'),
  ),
  [
    'https://images.plamod.com/a.jpg',
    'https://images.plamod.com/b.jpg',
    'https://images.plamod.com/c.jpg',
  ],
);

assert.equal(
  toFullSizePlamodImageUrl(
    'https://images.plamod.com/folder/abc-S.png',
  ),
  'https://images.plamod.com/folder/abc.png',
);

assert.deepEqual(
  mergePlamodImageUrlLists([
    'https://images.plamod.com/folder/abc.png',
    'https://images.plamod.com/folder/abc-S.png',
  ]),
  ['https://images.plamod.com/folder/abc.png'],
);

console.log('plamod-pdp-image-urls.test.js ok');
