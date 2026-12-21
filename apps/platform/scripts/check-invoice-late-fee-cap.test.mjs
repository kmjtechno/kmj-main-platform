import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('InvoiceLateFeeCapCard contract', () => {
    const target = resolve(
        'resources/js/components/billing/InvoiceLateFeeCapCard.tsx',
    );
    const source = readFileSync(target, 'utf8');
    assert.match(source, /export function InvoiceLateFeeCapCard/);
    assert.match(source, /LATE_FEE_WITHIN_CAP/);
    assert.match(source, /LATE_FEE_CAPPED/);
});
