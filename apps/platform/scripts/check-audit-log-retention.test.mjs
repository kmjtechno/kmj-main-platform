import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('AuditLogRetentionCard contract', () => {
    const target = resolve(
        'resources/js/components/security/AuditLogRetentionCard.tsx',
    );
    const source = readFileSync(target, 'utf8');
    assert.match(source, /export function AuditLogRetentionCard/);
    assert.match(source, /RETENTION_COMPLIANT/);
    assert.match(source, /RETENTION_SHORTFALL/);
});
