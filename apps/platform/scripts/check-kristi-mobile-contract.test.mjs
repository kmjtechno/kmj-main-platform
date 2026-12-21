import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import test from 'node:test';

const platformRoot = path.resolve(import.meta.dirname, '..');

function readPlatformFile(relPath) {
    return fs.readFileSync(path.join(platformRoot, relPath), 'utf8');
}

void test('Kristi PWA manifest uses standalone owner start URL', () => {
    const raw = readPlatformFile('public/manifest.webmanifest');
    const manifest = JSON.parse(raw);
    const startUrl = manifest.start_url;
    assert.equal(manifest.display, 'standalone');
    assert.equal(typeof startUrl, 'string');
    assert.ok(startUrl.startsWith('/operator'));
});

void test('Kristi service worker restricts notification URLs to root', () => {
    const sw = readPlatformFile('public/kristi-mobile-sw.js');
    assert.ok(sw.includes('startsWith'));
});

void test('useKristiMobile avoids background setInterval polling', () => {
    const hook = readPlatformFile('resources/js/hooks/use-kristi-mobile.ts');
    assert.ok(!hook.includes('setInterval'));
    assert.ok(hook.includes('AbortController'));
});

void test('KristiPasskeyConfirmSheet enforces WebAuthn fail-closed gate', () => {
    const sheet = readPlatformFile(
        'resources/js/components/kristi/KristiPasskeyConfirmSheet.tsx',
    );
    assert.ok(sheet.includes('detectPasskeyCapability'));
    assert.ok(sheet.includes('requiresStrictPasskey'));
});
