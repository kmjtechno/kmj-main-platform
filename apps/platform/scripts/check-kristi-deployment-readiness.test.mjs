import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/kristi/KristiDeploymentReadinessCard.tsx',
);
const source = readFileSync(target, 'utf8');

void test('KristiDeploymentReadinessCard contract', () => {
    assert.match(source, /export function KristiDeploymentReadinessCard/);
    assert.match(source, /DEPLOY_GATE_READY/);
    assert.match(source, /DEPLOY_GATE_BLOCKED/);
});
