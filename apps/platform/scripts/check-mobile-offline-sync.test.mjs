import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/kristi/MobileOfflineSyncBanner.tsx',
);

void test('mobile offline sync banner enforces pending queue alert', () => {
    const src = readFileSync(target, 'utf8');
    assert.match(src, /export function MobileOfflineSyncBanner/);
    assert.match(src, /export function hasPendingOfflineQueue/);
    assert.match(src, /OFFLINE_QUEUE_PENDING/);
    assert.match(src, /Sync Now/);
});
