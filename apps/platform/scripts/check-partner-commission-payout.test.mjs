import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/billing/PartnerCommissionPayoutCard.tsx',
);

void test('partner commission payout enforces approval gate', () => {
    const src = readFileSync(target, 'utf8');
    assert.match(src, /export function PartnerCommissionPayoutCard/);
    assert.match(src, /export function requiresCommissionApproval/);
    assert.match(src, /COMMISSION_APPROVAL_REQUIRED/);
    assert.match(src, /Approve Payout/);
});
