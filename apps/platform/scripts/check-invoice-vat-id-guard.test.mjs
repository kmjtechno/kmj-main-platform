import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('InvoiceVatIdGuardCard contract', () => {
    const target = resolve(
        'resources/js/components/billing/InvoiceVatIdGuardCard.tsx',
    );
    const source = readFileSync(target, 'utf8');

    assert.match(source, /export function InvoiceVatIdGuardCard/);
    assert.match(source, /VAT_ID_VERIFIED/);
    assert.match(source, /VAT_ID_UNVERIFIED/);
});
