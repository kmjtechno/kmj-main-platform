import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('HstsPreloadGuardCard contract', () => {
    const target = resolve(
        'resources/js/components/security/HstsPreloadGuardCard.tsx',
    );
    const source = readFileSync(target, 'utf8');

    assert.match(source, /export function HstsPreloadGuardCard/);
    assert.match(source, /HSTS_PRELOAD_ACTIVE/);
    assert.match(source, /HSTS_PRELOAD_MISSING/);
});
