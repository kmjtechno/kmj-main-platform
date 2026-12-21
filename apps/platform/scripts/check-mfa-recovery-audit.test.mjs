import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('MfaRecoveryAuditCard contract', () => {
    const target = resolve(
        'resources/js/components/security/MfaRecoveryAuditCard.tsx',
    );
    const source = readFileSync(target, 'utf8');
    assert.match(source, /export function MfaRecoveryAuditCard/);
    assert.match(source, /MFA_RECOVERY_READY/);
    assert.match(source, /MFA_RECOVERY_INCOMPLETE/);
});
