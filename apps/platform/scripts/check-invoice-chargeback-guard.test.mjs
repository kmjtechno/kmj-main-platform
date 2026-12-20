import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('InvoiceChargebackGuardCard contract', () => {
    const target = resolve(
        'resources/js/components/billing/InvoiceChargebackGuardCard.tsx',
    );
    const source = readFileSync(target, 'utf8');
    assert.match(source, /export function InvoiceChargebackGuardCard/);
    assert.match(source, /CHARGEBACK_RATE_SAFE/);
    assert.match(source, /CHARGEBACK_RATE_HIGH/);
});
