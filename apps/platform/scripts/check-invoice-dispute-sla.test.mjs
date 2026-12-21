import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('InvoiceDisputeSlaCard contract', () => {
    const target = resolve(
        'resources/js/components/billing/InvoiceDisputeSlaCard.tsx',
    );
    const source = readFileSync(target, 'utf8');
    assert.match(source, /export function InvoiceDisputeSlaCard/);
    assert.match(source, /DISPUTE_SLA_HEALTHY/);
    assert.match(source, /DISPUTE_SLA_AT_RISK/);
});
