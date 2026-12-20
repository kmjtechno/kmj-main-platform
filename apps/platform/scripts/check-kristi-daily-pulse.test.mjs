import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/kristi/KristiDailyPulseCard.tsx',
);
const source = readFileSync(target, 'utf8');

void test('KristiDailyPulseCard contract', () => {
    assert.match(source, /export function KristiDailyPulseCard/);
    assert.match(source, /DAILY_PULSE_NOMINAL/);
    assert.match(source, /DAILY_PULSE_ATTENTION/);
});
