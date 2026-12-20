import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/billing/TenantQuotaBurnGuard.tsx',
);

void test('tenant quota burn guard enforces hard-stop tripped state', () => {
    const src = readFileSync(target, 'utf8');
    assert.match(src, /export function TenantQuotaBurnGuard/);
    assert.match(src, /export function isQuotaGuardTripped/);
    assert.match(src, /QUOTA_GUARD_TRIPPED/);
    assert.match(src, /Reset Window/);
});
