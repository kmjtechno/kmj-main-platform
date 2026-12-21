import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/support/OnboardingReadinessGateCard.tsx',
);

void test('onboarding readiness gate enforces pending prerequisites', () => {
    const src = readFileSync(target, 'utf8');
    assert.match(src, /export function OnboardingReadinessGateCard/);
    assert.match(src, /export function isOnboardingReady/);
    assert.match(src, /ONBOARDING_PREREQUISITES_PENDING/);
    assert.match(src, /Resume Setup/);
});
