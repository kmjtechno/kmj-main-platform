import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('IpAllowlistGuardCard contract', () => {
    const target = resolve(
        'resources/js/components/security/IpAllowlistGuardCard.tsx',
    );
    const source = readFileSync(target, 'utf8');
    assert.match(source, /export function IpAllowlistGuardCard/);
    assert.match(source, /IP_ALLOWLIST_ENFORCED/);
    assert.match(source, /IP_ALLOWLIST_OPEN/);
});
