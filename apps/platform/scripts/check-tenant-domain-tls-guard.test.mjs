import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/security/TenantDomainTlsGuardCard.tsx',
);

void test('tenant domain TLS guard enforces expiry alert and renew', () => {
    const src = readFileSync(target, 'utf8');
    assert.match(src, /export function TenantDomainTlsGuardCard/);
    assert.match(src, /export function hasExpiringTlsCert/);
    assert.match(src, /TLS_CERT_EXPIRING_SOON/);
    assert.match(src, /Renew Cert/);
});
