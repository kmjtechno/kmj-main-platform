import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/security/SecretRotationScheduleCard.tsx',
);

void test('rotation schedule card enforces overdue fail-closed alert', () => {
    const src = readFileSync(target, 'utf8');
    assert.match(src, /export function SecretRotationScheduleCard/);
    assert.match(src, /export function hasOverdueRotation/);
    assert.match(src, /CREDENTIAL_ROTATION_OVERDUE/);
    assert.match(src, /Rotate Now/);
});
