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
    const end = source.indexOf('\\n            >', start);
    assert.ok(start >= 0 && end > start, 'password reveal button missing');
    const reveal = source.slice(start, end);
    assert.match(reveal, /type="button"/);
    assert.match(
        reveal,
        /aria-label=\\{showPassword \\? 'Hide password' : 'Show password'\\}/,
    );
    assert.doesNotMatch(
        reveal,
        /\\btabIndex=\\{-\\d+\\}/,
        'keyboard-only users must be able to reach the reveal button',
    );
});
