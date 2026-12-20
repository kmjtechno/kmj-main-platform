import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/security/OwnerMfaEnrollmentGuard.tsx',
);
const source = readFileSync(target, 'utf8');

void test('OwnerMfaEnrollmentGuard contract', () => {
    assert.match(source, /export function OwnerMfaEnrollmentGuard/);
    assert.match(source, /OWNER_MFA_VERIFIED/);
    assert.match(source, /OWNER_MFA_REQUIRED/);
});
