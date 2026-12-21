import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('JwtRotationWindowCard contract', () => {
    const target = resolve(
        'resources/js/components/security/JwtRotationWindowCard.tsx',
    );
    const source = readFileSync(target, 'utf8');
    assert.match(source, /export function JwtRotationWindowCard/);
    assert.match(source, /ROTATION_WINDOW_HEALTHY/);
    assert.match(source, /ROTATION_OVERDUE/);
});
