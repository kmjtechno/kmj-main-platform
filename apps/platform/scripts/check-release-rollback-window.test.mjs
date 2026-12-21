import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/release/ReleaseRollbackWindowCard.tsx',
);
const source = readFileSync(target, 'utf8');

void test('ReleaseRollbackWindowCard contract', () => {
    assert.match(source, /export function ReleaseRollbackWindowCard/);
    assert.match(source, /ROLLBACK_WINDOW_OPEN/);
    assert.match(source, /ROLLBACK_WINDOW_EXPIRED/);
});
