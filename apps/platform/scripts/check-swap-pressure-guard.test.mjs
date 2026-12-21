import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('SwapPressureGuardCard contract', () => {
    const target = resolve(
        'resources/js/components/ops/SwapPressureGuardCard.tsx',
    );
    const source = readFileSync(target, 'utf8');

    assert.match(source, /export function SwapPressureGuardCard/);
    assert.match(source, /SWAP_USAGE_LOW/);
    assert.match(source, /SWAP_PRESSURE_HIGH/);
});
