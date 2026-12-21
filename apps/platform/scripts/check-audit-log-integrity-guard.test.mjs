import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/security/AuditLogIntegrityGuardCard.tsx',
);
const source = readFileSync(target, 'utf8');

void test('AuditLogIntegrityGuardCard contract', () => {
    assert.match(source, /export function AuditLogIntegrityGuardCard/);
    assert.match(source, /AUDIT_CHAIN_VERIFIED/);
    assert.match(source, /AUDIT_CHAIN_BROKEN/);
});
