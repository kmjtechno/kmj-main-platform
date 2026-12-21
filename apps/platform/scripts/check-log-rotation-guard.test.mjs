import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('LogRotationGuardCard contract', () => {
    const target = resolve(
        'resources/js/components/ops/LogRotationGuardCard.tsx',
    );
    const source = readFileSync(target, 'utf8');
    assert.match(source, /export function LogRotationGuardCard/);
    assert.match(source, /LOG_ROTATION_ACTIVE/);
    assert.match(source, /LOG_ROTATION_STALLED/);
});
