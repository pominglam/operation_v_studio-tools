import { readFileSync } from 'node:fs';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const json = JSON.parse(
  readFileSync(join(dirname(fileURLToPath(import.meta.url)), '../storage/app/opv-phase5a-product-title-meta-audit.json'), 'utf8'),
);
console.log('segments', json.segment_counts);
console.log('dup groups', json.title_quality.exact_duplicate_title_groups);
