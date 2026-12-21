import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/ops/BackupRetentionWindowCard.tsx',
);
const source = readFileSync(target, 'utf8');

void test('BackupRetentionWindowCard contract', () => {
    assert.match(source, /export function BackupRetentionWindowCard/);
    assert.match(source, /RETENTION_COMPLIANT/);
    assert.match(source, /RETENTION_UNDER_TARGET/);
});
