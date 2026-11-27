'use strict';

const assert = require('node:assert/strict');
const {
  deriveWatchStockState,
  parseAvailableStockQuantityFromPdpText,
} = require('../src/plamod');

assert.equal(
  deriveWatchStockState({
    price_stock: '56.08',
    quantity_stock: '0',
    stock_status_text: 'out_of_stock',
    price_preorder: '54.43',
  }),
  'out_of_stock',
);

assert.equal(
  deriveWatchStockState({
    price_stock: '56.08',
    quantity_stock: '8',
    stock_status_text: 'out_of_stock',
  }),
  'out_of_stock',
);

assert.equal(
  deriveWatchStockState({
    price_stock: '56.08',
    quantity_stock: '4',
  }),
  'in_stock',
);

assert.equal(
  deriveWatchStockState({
    price_stock: '56.08',
    price_preorder: '54.43',
  }),
  'preorder_only',
);

assert.equal(parseAvailableStockQuantityFromPdpText('Pricing & Inventory 0 available Stock Price $56.08'), '0');
assert.equal(parseAvailableStockQuantityFromPdpText('Available Stock 12 In Stock'), '12');

console.log('watch-stock-state.test.js ok');
