import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/kristi/KristiSprintVelocityCard.tsx',
);
const source = readFileSync(target, 'utf8');

void test('KristiSprintVelocityCard contract', () => {
    assert.match(source, /export function KristiSprintVelocityCard/);
    assert.match(source, /VELOCITY_ON_TARGET/);
    assert.match(source, /VELOCITY_BELOW_TARGET/);
});
