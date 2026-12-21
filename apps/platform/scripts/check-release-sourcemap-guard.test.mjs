import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('ReleaseSourcemapGuardCard contract', () => {
    const target = resolve(
        'resources/js/components/release/ReleaseSourcemapGuardCard.tsx',
    );
    const source = readFileSync(target, 'utf8');

    assert.match(source, /export function ReleaseSourcemapGuardCard/);
    assert.match(source, /SOURCEMAPS_PRIVATE/);
    assert.match(source, /SOURCEMAPS_EXPOSED/);
});
