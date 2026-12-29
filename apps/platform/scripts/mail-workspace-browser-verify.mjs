import assert from 'node:assert/strict';
import { mkdir, writeFile } from 'node:fs/promises';
import { createRequire } from 'node:module';
import { fileURLToPath } from 'node:url';
import { createServer } from 'vite';

const require = createRequire(import.meta.url);
const { chromium } = require('playwright');
const server = await createServer({
    configFile: fileURLToPath(
        new URL('../visual/vite.config.ts', import.meta.url),
    ),
});
const results = [];
const out = 'visual-results/mail-workspace';
await mkdir(out, { recursive: true });
let browser;
try {
    await server.listen();
    const base = new URL(server.resolvedUrls.local[0]);
    assert.equal(base.hostname, '127.0.0.1');
    browser = await chromium.launch({
        headless: true,
        chromiumSandbox: true,
        executablePath: process.env.KMJ_CHROMIUM_EXECUTABLE,
    });
    for (const width of [390, 768, 1170, 1536, 1648, 1920]) {
        const page = await browser.newPage({
            viewport: { width, height: 960 },
            reducedMotion: 'reduce',
        });
        const errors = [];
        const mutations = [];
        const previews = [];
        const autosaves = [];
        const attachments = [];
        const attachmentId = '10000000-0000-4000-8000-000000000001';
        page.on('pageerror', (error) => errors.push(error.message));
        await page.route('**/*', async (route) => {
            const request = route.request();
            const url = new URL(request.url());
            if (
                url.origin === base.origin &&
                url.pathname === '/operator/mail/templates/render' &&
                request.method() === 'POST'
            ) {
                previews.push(request.postDataJSON());
                await route.fulfill({
                    json: {
                        html: '<!doctype html><html><head></head><body><h1>KMJ branded test preview</h1><a href="https://example.invalid">Preview link</a></body></html>',
                        text: 'KMJ branded test preview',
                    },
                });
                return;
            }
            if (
                url.origin === base.origin &&
                url.pathname === '/operator/mail/drafts/autosave' &&
                request.method() === 'POST'
            ) {
                autosaves.push(request.postDataJSON());
                await route.fulfill({
                    json: {
                        draft_id: 42,
                        draft_revision: 'a'.repeat(64),
                    },
                });
                return;
            }
            if (
                url.origin === base.origin &&
                url.pathname === '/operator/mail/drafts/42/attachments'
            ) {
                if (request.method() === 'GET') {
                    await route.fulfill({
                        json: {
                            attachments,
                            manifest: attachments.length
                                ? 'b'.repeat(64)
                                : null,
                        },
                    });
                    return;
                }
                if (request.method() === 'POST') {
                    assert.ok(
                        request.postData()?.includes('Synthetic file content'),
                    );
                    const item = {
                        id: attachmentId,
                        name: 'qa-report.txt',
                        mime: 'text/plain',
                        bytes: 22,
                        sha256: 'a'.repeat(64),
                        state: 'clean_private',
                    };
                    attachments.push(item);
                    await route.fulfill({ json: { attachment: item } });
                    return;
                }
            }
            if (
                url.origin === base.origin &&
                url.pathname ===
                    '/operator/mail/drafts/42/attachments/' + attachmentId &&
                request.method() === 'DELETE'
            ) {
                attachments.splice(0);
                await route.fulfill({ json: { removed: true } });
                return;
            }
            if (request.method() !== 'GET') {
                mutations.push(request.method());
                await route.abort();
                return;
            }
            if (url.origin !== base.origin) {
                await route.abort();
                return;
            }
            await route.continue();
        });
        try {
            const nativeRequests = [];
            await page.route('**/operator/mail/jmap/inbox', async (route) => {
                const input = route.request().postDataJSON();
                nativeRequests.push(input);
                if (input.preview_index !== undefined) {
                    await route.fulfill({
                        json: {
                            status: 'available',
                            folder: input.folder,
                            message: {
                                id: 'native-e1',
                                text: '<img src="https://example.invalid/tracker"> Synthetic native body',
                                truncated: true,
                            },
                        },
                    });
                    return;
                }
                const messages =
                    input.folder === 'inbox'
                        ? [
                              {
                                  id: 'native-e1',
                                  subject: 'Synthetic native subject',
                                  from: [
                                      {
                                          name: 'Synthetic sender',
                                          email: 'sender@example.invalid',
                                      },
                                  ],
                                  receivedAt: '2026-12-14T00:00:00Z',
                                  isRead: false,
                                  isFlagged: false,
                                  hasAttachment: false,
                              },
                          ]
                        : [];
                await route.fulfill({
                    json: {
                        status: 'available',
                        folder: input.folder,
                        inbox: {
                            messages,
                            missing: [],
                            position: input.position,
                            total: messages.length,
                        },
                    },
                });
            });
            await page.route(
                '**/operator/mail/jmap/messages/action',
                async (route) => {
                    const input = route.request().postDataJSON();
                    assert.equal(input.action, 'mark_read');
                    assert.deepEqual(input.ids, ['native-e1']);
                    await route.fulfill({
                        json: {
                            status: 'ok',
                            result: {
                                updated: input.ids,
                                destroyed: [],
                                failed: [],
                            },
                        },
                    });
                },
            );
            for (const folder of ['inbox', 'sent', 'starred']) {
                await page.goto(
                    new URL(
                        '/mail-workspace.html?native=1&folder=' + folder,
                        base,
                    ).href,
                    { waitUntil: 'networkidle' },
                );
                const label =
                    folder === 'inbox'
                        ? 'Inbox'
                        : folder === 'sent'
                          ? 'Sent'
                          : 'Starred';
                const region = page.getByRole('region', {
                    name: 'Native mail engine ' + label,
                });
                await region
                    .getByText(
                        (folder === 'inbox' ? '1' : '0') +
                            ' messages in ' +
                            label,
                    )
                    .waitFor();
                assert.equal(
                    nativeRequests.length,
                    folder === 'inbox' ? 1 : folder === 'sent' ? 3 : 4,
                );
                assert.deepEqual(nativeRequests.at(-1), {
                    position: 0,
                    folder,
                });
                if (folder === 'inbox') {
                    await region
                        .getByRole('button', {
                            name: 'Synthetic native subject',
                        })
                        .click();
                    const nativeReader = page.locator('.kmj-mail-reader');
                    await nativeReader
                        .getByText('Synthetic native body', { exact: false })
                        .waitFor();
                    assert.equal(await nativeReader.locator('img').count(), 0);
                    assert.deepEqual(nativeRequests.at(-1), {
                        position: 0,
                        folder,
                        preview_index: 0,
                        expected_id: 'native-e1',
                    });
                    await nativeReader
                        .getByRole('button', { name: 'Close preview' })
                        .click();
                    assert.equal(
                        await nativeReader
                            .getByText('Synthetic native body', {
                                exact: false,
                            })
                            .count(),
                        0,
                    );
                }
                assert.ok(
                    (await page.evaluate(
                        () => document.documentElement.scrollWidth - innerWidth,
                    )) <= 1,
                );
            }
            // Test preserved React component identity, not just a full page reload.
            await page.goto(
                new URL('/mail-workspace.html?nativeTransition=1', base).href,
                { waitUntil: 'networkidle' },
            );
            const transitionInbox = page.getByRole('region', {
                name: 'Native mail engine Inbox',
            });
            await transitionInbox.getByText('Not loaded.').waitFor();
            await transitionInbox
                .getByRole('button', { name: 'Load latest' })
                .click();
            await transitionInbox
                .getByRole('button', { name: 'Synthetic native subject' })
                .waitFor();
            assert.equal(nativeRequests.length, 5);
            await page.getByRole('button', { name: 'Switch to Sent' }).click();
            const transitionSent = page.getByRole('region', {
                name: 'Native mail engine Sent',
            });
            await transitionSent.getByText('Not loaded.').waitFor();
            assert.equal(
                await transitionSent
                    .getByText('Synthetic native subject')
                    .count(),
                0,
            );
            assert.equal(nativeRequests.length, 5);
            await page.getByRole('button', { name: 'Switch to Inbox' }).click();
            const reopenedInbox = page.getByRole('region', {
                name: 'Native mail engine Inbox',
            });
            await reopenedInbox.getByText('Not loaded.').waitFor();
            assert.equal(
                await reopenedInbox
                    .getByText('Synthetic native subject')
                    .count(),
                0,
            );
            assert.equal(nativeRequests.length, 5);
            assert.equal(
                await page
                    .getByRole('status', { name: 'Native preview identity' })
                    .textContent(),
                'No preview',
            );
            if (width === 1648) {
                // A late HTTP response must not repaint a folder we left.
                let signalStarted;
                const requestStarted = new Promise((resolve) => {
                    signalStarted = resolve;
                });
                const lateHandler = async (route) => {
                    const input = route.request().postDataJSON();
                    if (input.folder !== 'inbox') {
                        await route.fallback();
                        return;
                    }
                    signalStarted();
                    await new Promise((resolve) => setTimeout(resolve, 120));
                    try {
                        await route.fulfill({
                            json: {
                                status: 'available',
                                folder: 'inbox',
                                inbox: {
                                    messages: [
                                        {
                                            id: 'stale-native-e2',
                                            subject:
                                                'Cross-folder private result',
                                            from: [],
                                            receivedAt: '2026-12-14T00:00:00Z',
                                            isRead: false,
                                            isFlagged: false,
                                            hasAttachment: false,
                                        },
                                    ],
                                    missing: [],
                                    position: 0,
                                    total: 1,
                                },
                            },
                        });
                    } catch {
                        // Expected if AbortController cancelled this fetch.
                    }
                };
                await page.route('**/operator/mail/jmap/inbox', lateHandler);
                await reopenedInbox
                    .getByRole('button', { name: 'Load latest' })
                    .click();
                await requestStarted;
                await page
                    .getByRole('button', { name: 'Switch to Sent' })
                    .click();
                const afterAbort = page.getByRole('region', {
                    name: 'Native mail engine Sent',
                });
                await afterAbort.getByText('Not loaded.').waitFor();
                await new Promise((resolve) => setTimeout(resolve, 150));
                assert.equal(
                    await afterAbort
                        .getByText('Cross-folder private result')
                        .count(),
                    0,
                );
                await page.unroute('**/operator/mail/jmap/inbox', lateHandler);
            }
            await page.goto(new URL('/mail-workspace.html', base).href, {
                waitUntil: 'networkidle',
            });
            const brandGlobe = page.locator('.kmj-mail-globe');
            assert.equal(await brandGlobe.getAttribute('aria-hidden'), 'true');
            assert.equal(
                await brandGlobe.locator('.kmj-mail-globe-k').innerText(),
                'K',
            );
            const reader = page.locator('.kmj-mail-reader');
            const ai = page.locator('#kmj-ai-copilot');
            await reader
                .getByRole('heading', { name: 'Inbox is clear' })
                .waitFor();
            assert.equal(
                await page
                    .getByText('Synthetic sent-only record', { exact: true })
                    .count(),
                0,
            );
            const desktopExpanded = width >= 1351;
            await ai
                .locator('button[aria-expanded="' + desktopExpanded + '"]')
                .first()
                .waitFor();
            assert.equal(
                await ai.getAttribute('data-expanded'),
                String(desktopExpanded),
            );
            assert.equal(
                await page.locator('#kmj-mail-ai-content').isVisible(),
                desktopExpanded,
            );
            assert.equal(
                await page
                    .locator('.kmj-mail-metrics .kmj-mail-metric')
                    .count(),
                5,
            );
            assert.equal(
                await reader
                    .getByRole('button', { name: 'View Sent' })
                    .isVisible(),
                true,
            );
            const overflow = async () => {
                const state = await page.evaluate(() => ({
                    overflow: document.documentElement.scrollWidth - innerWidth,
                    elements: Array.from(document.querySelectorAll('body *'))
                        .map((node) => ({
                            tag: node.tagName,
                            className: node.getAttribute('class'),
                            right: Math.round(
                                node.getBoundingClientRect().right,
                            ),
                            width: Math.round(
                                node.getBoundingClientRect().width,
                            ),
                        }))
                        .filter(
                            (node) =>
                                node.right > innerWidth + 1 && node.width > 0,
                        )
                        .slice(0, 20),
                }));
                if (state.overflow > 1) {
                    console.error(
                        'MAIL_LAYOUT_OVERFLOW',
                        width,
                        JSON.stringify(state),
                    );
                    await page.screenshot({
                        path: out + '/overflow-' + width + '.png',
                        fullPage: true,
                    });
                }
                return state.overflow;
            };
            assert.ok((await overflow()) <= 1, 'Inbox overflow at ' + width);
            await page.screenshot({
                path: out + '/inbox-' + width + '.png',
                fullPage: true,
            });
            if (!desktopExpanded) {
                await ai
                    .getByRole('button', { name: 'Open AI Assistant' })
                    .click();
            }
            assert.equal(await ai.getAttribute('data-expanded'), 'true');
            assert.equal(
                await page.locator('#kmj-mail-ai-content').isVisible(),
                true,
            );
            assert.ok(
                (await overflow()) <= 1,
                'Expanded AI overflow at ' + width,
            );
            await page.screenshot({
                path: out + '/ai-' + width + '.png',
                fullPage: true,
            });
            await ai
                .getByRole('button', { name: 'Collapse AI Assistant' })
                .click();
            assert.equal(await ai.getAttribute('data-expanded'), 'false');
            await page.goto(
                new URL('/mail-workspace.html?folder=sent', base).href,
                {
                    waitUntil: 'networkidle',
                },
            );
            await reader
                .getByRole('heading', { name: 'Select a conversation' })
                .waitFor();
            assert.equal(
                await page
                    .getByText('Synthetic sent-only record', { exact: true })
                    .count(),
                1,
            );
            assert.equal(
                await reader.getByRole('button', { name: 'View Sent' }).count(),
                0,
            );
            assert.ok((await overflow()) <= 1, 'Sent overflow at ' + width);
            await page.screenshot({
                path: out + '/sent-' + width + '.png',
                fullPage: true,
            });
            await page
                .getByRole('button', { name: 'Compose', exact: true })
                .click();
            const composer = page.getByRole('region', {
                name: 'Mail composer',
            });
            await composer.waitFor();
            assert.equal(
                await page.locator('.kmj-mail-compose-underlay').count(),
                0,
            );
            assert.equal(
                await page.locator('.kmj-mail-list').isVisible(),
                width > 1120,
            );
            await composer
                .getByRole('textbox', {
                    name: 'External recipient email address',
                })
                .fill('qa@example.invalid');
            await composer
                .getByRole('button', { name: 'Cc', exact: true })
                .click();
            await composer
                .getByRole('textbox', { name: 'Cc addresses', exact: true })
                .fill('copy@example.invalid');
            await composer
                .getByRole('button', { name: 'Bcc', exact: true })
                .click();
            await composer
                .getByRole('textbox', { name: 'Bcc addresses', exact: true })
                .fill('blind@example.invalid');
            await composer
                .getByRole('textbox', { name: 'Mail subject' })
                .fill('Synthetic draft');
            await composer
                .getByRole('textbox', { name: 'Message body' })
                .fill('Private test text');
            assert.equal(
                await composer
                    .getByRole('button', { name: 'Send email' })
                    .isDisabled(),
                true,
            );
            assert.match(
                await composer.locator('#kmj-mail-send-status').innerText(),
                /External sending is not activated/,
            );
            assert.ok((await overflow()) <= 1, 'Composer overflow at ' + width);
            await page.screenshot({
                path: out + '/compose-' + width + '.png',
                fullPage: true,
            });
            await composer
                .getByRole('button', { name: 'Preview HTML', exact: true })
                .click();
            const frame = composer.locator('iframe');
            await frame.waitFor();
            assert.equal(await frame.getAttribute('sandbox'), '');
            const recipientView = composer.frameLocator('iframe');
            await recipientView
                .getByRole('heading', { name: 'KMJ branded test preview' })
                .waitFor();
            assert.equal(await recipientView.locator('a[href]').count(), 0);
            assert.ok(previews.length >= 1);
            for (const payload of previews) {
                assert.deepEqual(payload, {
                    mode: 'compose',
                    subject: 'Synthetic draft',
                    body: 'Private test text',
                });
            }
            await composer.getByRole('button', { name: 'Plain text' }).click();
            assert.equal(
                await composer.locator('.kmj-mail-preview-text').innerText(),
                'KMJ branded test preview',
            );
            await composer
                .getByRole('button', { name: 'Close preview' })
                .click();
            if (width <= 1120) {
                await composer
                    .getByRole('button', { name: 'Show message list' })
                    .click();
            }
            assert.equal(
                await page.locator('.kmj-mail-list').isVisible(),
                true,
            );
            assert.equal(
                await composer
                    .getByRole('textbox', { name: 'Mail subject' })
                    .inputValue(),
                'Synthetic draft',
            );
            await composer
                .getByRole('button', { name: 'Focus composer' })
                .click();
            assert.equal(
                await page.locator('.kmj-mail-list').isVisible(),
                false,
            );
            if (width !== 1920) {
                await composer
                    .getByRole('button', { name: 'Save draft' })
                    .click();
            }
            await composer
                .getByText('Saved in your private KMJ mailbox', { exact: true })
                .waitFor({ timeout: 15000 });
            assert.ok(autosaves.length >= 1);
            assert.equal(autosaves[0].subject, 'Synthetic draft');
            assert.equal(autosaves[0].body, 'Private test text');
            assert.equal(autosaves[0].recipient_email, 'qa@example.invalid');
            assert.deepEqual(autosaves[0].cc_addresses, [
                'copy@example.invalid',
            ]);
            assert.deepEqual(autosaves[0].bcc_addresses, [
                'blind@example.invalid',
            ]);
            assert.equal(await composer.isVisible(), true);
            const attachmentRegion = composer.getByRole('region', {
                name: 'Draft attachments',
            });
            const input = attachmentRegion.getByLabel('Add attachment', {
                exact: true,
            });
            await input.waitFor();
            await input.setInputFiles({
                name: 'qa-report.txt',
                mimeType: 'text/plain',
                buffer: Buffer.from('Synthetic file content'),
            });
            await attachmentRegion
                .getByText('qa-report.txt', { exact: true })
                .waitFor();
            assert.equal(attachments.length, 1);
            assert.match(
                await composer.locator('#kmj-mail-send-status').innerText(),
                /Attachment delivery is not enabled/,
            );
            assert.equal(
                await attachmentRegion
                    .getByRole('link', { name: 'Download' })
                    .getAttribute('href'),
                '/operator/mail/drafts/42/attachments/' +
                    attachmentId +
                    '/download',
            );
            assert.ok(
                (await overflow()) <= 1,
                'Attachment composer overflow at ' + width,
            );
            await attachmentRegion
                .getByRole('button', { name: 'Remove', exact: true })
                .click();
            await attachmentRegion
                .getByText('qa-report.txt', { exact: true })
                .waitFor({ state: 'hidden' });
            await input.waitFor();
            assert.equal(attachments.length, 0);
            await composer
                .getByRole('textbox', { name: 'Message body' })
                .fill('Unsaved local edit');
            page.once('dialog', (dialog) => dialog.dismiss());
            await composer
                .getByRole('button', { name: 'Close compose window' })
                .click();
            assert.equal(await composer.isVisible(), true);
            assert.deepEqual(mutations, []);
            assert.deepEqual(errors, []);
            results.push({
                width,
                inbox: 'PASS',
                ai: 'PASS',
                sent: 'PASS',
                compose: 'PASS',
                brandedPreview: 'PASS',
                draftAutosave: 'PASS',
                recipientFields: 'PASS',
                privateAttachments: 'PASS',
                providerCalls: 0,
            });
        } finally {
            await page.close();
        }
    }
} finally {
    if (browser) await browser.close();
    await server.close();
    await writeFile(
        out + '/results.json',
        JSON.stringify(results, null, 2) + '\n',
    );
}
assert.equal(results.length, 6);
console.log('MAIL_WORKSPACE_REAL_COMPONENT=PASS samples=24 SMTP_SEND=NONE');
