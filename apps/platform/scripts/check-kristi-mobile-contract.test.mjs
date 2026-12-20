import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import test from 'node:test';

const platformRoot = path.resolve(import.meta.dirname, '..');

function readPlatformFile(relPath) {
    return fs.readFileSync(path.join(platformRoot, relPath), 'utf8');
}

test('Kristi mobile PWA manifest uses standalone owner start URL', () => {
    const raw = readPlatformFile('public/manifest.webmanifest');
    const manifest = JSON.parse(raw);
    assert.equal(manifest.display, 'standalone');
    assert.ok(
        typeof manifest.start_url === 'string' &&
            manifest.start_url.startsWith('/operator'),
    );
});

test('Kristi mobile service worker restricts notification URLs to same-origin paths', () => {
    const sw = readPlatformFile('public/kristi-mobile-sw.js');
    assert.ok(sw.includes("p.url.startsWith('/')"));
});

test('useKristiMobile hook never uses background setInterval polling', () => {
    const hook = readPlatformFile('resources/js/hooks/use-kristi-mobile.ts');
    assert.ok(!hook.includes('setInterval'));
    assert.ok(hook.includes('AbortController'));
});

test('KristiPasskeyConfirmSheet enforces fail-closed WebAuthn check for Tier C/D', () => {
    const sheet = readPlatformFile(
        'resources/js/components/kristi/KristiPasskeyConfirmSheet.tsx',
    );
    assert.ok(sheet.includes('detectPasskeyCapability'));
    assert.ok(sheet.includes('requiresStrictPasskey'));
});
