import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('BackupVerifyFreshnessCard contract', () => {
    const target = resolve(
        'resources/js/components/ops/BackupVerifyFreshnessCard.tsx',
    );
    const source = readFileSync(target, 'utf8');
    assert.match(source, /export function BackupVerifyFreshnessCard/);
    assert.match(source, /BACKUP_VERIFIED_FRESH/);
    assert.match(source, /BACKUP_VERIFY_STALE/);
});
