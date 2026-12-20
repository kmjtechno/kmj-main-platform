import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import test from 'node:test';

const target = path.resolve(
    import.meta.dirname,
    '../resources/js/components/kristi/KristiIncidentEscalationBanner.tsx',
);

void test('KristiIncidentEscalationBanner audit markers', () => {
    const src = fs.readFileSync(target, 'utf8');
    assert.match(src, /export function requiresImmediateOwnerAction/);
    assert.match(src, /export function KristiIncidentEscalationBanner/);
    assert.match(src, /aria-label="Kristi Incident Escalation Banner"/);
    assert.match(src, /CRITICAL_OWNER_ACTION_REQUIRED/);
    assert.match(src, /Acknowledge Escalation/);
    assert.match(src, /min-h-11/);
});
