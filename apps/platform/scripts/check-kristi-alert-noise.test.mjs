import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('KristiAlertNoiseCard contract', () => {
    const target = resolve(
        'resources/js/components/kristi/KristiAlertNoiseCard.tsx',
    );
    const source = readFileSync(target, 'utf8');

    assert.match(source, /export function KristiAlertNoiseCard/);
    assert.match(source, /ALERT_NOISE_LOW/);
    assert.match(source, /ALERT_NOISE_HIGH/);
});
