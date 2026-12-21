import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('ReleaseFlagDriftCard contract', () => {
    const target = resolve(
        'resources/js/components/release/ReleaseFlagDriftCard.tsx',
    );
    const source = readFileSync(target, 'utf8');

    assert.match(source, /export function ReleaseFlagDriftCard/);
    assert.match(source, /FLAGS_IN_SYNC/);
    assert.match(source, /FLAGS_DRIFTED/);
});
