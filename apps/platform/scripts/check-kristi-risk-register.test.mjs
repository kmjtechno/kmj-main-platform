import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

void test('KristiRiskRegisterCard contract', () => {
    const target = resolve(
        'resources/js/components/kristi/KristiRiskRegisterCard.tsx',
    );
    const source = readFileSync(target, 'utf8');
    assert.match(source, /export function KristiRiskRegisterCard/);
    assert.match(source, /RISK_REGISTER_CLEAR/);
    assert.match(source, /RISK_ITEMS_OPEN/);
});
