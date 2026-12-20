import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('KristiMilestoneBurnCard contract', () => {
    const target = resolve(
        'resources/js/components/kristi/KristiMilestoneBurnCard.tsx',
    );
    const source = readFileSync(target, 'utf8');
    assert.match(source, /export function KristiMilestoneBurnCard/);
    assert.match(source, /BURN_RATE_ON_PACE/);
    assert.match(source, /BURN_RATE_SLIPPING/);
});
