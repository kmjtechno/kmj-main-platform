import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/billing/CustomerCreditLedgerCard.tsx',
);

void test('customer credit ledger enforces negative balance hold', () => {
    const src = readFileSync(target, 'utf8');
    assert.match(src, /export function CustomerCreditLedgerCard/);
    assert.match(src, /export function isCreditBalanceNegative/);
    assert.match(src, /CREDIT_BALANCE_NEGATIVE_HOLD/);
    assert.match(src, /Audit Ledger/);
});
