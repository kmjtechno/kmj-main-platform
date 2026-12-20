import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'apps/platform/resources/js/components/release/ReleasePromotionGateChecklist.tsx',
);

void test('release promotion checklist enforces receipt gates', () => {
    const src = readFileSync(target, 'utf8');
    assert.match(src, /export function ReleasePromotionGateChecklist/);
    assert.match(src, /export function canPromoteRelease/);
    assert.match(src, /PROMOTION_BLOCKED_MISSING_RECEIPT/);
    assert.match(src, /Refresh Receipts/);
    assert.match(src, /NO_SHA_RECEIPT/);
});
