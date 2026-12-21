import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('OauthScopeAuditCard contract', () => {
    const target = resolve(
        'resources/js/components/security/OauthScopeAuditCard.tsx',
    );
    const source = readFileSync(target, 'utf8');
    assert.match(source, /export function OauthScopeAuditCard/);
    assert.match(source, /OAUTH_SCOPES_MINIMAL/);
    assert.match(source, /OAUTH_SCOPES_EXCESS/);
});
