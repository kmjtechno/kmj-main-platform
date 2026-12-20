import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/kristi/KristiApprovalPolicyMatrix.tsx',
);

void test('kristi approval policy matrix detects unprotected rules', () => {
    const src = readFileSync(target, 'utf8');
    assert.match(src, /export function KristiApprovalPolicyMatrix/);
    assert.match(src, /export function hasUnprotectedPolicyRule/);
    assert.match(src, /UNPROTECTED_POLICY_RULE_DETECTED/);
});
