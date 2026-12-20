import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import test from 'node:test';

const target = path.resolve(
    import.meta.dirname,
    '../resources/js/components/kristi/KristiCapabilityCatalogDrawer.tsx',
);

void test('KristiCapabilityCatalogDrawer audit markers', () => {
    const src = fs.readFileSync(target, 'utf8');
    assert.match(src, /export function countPasskeyGatedCapabilities/);
    assert.match(src, /export function KristiCapabilityCatalogDrawer/);
    assert.match(src, /aria-label="Kristi Capability Catalog Drawer"/);
    assert.match(src, /Governed Capability Registry/);
    assert.match(src, /Inspect Policy/);
    assert.match(src, /min-h-11/);
});
