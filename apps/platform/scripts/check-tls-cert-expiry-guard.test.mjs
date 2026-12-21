import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/ops/TlsCertExpiryGuardCard.tsx',
);
const source = readFileSync(target, 'utf8');

void test('TlsCertExpiryGuardCard contract', () => {
    assert.match(source, /export function TlsCertExpiryGuardCard/);
    assert.match(source, /TLS_CERT_HEALTHY/);
    assert.match(source, /TLS_CERT_EXPIRING_SOON/);
});
