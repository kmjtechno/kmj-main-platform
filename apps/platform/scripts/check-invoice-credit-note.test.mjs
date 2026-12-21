import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('InvoiceCreditNoteCard contract', () => {
    const target = resolve(
        'resources/js/components/billing/InvoiceCreditNoteCard.tsx',
    );
    const source = readFileSync(target, 'utf8');

    assert.match(source, /export function InvoiceCreditNoteCard/);
    assert.match(source, /CREDIT_NOTES_BALANCED/);
    assert.match(source, /CREDIT_NOTE_MISMATCH/);
});
