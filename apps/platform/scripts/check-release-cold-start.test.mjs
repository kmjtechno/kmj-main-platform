import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('ReleaseColdStartCard contract', () => {
    const target = resolve(
        'resources/js/components/release/ReleaseColdStartCard.tsx',
    );
    const source = readFileSync(target, 'utf8');
    assert.match(source, /export function ReleaseColdStartCard/);
    assert.match(source, /COLD_START_FAST/);
    assert.match(source, /COLD_START_SLOW/);
});
