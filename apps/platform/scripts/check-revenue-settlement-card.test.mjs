import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import test from 'node:test';

const target = path.resolve(
    import.meta.dirname,
    '../resources/js/components/billing/RevenueSettlementReconciliationCard.tsx',
);

void test('RevenueSettlementReconciliationCard audit markers', () => {
    const src = fs.readFileSync(target, 'utf8');
    assert.match(src, /export function calculateNetSettlementInr/);
    assert.match(src, /export function RevenueSettlementReconciliationCard/);
    assert.match(src, /aria-label="Revenue Settlement Reconciliation"/);
    assert.match(src, /REFUND_LEDGER_CORRUPT_BLOCKED/);
    assert.match(src, /Export Audit Receipt/);
    assert.match(src, /min-h-11/);
});
