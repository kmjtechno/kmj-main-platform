import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/ops/PostgresUpgradeReadinessCard.tsx',
);

void test('postgres upgrade readiness card enforces backup gate', () => {
    const src = readFileSync(target, 'utf8');
    assert.match(src, /export function PostgresUpgradeReadinessCard/);
    assert.match(src, /export function isPostgresUpgradeReady/);
    assert.match(src, /PG_UPGRADE_BACKUP_UNVERIFIED/);
    assert.match(src, /Run Rehearsal/);
});
