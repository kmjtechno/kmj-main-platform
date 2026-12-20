import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('ReleaseAssetIntegrityCard contract', () => {
    const target = resolve(
        'resources/js/components/release/ReleaseAssetIntegrityCard.tsx',
    );
    const source = readFileSync(target, 'utf8');
    assert.match(source, /export function ReleaseAssetIntegrityCard/);
    assert.match(source, /ASSET_INTEGRITY_PASS/);
    assert.match(source, /ASSET_INTEGRITY_MISMATCH/);
});
