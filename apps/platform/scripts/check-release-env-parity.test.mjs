import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('ReleaseEnvParityCard contract', () => {
    const target = resolve(
        'resources/js/components/release/ReleaseEnvParityCard.tsx',
    );
    const source = readFileSync(target, 'utf8');
    assert.match(source, /export function ReleaseEnvParityCard/);
    assert.match(source, /ENV_PARITY_VERIFIED/);
    assert.match(source, /ENV_PARITY_DRIFT/);
});
