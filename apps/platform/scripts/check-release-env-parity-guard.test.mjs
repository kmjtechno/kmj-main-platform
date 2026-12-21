import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('ReleaseEnvParityGuardCard contract', () => {
    const target = resolve(
        'resources/js/components/release/ReleaseEnvParityGuardCard.tsx',
    );
    const source = readFileSync(target, 'utf8');

    assert.match(source, /export function ReleaseEnvParityGuardCard/);
    assert.match(source, /ENV_PARITY_OK/);
    assert.match(source, /ENV_PARITY_DRIFT/);
});
