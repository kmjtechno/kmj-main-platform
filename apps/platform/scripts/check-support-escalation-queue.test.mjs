import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/support/SupportEscalationQueueCard.tsx',
);

void test('support escalation queue enforces unassigned owner alert', () => {
    const src = readFileSync(target, 'utf8');
    assert.match(src, /export function SupportEscalationQueueCard/);
    assert.match(src, /export function hasUnassignedEscalation/);
    assert.match(src, /UNASSIGNED_ESCALATION_ACTIVE/);
    assert.match(src, /Assign Owner/);
});
