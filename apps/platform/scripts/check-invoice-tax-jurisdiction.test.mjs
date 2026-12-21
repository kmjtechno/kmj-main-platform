import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('InvoiceTaxJurisdictionCard contract', () => {
    const target = resolve(
        'resources/js/components/billing/InvoiceTaxJurisdictionCard.tsx',
    );
    const source = readFileSync(target, 'utf8');
    assert.match(source, /export function InvoiceTaxJurisdictionCard/);
    assert.match(source, /JURISDICTION_MAPPED/);
    assert.match(source, /JURISDICTION_MISSING/);
});
