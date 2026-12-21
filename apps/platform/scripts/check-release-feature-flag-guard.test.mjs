import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('ReleaseFeatureFlagGuardCard contract', () => {
    const target = resolve(
        'resources/js/components/release/ReleaseFeatureFlagGuardCard.tsx',
    );
    const source = readFileSync(target, 'utf8');
    assert.match(source, /export function ReleaseFeatureFlagGuardCard/);
    assert.match(source, /FLAGS_VERIFIED/);
    assert.match(source, /FLAGS_UNVERIFIED/);
});
