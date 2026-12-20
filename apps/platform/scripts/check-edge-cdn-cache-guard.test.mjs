import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/ops/EdgeCdnCacheGuardCard.tsx',
);
const source = readFileSync(target, 'utf8');

void test('EdgeCdnCacheGuardCard contract', () => {
    assert.match(source, /export function EdgeCdnCacheGuardCard/);
    assert.match(source, /EDGE_CACHE_HEALTHY/);
    assert.match(source, /EDGE_CACHE_DEGRADED/);
});
