import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/kristi/KristiIncidentDigestCard.tsx',
);
const source = readFileSync(target, 'utf8');

void test('KristiIncidentDigestCard contract', () => {
    assert.match(source, /export function KristiIncidentDigestCard/);
    assert.match(source, /ACTIVE_INCIDENTS_OPEN/);
    assert.match(source, /INCIDENTS_CLEAR/);
});
