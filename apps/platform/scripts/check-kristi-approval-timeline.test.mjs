import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import test from 'node:test';

const target = path.resolve(
    import.meta.dirname,
    '../resources/js/components/kristi/KristiApprovalReceiptTimeline.tsx',
);

void test('KristiApprovalReceiptTimeline audit markers', () => {
    const src = fs.readFileSync(target, 'utf8');
    assert.match(src, /export function countVerifiedReceipts/);
    assert.match(src, /export function KristiApprovalReceiptTimeline/);
    assert.match(src, /aria-label="Kristi Approval Receipt Timeline"/);
    assert.match(src, /SHA-Bound Approval Ledger/);
    assert.match(src, /View Receipt/);
    assert.match(src, /min-h-11/);
});
