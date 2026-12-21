import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('NtpClockSkewGuardCard contract', () => {
    const target = resolve(
        'resources/js/components/ops/NtpClockSkewGuardCard.tsx',
    );
    const source = readFileSync(target, 'utf8');

    assert.match(source, /export function NtpClockSkewGuardCard/);
    assert.match(source, /CLOCK_SKEW_OK/);
    assert.match(source, /CLOCK_SKEW_HIGH/);
});
