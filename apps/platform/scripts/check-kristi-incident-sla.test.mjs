import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('KristiIncidentSlaCard contract', () => {
    const target = resolve(
        'resources/js/components/kristi/KristiIncidentSlaCard.tsx',
    );
    const source = readFileSync(target, 'utf8');
    assert.match(source, /export function KristiIncidentSlaCard/);
    assert.match(source, /INCIDENT_SLA_MET/);
    assert.match(source, /INCIDENT_SLA_BREACH/);
});
