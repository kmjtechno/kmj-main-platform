import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('InvoiceTaxExemptionCard contract', () => {
    const target = resolve(
        'resources/js/components/billing/InvoiceTaxExemptionCard.tsx',
    );
    const source = readFileSync(target, 'utf8');
    assert.match(source, /export function InvoiceTaxExemptionCard/);
    assert.match(source, /TAX_EXEMPTION_VERIFIED/);
    assert.match(source, /TAX_EXEMPTION_PENDING/);
});
