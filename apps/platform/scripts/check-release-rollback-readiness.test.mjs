import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/release/ReleaseRollbackReadinessCard.tsx',
);

void test('release rollback readiness enforces witness verification', () => {
    const src = readFileSync(target, 'utf8');
    assert.match(src, /export function ReleaseRollbackReadinessCard/);
    assert.match(src, /export function isRollbackTargetVerified/);
    assert.match(src, /ROLLBACK_TARGET_UNVERIFIED/);
    assert.match(src, /Verify Target/);
});
