import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { format } from 'oxfmt';
import { assertPublicNavigation } from './assert-public-navigation.mjs';

const header = readFileSync(
    new URL(
        '../resources/js/components/public-site-header.tsx',
        import.meta.url,
    ),
    'utf8',
);

void test('navigation guards accept the actual header after the locked formatter wraps JSX attributes', async () => {
    const result = await format('public-site-header.tsx', header, {
        printWidth: 80,
        tabWidth: 4,
        singleQuote: true,
        semi: true,
        singleAttributePerLine: false,
        htmlWhitespaceSensitivity: 'css',
    });
    assert.equal(result.errors.length, 0);
    assert.match(result.code, /<nav\s*\n/);
    assertPublicNavigation(header);
    assertPublicNavigation(result.code);
});

for (const [name, before, after] of [
    ['shared header theme', 'lock-header kmj-public-header', 'other-header'],
    ['menu expansion state', "open ? 'is-open' : ''", "open ? 'closed' : ''"],
    ['desktop label', 'Primary navigation', 'Unlabelled navigation'],
    [
        'controlled navigation landmark',
        'id="public-mobile-nav"',
        'id="missing-nav"',
    ],
    [
        'static menu controls',
        'aria-controls="public-mobile-nav"',
        'aria-controls="not-mobile-nav"',
    ],
    [
        'Escape focus restoration',
        'menuButton.current?.focus()',
        '/* focus not restored */',
    ],
    ['menu button type', 'type="button"', 'type="submit"'],
    ['active navigation page semantics', 'aria-current={', 'aria-invalid={'],
]) {
    void test('navigation guards reject a missing ' + name, () => {
        assert.ok(
            header.includes(before),
            'mutation must alter the actual header',
        );
        assert.throws(() =>
            assertPublicNavigation(header.replace(before, after)),
        );
    });
}

void test('public header exposes the owner-approved click-to-call contact', () => {
    assert.match(header, /href="tel:\+919200097888"/);
    assert.match(header, /<span>\+91-9200097888<\/span>/);
    assert.match(header, /className="kmj-header-phone"/);
});

void test('public header exposes the owner-approved email contact', () => {
    assert.match(header, /href="mailto:info@kmjtechno\.com"/);
    assert.match(header, /<span>info@kmjtechno\.com<\/span>/);
    assert.match(header, /className="kmj-header-email"/);
});

void test('public resources lead to project guides', () => {
    assert.match(header, /\['Resources', '\/projects'\]/);
});
