import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import test from 'node:test';

const bannerPath = path.resolve(
    import.meta.dirname,
    '../resources/js/components/mail/MailTransportDisabledBanner.tsx',
);

void test('MailTransportDisabledBanner enforces stage isolation and owner-only setup workflow', () => {
    const source = fs.readFileSync(bannerPath, 'utf8');

    assert.match(source, /export function MailTransportDisabledBanner/);
    assert.match(source, /aria-label="Mail Transport Status Notice"/);
    assert.match(source, /aria-label="Owner Mail Setup Workflow"/);
    assert.match(source, /Stage Isolation Active/);
    assert.match(source, /Owner-Only Setup Checklist/);
    assert.match(source, /min-h-11/);
});
