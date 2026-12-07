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

void test('login remember checkbox has a 24px actual button target and keeps the 16px painted check', () => {
    const source = readFileSync('resources/js/pages/auth/login.tsx', 'utf8');
    const start = source.indexOf('<Checkbox');
    const end = source.indexOf('/>', start);
    assert.ok(start >= 0 && end > start, 'remember control missing');
    const checkbox = source.slice(start, end);
    assert.match(checkbox, /id="remember"/);
    assert.match(checkbox, /name="remember"/);
    assert.match(checkbox, /relative -mx-1 size-6 border-0 bg-transparent/);
    assert.match(checkbox, /before:inset-1/);
    assert.match(checkbox, /before:border-input/);
    assert.match(checkbox, /data-\[state=checked\]:before:bg-primary/);
    assert.match(checkbox, /checkbox-indicator/);
    assert.doesNotMatch(checkbox, /\btabIndex=\{-?\d+\}/);
    assert.match(source, /<Label htmlFor="remember">Remember me<\/Label>/);
    const primitive = readFileSync('resources/js/components/ui/checkbox.tsx', 'utf8');
    assert.match(primitive, /<CheckboxPrimitive\.Root/);
    assert.match(primitive, /size-4 shrink-0/);
});
