import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/kristi/KristiRevenueMilestoneCard.tsx',
);
const source = readFileSync(target, 'utf8');

void test('KristiRevenueMilestoneCard contract', () => {
    assert.match(source, /export function KristiRevenueMilestoneCard/);
    assert.match(source, /MILESTONE_ON_TRACK/);
    assert.match(source, /MILESTONE_BEHIND/);
});
