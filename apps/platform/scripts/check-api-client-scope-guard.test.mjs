import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('ApiClientScopeGuardCard contract', () => {
    const target = resolve(
        'resources/js/components/security/ApiClientScopeGuardCard.tsx',
    );
    const source = readFileSync(target, 'utf8');
    assert.match(source, /export function ApiClientScopeGuardCard/);
    assert.match(source, /CLIENT_SCOPE_BOUNDED/);
    assert.match(source, /CLIENT_SCOPE_OVERBROAD/);
});
