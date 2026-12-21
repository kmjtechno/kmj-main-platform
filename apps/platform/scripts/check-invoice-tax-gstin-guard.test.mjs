import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/billing/InvoiceTaxGstinGuardCard.tsx',
);
const source = readFileSync(target, 'utf8');

void test('InvoiceTaxGstinGuardCard contract', () => {
    assert.match(source, /export function InvoiceTaxGstinGuardCard/);
    assert.match(source, /GSTIN_TAX_VERIFIED/);
    assert.match(source, /GSTIN_TAX_PENDING/);
});
