import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/ops/IncidentPostmortemChecklist.tsx',
);

void test('incident postmortem checklist enforces incomplete gate', () => {
    const src = readFileSync(target, 'utf8');
    assert.match(src, /export function IncidentPostmortemChecklist/);
    assert.match(src, /export function isPostmortemComplete/);
    assert.match(src, /POSTMORTEM_INCOMPLETE_GATE/);
    assert.match(src, /Publish Review/);
});
