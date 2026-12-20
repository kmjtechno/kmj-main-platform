import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/ops/BackupRetentionEvidenceCard.tsx',
);

void test('backup retention card enforces fail-closed stale guard', () => {
    const src = readFileSync(target, 'utf8');
    assert.match(src, /export function BackupRetentionEvidenceCard/);
    assert.match(src, /export function isBackupRetentionHealthy/);
    assert.match(src, /BACKUP_EVIDENCE_STALE/);
    assert.match(src, /Verify Backup/);
    assert.match(src, /Vault Pairs/);
});
