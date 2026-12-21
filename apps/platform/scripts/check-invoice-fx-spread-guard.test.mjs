import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('InvoiceFxSpreadGuardCard contract', () => {
    const target = resolve(
        'resources/js/components/billing/InvoiceFxSpreadGuardCard.tsx',
    );
    const source = readFileSync(target, 'utf8');

    assert.match(source, /export function InvoiceFxSpreadGuardCard/);
    assert.match(source, /FX_SPREAD_NOMINAL/);
    assert.match(source, /FX_SPREAD_WIDE/);
});
