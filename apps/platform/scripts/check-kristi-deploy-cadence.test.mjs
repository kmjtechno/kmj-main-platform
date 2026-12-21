import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('KristiDeployCadenceCard contract', () => {
    const target = resolve(
        'resources/js/components/kristi/KristiDeployCadenceCard.tsx',
    );
    const source = readFileSync(target, 'utf8');
    assert.match(source, /export function KristiDeployCadenceCard/);
    assert.match(source, /CADENCE_ON_TARGET/);
    assert.match(source, /CADENCE_BELOW_TARGET/);
});
