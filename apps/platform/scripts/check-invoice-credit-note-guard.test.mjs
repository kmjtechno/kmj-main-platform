import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/billing/InvoiceCreditNoteGuardCard.tsx',
);
const source = readFileSync(target, 'utf8');

void test('InvoiceCreditNoteGuardCard contract', () => {
    assert.match(source, /export function InvoiceCreditNoteGuardCard/);
    assert.match(source, /CREDIT_NOTE_VALID/);
    assert.match(source, /CREDIT_NOTE_EXCEEDS_INVOICE/);
});
