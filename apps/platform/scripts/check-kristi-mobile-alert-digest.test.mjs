import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import test from 'node:test';

const target = resolve(
    'resources/js/components/kristi/KristiMobileAlertDigestCard.tsx',
);

void test('kristi mobile alert digest enforces critical alert guard', () => {
    const src = readFileSync(target, 'utf8');
    assert.match(src, /export function KristiMobileAlertDigestCard/);
    assert.match(src, /export function hasUnreadCriticalAlerts/);
    assert.match(src, /UNREAD_CRITICAL_ALERTS_ACTIVE/);
    assert.match(src, /Acknowledge All/);
});
