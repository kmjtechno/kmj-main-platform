import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import test from 'node:test';

const target = path.resolve(
    import.meta.dirname,
    '../resources/js/components/fleet/FleetDeviceGrantMatrix.tsx',
);

void test('FleetDeviceGrantMatrix audit markers', () => {
    const src = fs.readFileSync(target, 'utf8');
    assert.match(src, /export function sumAvailableFleetSlots/);
    assert.match(src, /export function FleetDeviceGrantMatrix/);
    assert.match(src, /aria-label="Fleet Device Grant Matrix"/);
    assert.match(src, /WRITE_GRANTED/);
    assert.match(src, /Inspect Device Grant/);
    assert.match(src, /min-h-11/);
});
