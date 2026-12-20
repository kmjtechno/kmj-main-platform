import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/billing/InvoiceRefundCapGuardCard.tsx',
);
const source = readFileSync(target, 'utf8');

void test('InvoiceRefundCapGuardCard contract', () => {
    assert.match(source, /export function InvoiceRefundCapGuardCard/);
    assert.match(source, /REFUND_WITHIN_CAP/);
    assert.match(source, /REFUND_OVER_CAP/);
});
