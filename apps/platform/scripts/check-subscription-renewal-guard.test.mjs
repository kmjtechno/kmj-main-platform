import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/billing/SubscriptionRenewalGuardCard.tsx',
);

void test('subscription renewal guard enforces unverified alert', () => {
    const src = readFileSync(target, 'utf8');
    assert.match(src, /export function SubscriptionRenewalGuardCard/);
    assert.match(src, /export function isRenewalPaymentReady/);
    assert.match(src, /RENEWAL_PAYMENT_UNVERIFIED/);
    assert.match(src, /Verify Payment/);
});
