import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import test from 'node:test';

const target = path.resolve(
    import.meta.dirname,
    '../resources/js/components/kristi/KristiRiskTierAuditPanel.tsx',
);

void test('KristiRiskTierAuditPanel enforces ADR-005 risk-tier audit markers', () => {
    const src = fs.readFileSync(target, 'utf8');
    assert.match(src, /export function isTierBlockedFromAutoRun/);
    assert.match(src, /export function KristiRiskTierAuditPanel/);
    assert.match(
        src,
        /aria-label="Kristi Governed Kernel Risk Tier Audit"/,
    );
    assert.match(src, /ADR-005 Governed Layer/);
    assert.match(src, /Approve with Passkey/);
    assert.match(src, /min-h-11/);
});
