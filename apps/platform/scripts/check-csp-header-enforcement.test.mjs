import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/security/CspHeaderEnforcementCard.tsx',
);
const source = readFileSync(target, 'utf8');

void test('CspHeaderEnforcementCard contract', () => {
    assert.match(source, /export function CspHeaderEnforcementCard/);
    assert.match(source, /CSP_POLICY_ENFORCED/);
    assert.match(source, /CSP_POLICY_REPORT_ONLY/);
});
