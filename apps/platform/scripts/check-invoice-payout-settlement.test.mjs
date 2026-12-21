import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/billing/InvoicePayoutSettlementCard.tsx',
);
const source = readFileSync(target, 'utf8');

void test('InvoicePayoutSettlementCard contract', () => {
    assert.match(source, /export function InvoicePayoutSettlementCard/);
    assert.match(source, /PAYOUT_SETTLED/);
    assert.match(source, /PAYOUT_PENDING/);
});
