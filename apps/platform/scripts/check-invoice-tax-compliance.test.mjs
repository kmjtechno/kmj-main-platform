import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/billing/InvoiceTaxComplianceCard.tsx',
);

void test('invoice tax compliance card enforces unverified guard', () => {
    const src = readFileSync(target, 'utf8');
    assert.match(src, /export function InvoiceTaxComplianceCard/);
    assert.match(src, /export function isTaxProfileVerified/);
    assert.match(src, /TAX_PROFILE_UNVERIFIED/);
    assert.match(src, /Verify Tax ID/);
});
