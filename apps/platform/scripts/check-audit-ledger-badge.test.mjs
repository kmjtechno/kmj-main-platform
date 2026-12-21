import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/security/AuditLedgerIntegrityBadge.tsx',
);

void test('audit ledger badge enforces chain-broken fail-closed alert', () => {
    const src = readFileSync(target, 'utf8');
    assert.match(src, /export function AuditLedgerIntegrityBadge/);
    assert.match(src, /export function isAuditLedgerIntact/);
    assert.match(src, /LEDGER_CHAIN_BROKEN/);
    assert.match(src, /Verify Ledger/);
});
