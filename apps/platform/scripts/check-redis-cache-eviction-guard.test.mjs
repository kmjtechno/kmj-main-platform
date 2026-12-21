import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('RedisCacheEvictionGuardCard contract', () => {
    const target = resolve(
        'resources/js/components/ops/RedisCacheEvictionGuardCard.tsx',
    );
    const source = readFileSync(target, 'utf8');
    assert.match(source, /export function RedisCacheEvictionGuardCard/);
    assert.match(source, /CACHE_EVICTION_NOMINAL/);
    assert.match(source, /CACHE_EVICTION_SPIKE/);
});
