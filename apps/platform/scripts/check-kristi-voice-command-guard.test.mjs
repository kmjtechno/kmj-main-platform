import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/kristi/KristiVoiceCommandGuardCard.tsx',
);

void test('kristi voice command guard enforces confirmation gate', () => {
    const src = readFileSync(target, 'utf8');
    assert.match(src, /export function KristiVoiceCommandGuardCard/);
    assert.match(src, /export function requiresVoiceConfirmation/);
    assert.match(src, /VOICE_ACTION_CONFIRMATION_REQUIRED/);
    assert.match(src, /Confirm Action/);
});
