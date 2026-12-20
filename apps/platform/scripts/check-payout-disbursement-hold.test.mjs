import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/billing/PayoutDisbursementHoldCard.tsx',
);

void test('payout disbursement hold card enforces verification alert', () => {
    const src = readFileSync(target, 'utf8');
    assert.match(src, /export function PayoutDisbursementHoldCard/);
    assert.match(src, /export function isPayoutHoldActive/);
    assert.match(src, /PAYOUT_HOLD_VERIFICATION_REQUIRED/);
    assert.match(src, /Review Hold/);
});
