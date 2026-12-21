import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('CronLockStaleGuardCard contract', () => {
    const target = resolve(
        'resources/js/components/ops/CronLockStaleGuardCard.tsx',
    );
    const source = readFileSync(target, 'utf8');
    assert.match(source, /export function CronLockStaleGuardCard/);
    assert.match(source, /CRON_LOCK_FRESH/);
    assert.match(source, /CRON_LOCK_STALE/);
});
