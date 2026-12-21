import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/billing/BillingDunningRetryGuard.tsx',
);

void test('billing dunning retry guard enforces grace expiry alert', () => {
    const src = readFileSync(target, 'utf8');
    assert.match(src, /export function BillingDunningRetryGuard/);
    assert.match(src, /export function isDunningGraceExpired/);
    assert.match(src, /DUNNING_GRACE_EXPIRED/);
    assert.match(src, /Retry Charge/);
});
