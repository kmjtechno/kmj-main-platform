import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

for (const page of ['login', 'register']) {
    void test(`auth ${page} follows natural keyboard order`, () => {
        const source = readFileSync(
            `resources/js/pages/auth/${page}.tsx`,
            'utf8',
        );
        assert.doesNotMatch(
            source,
            /tabIndex=\{[1-9]\d*\}/,
            'positive tabindex overrides natural visual and screen-reader order',
        );
        assert.match(source, /autoFocus/);
    });
}

void test('password reveal button remains keyboard reachable', () => {
    const source = readFileSync(
        'resources/js/components/password-input.tsx',
        'utf8',
    );
    const start = source.indexOf('<button');
    const end = source.indexOf('\n            >', start);
    assert.ok(start >= 0 && end > start, 'password reveal button missing');
    const reveal = source.slice(start, end);
    assert.match(reveal, /type="button"/);
    assert.match(
        reveal,
        /aria-label=\{showPassword \? 'Hide password' : 'Show password'\}/,
    );
    assert.doesNotMatch(
        reveal,
        /\btabIndex=\{-\d+\}/,
        'keyboard-only users must be able to reach the reveal button',
    );
});


void test('login remember checkbox has a 24px hit target', () => {
    const page = readFileSync('resources/js/pages/auth/login.tsx', 'utf8');
    const css = readFileSync('resources/css/app.css', 'utf8');
    const start = page.indexOf('<Checkbox');
    const end = page.indexOf('/>', start);
    assert.ok(start >= 0 && end > start);
    const box = page.slice(start, end);
    assert.match(box, /id="remember"/);
    assert.match(box, /name="remember"/);
    assert.match(box, /className="kmj-login-remember-target"/);
    assert.match(page, /htmlFor="remember">Remember me/);
    assert.match(css, /\.kmj-login-remember-target \{/);
    assert.match(css, /width: 24px;/);
    assert.match(css, /height: 24px;/);
    assert.match(css, /margin-inline: -4px;/);
    assert.match(css, /inset: 4px;/);
    assert.match(css, /data-state='checked'/);
    assert.match(css, /checkbox-indicator/);
    assert.doesNotMatch(box, /tabIndex=/);
});
