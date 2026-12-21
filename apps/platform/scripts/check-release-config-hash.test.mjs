import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('ReleaseConfigHashCard contract', () => {
    const target = resolve(
        'resources/js/components/release/ReleaseConfigHashCard.tsx',
    );
    const source = readFileSync(target, 'utf8');
    assert.match(source, /export function ReleaseConfigHashCard/);
    assert.match(source, /CONFIG_HASH_LOCKED/);
    assert.match(source, /CONFIG_HASH_MISMATCH/);
});
