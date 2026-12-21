import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import test from 'node:test';

const panelPath = path.resolve(
    import.meta.dirname,
    '../resources/js/components/codebridge/EliteControlPanels.tsx',
);

void test('EliteControlPanels enforces accessible tenant and Super Admin controls', () => {
    const source = fs.readFileSync(panelPath, 'utf8');

    assert.match(source, /export function canControlTenant/);
    assert.match(source, /export function EliteControlPanels/);
    assert.match(source, /aria-label="KMJ CodeBridge ELITE Control Panels"/);
    assert.match(source, /aria-label="Super Admin Policy Enforcement"/);
    assert.match(source, /min-h-11/);
    assert.match(source, /Owner Policy Locked/);
    assert.match(source, /Policy Fingerprint:/);
});
