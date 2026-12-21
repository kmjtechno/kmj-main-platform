import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('InvoiceSettlementReconCard contract', () => {
    const target = resolve(
        'resources/js/components/billing/InvoiceSettlementReconCard.tsx',
    );
    const source = readFileSync(target, 'utf8');
    assert.match(source, /export function InvoiceSettlementReconCard/);
    assert.match(source, /SETTLEMENT_RECONCILED/);
    assert.match(source, /SETTLEMENT_UNMATCHED/);
});
