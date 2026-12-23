import { createRequire } from 'node:module';
import { mkdir, writeFile } from 'node:fs/promises';
import path from 'node:path';
const require = createRequire(import.meta.url);
const { chromium } = require(process.env.KMJ_PLAYWRIGHT_MODULE || 'playwright');
const base = new URL(process.env.KMJ_PREVIEW_URL || 'http://127.0.0.1:4173');
if (!['127.0.0.1', 'localhost', '[::1]'].includes(base.hostname))
    throw new Error(
        'Preview verification is restricted to loopback. Use a separately reviewed authenticated live-smoke profile for production.',
    );
const out = path.resolve(process.env.KMJ_SCREENSHOT_DIR || 'visual-results');
await mkdir(out, { recursive: true });
let args = [];
let executablePath = process.env.KMJ_CHROMIUM_EXECUTABLE;
if (process.env.KMJ_CHROMIUM_MODULE) {
    const loaded = require(process.env.KMJ_CHROMIUM_MODULE);
    const binary = loaded.default || loaded;
    executablePath = await binary.executablePath();
    args = binary.args;
}
if (
    args.some((arg) =>
        /^--(?:no-sandbox|disable-(?:setuid|namespace|seccomp-filter|gpu)-sandbox)(?:=|$)/.test(
            arg,
        ),
    )
)
    throw new Error('Sandbox-disabled Chromium arguments are not permitted');
const browser = await chromium.launch({
    headless: true,
    args,
    executablePath,
    chromiumSandbox: true,
});
const results = [];
try {
    // A retained report cannot establish its relation to an unknown main SHA.
    {
        const page = await browser.newPage({
            viewport: { width: 1440, height: 1024 },
            reducedMotion: 'reduce',
        });
        const errors = [];
        page.on('pageerror', (error) => errors.push(error.message));
        const response = await page.goto(
            new URL('/operator/ops?syntheticPrepareReport=1', base).href,
            { waitUntil: 'networkidle' },
        );
        await page
            .getByRole('navigation', { name: 'System views' })
            .getByRole('link', { name: 'Release controls' })
            .click();
        const report = page.locator(
            '[data-test="release-prepare-broker-report"]',
        );
        await report.waitFor({ state: 'visible' });
        if ((await report.locator('code').innerText()) !== 'a'.repeat(40))
            errors.push('Unavailable main hid or changed the reported SHA');
        const reportText = await report.innerText();
        if (!reportText.includes('01012026 05:30:00 IST'))
            errors.push('Unavailable main hid or changed the report IST time');
        const unknownComparison =
            'Current main unavailable — comparison unknown';
        if (!reportText.includes(unknownComparison))
            errors.push('Unavailable main was treated as a known comparison');
        for (const label of [
            'I attest the backup and rollback checks the release helper performs are my approval for this exact SHA.',
            'Run database migrations automatically once this SHA is live.',
        ])
            await page.getByLabel(label, { exact: true }).check();
        const prepareButton = page.getByRole('button', {
            name: 'Request release prepare',
            exact: true,
        });
        if (!(await prepareButton.isDisabled()))
            errors.push('Unavailable main enabled a release prepare request');
        results.push({
            page: 'owner-ops-unknown-main-report',
            width: 1440,
            http: response.status(),
            errors,
            pass: response.status() === 200 && !errors.length,
        });
        await page.close();
    }
    // Covers the smallest supported mobile layout through full desktop.
    for (const width of [320, 390, 768, 1170, 1440, 1536, 1920, 2560])
        for (const [name, route] of [
            ['landing', '/'],
            ['super-admin', '/super-admin'],
            ['owner-command', '/operator'],
            ['owner-ops', '/operator/ops'],
            ['owner-ai-providers', '/services/kmj-codebridge/ai-providers'],
            ['owner-products', '/operator/products?create=1'],
            ['owner-developer', '/developer/apps'],
            ['owner-devices', '/operator/codebridge/owner-plan'],
            [
                'canonical-devices',
                '/services/kmj-codebridge#codebridge-device-control',
            ],
        ]) {
            const page = await browser.newPage({
                viewport: { width, height: 1024 },
                reducedMotion: 'reduce',
            });
            const errors = [];
            page.on('pageerror', (e) => errors.push(e.message));
            const response = await page.goto(new URL(route, base).href, {
                waitUntil: 'networkidle',
            });
            await page.evaluate(async () => {
                for (let y = 0; y < document.body.scrollHeight; y += 600) {
                    scrollTo(0, y);
                    await new Promise((r) => setTimeout(r, 40));
                }
                scrollTo(0, 0);
                await document.fonts.ready;
            });
            if (name === 'owner-products') {
                const section = page.getByRole('region', {
                    name: 'New product',
                    exact: true,
                });
                await section.waitFor({ state: 'visible' });
                if ((await page.locator('.owner-module-shell').count()) !== 1)
                    errors.push('Product manager lost locked owner shell');
                if (
                    !(await section
                        .getByRole('button', {
                            name: 'Generate & add from description',
                            exact: true,
                        })
                        .isDisabled())
                )
                    errors.push(
                        'Unconfigured one-click creator appeared ready',
                    );
                await section
                    .getByText('Manual form & artwork upload', { exact: true })
                    .click();
                await section
                    .getByRole('textbox', { name: 'Product name', exact: true })
                    .fill('KMJ Acceptance Product');
                if (
                    (await section
                        .getByRole('textbox', {
                            name: 'Product slug',
                            exact: true,
                        })
                        .inputValue()) !== 'kmj-acceptance-product'
                )
                    errors.push('New product slug did not follow title');
                const description = section.getByRole('textbox', {
                    name: 'Full product description',
                    exact: true,
                });
                await description.fill('Original unsaved description');
                if (
                    !(await section
                        .getByRole('button', {
                            name: 'AI fill all content fields',
                            exact: true,
                        })
                        .isDisabled())
                )
                    errors.push('Unconfigured text engine appeared ready');
                const banner = section.getByRole('region', {
                    name: 'Product banner',
                    exact: true,
                });
                await banner
                    .getByRole('textbox', {
                        name: 'banner prompt',
                        exact: true,
                    })
                    .fill('Wide engineering product scene');
                let releaseMedia;
                const heldMedia = new Promise((resolve) => {
                    releaseMedia = resolve;
                });
                let acknowledgeRequest;
                const requestStarted = new Promise((resolve) => {
                    acknowledgeRequest = resolve;
                });
                await page.route(
                    '**/operator/products/media',
                    async (route) => {
                        acknowledgeRequest();
                        await heldMedia;
                        await route.fulfill({
                            status: 200,
                            contentType: 'application/json',
                            body: JSON.stringify({
                                path: '/assets/locked/landing-hero.webp',
                                provider: 'verified-free-cloud-image',
                                product_saved: false,
                            }),
                        });
                    },
                );
                await banner
                    .getByRole('button', {
                        name: 'Generate banner with cloud AI',
                        exact: true,
                    })
                    .click();
                await requestStarted;
                await description.fill(
                    'Edited while artwork request was pending',
                );
                releaseMedia();
                await section
                    .getByRole('status')
                    .filter({ hasText: 'Cloud AI artwork is ready' })
                    .waitFor();
                if (
                    (await description.inputValue()) !==
                    'Edited while artwork request was pending'
                )
                    errors.push(
                        'Artwork response discarded concurrent content edits',
                    );
                await section
                    .getByRole('button', { name: 'Add FAQ', exact: true })
                    .click();
                await section
                    .getByRole('textbox', { name: 'Question 1', exact: true })
                    .fill('Is this released?');
                await section
                    .getByRole('textbox', { name: 'Answer 1', exact: true })
                    .fill('This is an unsaved test draft.');
                if (
                    await section
                        .getByRole('checkbox', {
                            name: 'Publicly visible',
                            exact: true,
                        })
                        .isChecked()
                )
                    errors.push('Drafting enabled public visibility');
                if (
                    !(await section
                        .getByRole('checkbox', {
                            name: 'Purchase enabled',
                            exact: true,
                        })
                        .isDisabled())
                )
                    errors.push('Planned product purchase gate lost');
            }
            if (name === 'owner-products' && width === 1440) {
                // Synthetic provider responses only. This verifies UI state, not live AI or owner acceptance.
                await page.goto(
                    new URL(
                        '/operator/products?create=1&syntheticCloud=1',
                        base,
                    ).href,
                    { waitUntil: 'networkidle' },
                );
                const section = page.getByRole('region', {
                    name: 'New product',
                    exact: true,
                });
                await section
                    .getByText('Manual form & artwork upload', { exact: true })
                    .click();
                await section
                    .getByRole('textbox', { name: 'Product name', exact: true })
                    .fill('KMJ Delayed Draft');
                let releaseDraft;
                const heldDraft = new Promise((resolve) => {
                    releaseDraft = resolve;
                });
                let acknowledgeDraft;
                const draftStarted = new Promise((resolve) => {
                    acknowledgeDraft = resolve;
                });
                await page.route(
                    '**/operator/products/draft',
                    async (route) => {
                        acknowledgeDraft();
                        await heldDraft;
                        await route.fulfill({
                            status: 200,
                            contentType: 'application/json',
                            body: JSON.stringify({
                                draft: {
                                    suggested_name: 'KMJ Delayed Draft Pro',
                                    summary: 'Synthetic reviewed summary',
                                    headline: 'Synthetic headline',
                                    description:
                                        'Synthetic generated description',
                                    features: ['Synthetic feature'],
                                    faqs: [],
                                    photo_prompt: 'Synthetic photo prompt',
                                    banner_prompt: 'Synthetic banner prompt',
                                },
                                saved: false,
                            }),
                        });
                    },
                );
                await section
                    .getByRole('button', {
                        name: 'AI fill all content fields',
                        exact: true,
                    })
                    .click();
                await draftStarted;
                await section
                    .getByRole('textbox', { name: 'Image path', exact: true })
                    .fill('/assets/locked/owner-earth.webp');
                await section
                    .getByLabel('Lifecycle', { exact: true })
                    .selectOption('preview');
                releaseDraft();
                await section
                    .getByRole('status')
                    .filter({ hasText: 'AI content filled into the form' })
                    .waitFor();
                if (
                    (await section
                        .getByRole('textbox', {
                            name: 'Full product description',
                            exact: true,
                        })
                        .inputValue()) !== 'Synthetic generated description'
                )
                    errors.push('AI draft did not fill the description');
                if (
                    (await section
                        .getByRole('textbox', {
                            name: 'Image path',
                            exact: true,
                        })
                        .inputValue()) !== '/assets/locked/owner-earth.webp'
                )
                    errors.push('AI draft reverted concurrent artwork edit');
                if (
                    (await section
                        .getByLabel('Lifecycle', { exact: true })
                        .inputValue()) !== 'preview'
                )
                    errors.push('AI draft reverted concurrent lifecycle edit');
                if (
                    (await section
                        .getByRole('textbox', {
                            name: 'Product name',
                            exact: true,
                        })
                        .inputValue()) !== 'KMJ Delayed Draft'
                )
                    errors.push('AI silently overwrote owner product name');
                await section
                    .getByRole('button', {
                        name: 'Use suggested name',
                        exact: true,
                    })
                    .click();
                if (
                    (await section
                        .getByRole('textbox', {
                            name: 'Product name',
                            exact: true,
                        })
                        .inputValue()) !== 'KMJ Delayed Draft Pro'
                )
                    errors.push('Reviewed AI name was not applied');
                // A response arriving after a manual content edit must never
                // overwrite that edit or apply an older AI name suggestion.
                await page.unroute('**/operator/products/draft');
                let releaseStaleDraft;
                let acknowledgeStaleDraft;
                const staleStarted = new Promise((resolve) => {
                    acknowledgeStaleDraft = resolve;
                });
                const staleHeld = new Promise((resolve) => {
                    releaseStaleDraft = resolve;
                });
                await page.route(
                    '**/operator/products/draft',
                    async (route) => {
                        acknowledgeStaleDraft();
                        await staleHeld;
                        await route.fulfill({
                            status: 200,
                            contentType: 'application/json',
                            body: JSON.stringify({
                                draft: {
                                    suggested_name: 'Outdated Product Name',
                                    summary: 'Outdated summary',
                                    headline: 'Outdated headline',
                                    description: 'Outdated description',
                                    features: ['Outdated feature'],
                                    faqs: [],
                                    photo_prompt:
                                        'Outdated product photo prompt',
                                    banner_prompt:
                                        'Outdated product banner prompt',
                                },
                                saved: false,
                            }),
                        });
                    },
                );
                await section
                    .getByRole('button', {
                        name: 'AI fill all content fields',
                        exact: true,
                    })
                    .click();
                await staleStarted;
                await section
                    .getByRole('textbox', {
                        name: 'Full product description',
                        exact: true,
                    })
                    .fill('Owner-edited content during cloud request');
                releaseStaleDraft();
                await section
                    .getByRole('status')
                    .filter({ hasText: 'older response was discarded' })
                    .waitFor();
                if (
                    (await section
                        .getByRole('textbox', {
                            name: 'Full product description',
                            exact: true,
                        })
                        .inputValue()) !==
                    'Owner-edited content during cloud request'
                )
                    errors.push(
                        'Stale AI draft overwrote concurrent manual edits',
                    );
                if (
                    (await section
                        .getByRole('button', {
                            name: 'Use suggested name',
                            exact: true,
                        })
                        .count()) !== 0
                )
                    errors.push('Stale AI name suggestion remained available');
                await page.unroute('**/operator/products/draft');
                const quick = section.getByRole('region', {
                    name: 'One-click AI product or service',
                    exact: true,
                });
                const syntheticBrief =
                    'KMJ Synthetic Service provides proposed engineering consultation for integrators.';
                await quick
                    .getByRole('textbox', {
                        name: 'Product or service description',
                        exact: true,
                    })
                    .fill(syntheticBrief);
                let firstRequestId;
                await page.route(
                    '**/operator/products/from-brief',
                    async (route) => {
                        const payload = route.request().postDataJSON();
                        firstRequestId = payload.request_id;
                        await page.waitForFunction(() =>
                            [...document.querySelectorAll('button')].some(
                                (button) =>
                                    button.textContent.includes('Close form') &&
                                    button.disabled,
                            ),
                        );
                        if (
                            payload.brief !== syntheticBrief ||
                            !payload.request_id
                        )
                            errors.push(
                                'Prompt creator lost description or request identifier',
                            );
                        await route.fulfill({
                            status: 503,
                            contentType: 'application/json',
                            body: JSON.stringify({
                                message:
                                    'Synthetic provider unavailable. Nothing saved.',
                            }),
                        });
                    },
                );
                await quick
                    .getByRole('button', {
                        name: 'Generate & add from description',
                        exact: true,
                    })
                    .click();
                await quick
                    .getByRole('status')
                    .filter({ hasText: 'Synthetic provider unavailable' })
                    .waitFor();
                if (
                    (await quick
                        .getByRole('textbox', {
                            name: 'Product or service description',
                            exact: true,
                        })
                        .inputValue()) !== syntheticBrief
                )
                    errors.push(
                        'Prompt creator lost input after provider failure',
                    );
                await page.unroute('**/operator/products/from-brief');
                let limitedAttempts = 0;
                await page.route(
                    '**/operator/products/from-brief',
                    async (route) => {
                        limitedAttempts++;
                        await route.fulfill({
                            status: 429,
                            contentType: 'application/json',
                            headers: { 'Retry-After': '2' },
                            body: JSON.stringify({
                                code: 'FREE_CLOUD_RATE_LIMITED',
                                message: 'Synthetic free-provider cooldown.',
                                retry_after: 2,
                            }),
                        });
                    },
                );
                await quick
                    .getByRole('button', {
                        name: 'Generate & add from description',
                        exact: true,
                    })
                    .click();
                const retryButton = quick.getByRole('button', {
                    name: /^Retry AI in \d+s$/,
                });
                await retryButton.waitFor();
                if (!(await retryButton.isDisabled()))
                    errors.push('Cloud retry stayed enabled during cooldown');
                if (
                    await quick
                        .getByRole('button', {
                            name: 'Create offline review draft · no cloud AI',
                            exact: true,
                        })
                        .isDisabled()
                )
                    errors.push(
                        'Provider cooldown blocked explicit offline draft',
                    );
                if (
                    (await quick
                        .getByRole('textbox', {
                            name: 'Product or service description',
                            exact: true,
                        })
                        .inputValue()) !== syntheticBrief
                )
                    errors.push(
                        'Rate limit lost the original product description',
                    );
                await quick
                    .getByRole('button', {
                        name: 'Generate & add from description',
                        exact: true,
                    })
                    .waitFor();
                if (limitedAttempts !== 1)
                    errors.push(
                        'Cooldown automatically repeated cloud inference',
                    );
                await page.unroute('**/operator/products/from-brief');
                let savedProduct = {
                    id: '00000000-0000-4000-8000-999999999999',
                    name: 'KMJ Synthetic Service',
                    slug: 'kmj-synthetic-service',
                    status: 'sandbox',
                    lifecycle: 'planned',
                    category: 'industrial',
                    sort_order: 999,
                    is_public: false,
                    purchase_enabled: false,
                    licensing_enabled: false,
                    image_path: '/assets/brand/kmj-social-card.webp',
                    summary: 'Synthetic service summary',
                    content: {
                        offering_type: 'service',
                        headline: 'Synthetic service headline',
                        description: 'Synthetic complete service description',
                        features: ['Synthetic consultation'],
                        faqs: [
                            {
                                question: 'What is it?',
                                answer: 'Proposed consultation.',
                            },
                        ],
                        photo_prompt: 'Synthetic illustrative photo',
                        banner_prompt: 'Synthetic illustrative banner',
                        image_alt: 'KMJ brand artwork',
                    },
                };
                await page.route(
                    '**/operator/products/from-brief',
                    async (route) => {
                        const payload = route.request().postDataJSON();
                        if (payload.request_id !== firstRequestId)
                            errors.push('Prompt retry lost idempotency key');
                        await route.fulfill({
                            status: 201,
                            contentType: 'application/json',
                            body: JSON.stringify({
                                saved: true,
                                artwork: 'existing-brand-fallback',
                                product: savedProduct,
                            }),
                        });
                    },
                );
                await page.route('**/operator/products?*', async (route) => {
                    if (!route.request().headers()['x-inertia'])
                        return route.continue();
                    await route.fulfill({
                        status: 200,
                        contentType: 'application/json',
                        headers: { 'X-Inertia': 'true' },
                        body: JSON.stringify({
                            component: 'operator-products',
                            props: { previewProducts: [savedProduct] },
                            url: '/operator/products?create=1&syntheticCloud=1',
                            version: 'locked-ui-visual-fixture',
                            clearHistory: false,
                            encryptHistory: false,
                        }),
                    });
                });
                await quick
                    .getByRole('button', {
                        name: 'Generate & add from description',
                        exact: true,
                    })
                    .click();
                const generatedEntry = page
                    .locator('#product-manager form')
                    .filter({ hasText: 'KMJ Synthetic Service' });
                const populatedName = generatedEntry.getByRole('textbox', {
                    name: 'Name for KMJ Synthetic Service',
                    exact: true,
                });
                await populatedName.waitFor();
                if (
                    (await populatedName.inputValue()) !==
                    'KMJ Synthetic Service'
                )
                    errors.push(
                        'Saved identity did not populate the real editor',
                    );
                if (
                    (await generatedEntry
                        .getByRole('textbox', {
                            name: 'Full product description',
                            exact: true,
                        })
                        .inputValue()) !==
                    'Synthetic complete service description'
                )
                    errors.push(
                        'Saved content did not populate the real editor',
                    );
                if (
                    await section
                        .getByText('Manual form & artwork upload', {
                            exact: true,
                        })
                        .count()
                )
                    errors.push(
                        'A blank duplicate manual form remained after generation',
                    );
                await page.waitForFunction(() =>
                    Array.isArray(history.state?.page?.props?.previewProducts),
                );
                if (
                    (await page
                        .locator('form')
                        .filter({ hasText: 'KMJ Synthetic Service' })
                        .count()) !== 1
                )
                    errors.push(
                        'Two independent forms own the generated product',
                    );
                const currentPage = await page.evaluate(
                    () => history.state.page,
                );
                await page.route(
                    '**/operator/products/00000000-0000-4000-8000-999999999999',
                    async (route) => {
                        const payload = route.request().postDataJSON();
                        savedProduct = {
                            ...savedProduct,
                            summary: payload.summary,
                        };
                        await route.fulfill({
                            status: 200,
                            contentType: 'application/json',
                            headers: { 'X-Inertia': 'true' },
                            body: JSON.stringify({
                                ...currentPage,
                                props: {
                                    ...currentPage.props,
                                    previewProducts: [savedProduct],
                                    errors: {},
                                },
                            }),
                        });
                    },
                );
                await generatedEntry
                    .getByRole('textbox', {
                        name: 'Summary for KMJ Synthetic Service',
                        exact: true,
                    })
                    .fill('Owner edited summary');
                await generatedEntry
                    .getByRole('button', { name: 'Save', exact: true })
                    .click();
                await generatedEntry
                    .getByRole('button', { name: 'Save', exact: true })
                    .waitFor({ state: 'hidden' });
                const inventoryEntry = page
                    .locator('#product-manager form')
                    .filter({ hasText: 'KMJ Synthetic Service' });
                await inventoryEntry
                    .getByRole('button', { name: 'Edit', exact: true })
                    .click();
                if (
                    (await inventoryEntry
                        .getByRole('textbox', {
                            name: 'Summary for KMJ Synthetic Service',
                            exact: true,
                        })
                        .inputValue()) !== 'Owner edited summary'
                )
                    errors.push(
                        'Reopening the saved product restored stale generated fields',
                    );
                await page
                    .getByRole('button', { name: 'Close form', exact: true })
                    .click();
                if (
                    (await inventoryEntry
                        .getByRole('textbox', {
                            name: 'Summary for KMJ Synthetic Service',
                            exact: true,
                        })
                        .inputValue()) !== 'Owner edited summary'
                )
                    errors.push(
                        'Closing the prompt unmounted the saved product editor',
                    );
                await page
                    .getByRole('button', { name: 'New product', exact: true })
                    .click();
                await page
                    .getByRole('textbox', {
                        name: 'Product or service description',
                        exact: true,
                    })
                    .waitFor();
                if (
                    (await page
                        .getByText('Manual form & artwork upload', {
                            exact: true,
                        })
                        .count()) !== 1
                )
                    errors.push(
                        'Reopening the prompt left stale ownership state',
                    );
            }
            if (name === 'owner-developer') {
                const shell = page.locator('.owner-module-shell');
                if ((await shell.count()) !== 1)
                    errors.push(
                        'Verified owner developer page lost its locked shell',
                    );
                const appearance = await page
                    .locator('.owner-shared-page > section')
                    .first()
                    .evaluate((el) => ({
                        background: getComputedStyle(el).backgroundImage,
                        color: getComputedStyle(el).color,
                    }));
                if (!appearance.background.includes('rgb(11, 16, 22)'))
                    errors.push('Owner developer card theme drifted');
            }
            if (name === 'owner-command') {
                const views = page.getByRole('navigation', {
                    name: 'Command Center views',
                });
                await views
                    .getByRole('link', { name: 'Settings', exact: true })
                    .click();
                await page
                    .locator('#owner-settings')
                    .waitFor({ state: 'visible' });
                if (await page.locator('#commercial-orders').isVisible())
                    errors.push('Orders visible in settings');
                await views
                    .getByRole('link', { name: 'Orders & Payments' })
                    .click();
                await page
                    .locator('#commercial-orders')
                    .waitFor({ state: 'visible' });
                await views.getByRole('link', { name: 'Workspaces' }).click();
                await page
                    .locator('#commercial-orders')
                    .waitFor({ state: 'hidden' });

                await page
                    .getByRole('region', {
                        name: 'Owner task-first Command Center',
                    })
                    .waitFor();
                await page
                    .getByRole('link', {
                        name: 'Back to Enterprise Dashboard',
                    })
                    .waitFor();
                if ((await page.locator('.kmj-os-advanced').count()) !== 0)
                    errors.push(
                        'Command Center duplicated dashboard advanced controls',
                    );
            }
            if (name === 'super-admin') {
                const advanced = page.locator('.kmj-os-advanced');
                await advanced.locator(':scope > summary').click();
                if (!(await advanced.evaluate((node) => node.open)))
                    errors.push(
                        'Real dashboard advanced controls did not open',
                    );
                const card = await advanced
                    .locator('.kmj-admin-category')
                    .first()
                    .evaluate((node) => ({
                        background: getComputedStyle(node).backgroundImage,
                        radius: getComputedStyle(node).borderRadius,
                    }));
                if (
                    !card.background.includes('rgb(11, 16, 22)') ||
                    card.radius !== '11px'
                )
                    errors.push(
                        'Expanded dashboard controls drifted from the locked owner theme',
                    );
                if (
                    await page.evaluate(
                        () =>
                            document.documentElement.scrollWidth >
                            innerWidth + 1,
                    )
                )
                    errors.push('Expanded dashboard controls overflow');
                if (width === 390 || width === 1440)
                    await page.screenshot({
                        path: path.join(
                            out,
                            name + '-advanced-' + width + '.png',
                        ),
                        fullPage: true,
                    });
                await advanced.locator(':scope > summary').click();
            }
            if (name === 'canonical-devices') {
                // The owner's real screenshot exposed ellipsized device names.
                // Check the actual rendered component at every viewport width.
                const identity = await page
                    .locator('#codebridge-device-control article h3')
                    .first()
                    .evaluate((node) => {
                        const style = getComputedStyle(node);
                        return {
                            name: node.textContent?.trim() ?? '',
                            noWrap: style.whiteSpace === 'nowrap',
                            ellipsis: style.textOverflow === 'ellipsis',
                            overflow: node.scrollWidth > node.clientWidth + 1,
                        };
                    });
                if (
                    identity.name !== 'Synthetic preview desktop' ||
                    identity.noWrap ||
                    identity.ellipsis ||
                    identity.overflow
                ) {
                    errors.push(
                        'CodeBridge device name clipped at width ' +
                            width +
                            ': ' +
                            JSON.stringify(identity),
                    );
                }
            }
            if (name === 'owner-devices' || name === 'canonical-devices') {
                await page
                    .getByRole('heading', {
                        name:
                            name === 'canonical-devices'
                                ? 'KMJ CodeBridge'
                                : 'CodeBridge Control Center',
                        exact: true,
                    })
                    .waitFor();
            } else
                await page
                    .locator(
                        name === 'landing'
                            ? 'h1'
                            : name === 'owner-ops'
                              ? '.owner-module-main h1'
                              : name === 'owner-command'
                                ? '[aria-label="Owner task-first Command Center"] h1'
                                : '.owner-main h1',
                    )
                    .waitFor();
            if (
                [
                    'super-admin',
                    'owner-command',
                    'owner-ops',
                    'owner-products',
                    'owner-devices',
                ].includes(name)
            ) {
                const theme = await page
                    .locator('.owner-main')
                    .first()
                    .evaluate((main) => {
                        const title = main.querySelector('h1');
                        const root = main.closest('.owner-lock');
                        const panel = main.querySelector(
                            '.owner-panel, .kmj-admin-metric, [data-slot="card"]:not(.owner-admin-hero)',
                        );
                        return {
                            base: root && getComputedStyle(root).fontSize,
                            heading:
                                title &&
                                parseFloat(getComputedStyle(title).fontSize),
                            radius:
                                panel &&
                                getComputedStyle(panel).borderTopLeftRadius,
                            inset: (
                                title?.closest(
                                    '.owner-hero, .owner-admin-hero, #command-center',
                                ) ?? main
                            ).getBoundingClientRect().left,
                        };
                    });
                const inset = width <= 700 ? 10 : width <= 1000 ? 223 : 256;
                if (
                    theme.base !== '13px' ||
                    !theme.heading ||
                    Math.abs(
                        theme.heading -
                            Math.max(23, Math.min(34, width * 0.022)),
                    ) > 0.1 ||
                    (theme.radius && theme.radius !== '11px') ||
                    Math.abs(theme.inset - inset) > 1
                ) {
                    errors.push(
                        'Owner locked theme drift ' + JSON.stringify(theme),
                    );
                }
            }
            if (
                width >= 1170 &&
                ['owner-products', 'owner-ops', 'owner-devices'].includes(name)
            ) {
                const tabs = page
                    .getByRole('navigation', { name: 'Super Admin modules' })
                    .locator('[aria-label="Available admin sections"]');
                const active = tabs.locator('a[aria-current="page"]');
                if ((await active.count()) !== 1) {
                    errors.push('Current admin module tab missing');
                } else {
                    const clipped = await active.evaluate((element) => {
                        const viewport = element.closest(
                            '[aria-label="Available admin sections"]',
                        );
                        if (!viewport) return true;
                        const tab = element.getBoundingClientRect();
                        const region = viewport.getBoundingClientRect();
                        return (
                            tab.left < region.left - 1 ||
                            tab.right > region.right + 1
                        );
                    });
                    if (clipped)
                        errors.push('Active admin module tab is clipped');
                }
            }
            // Horizontal carousels can keep valid lazy images outside the
            // viewport. Decode every asset before checking failures so that
            // off-screen, unrequested images are not counted as broken.
            const broken = await page
                .locator('img')
                .evaluateAll(async (images) => {
                    for (const image of images) image.loading = 'eager';
                    const decoded = await Promise.allSettled(
                        images.map((image) => image.decode()),
                    );
                    return images
                        .filter(
                            (image, index) =>
                                decoded[index]?.status === 'rejected' ||
                                !image.complete ||
                                image.naturalWidth === 0,
                        )
                        .map((image) => image.getAttribute('src'));
                });
            const overflow = await page.evaluate(
                () => document.documentElement.scrollWidth > innerWidth + 1,
            );
            if (name === 'landing') {
                // Previous fixture was signed in and never displayed the
                // public Login / Register CTAs. Check actual rendered bounds.
                const account = await page.evaluate(() => {
                    const shell = document.querySelector('.locked-landing');
                    const login = document.querySelector(
                        '.lock-auth .lock-auth-login',
                    );
                    const register = document.querySelector(
                        '.lock-auth .lock-auth-register',
                    );
                    const paused = document.querySelector(
                        '.lock-auth .lock-registration-paused',
                    );
                    const rect = (el) => {
                        if (!el) return null;
                        const r = el.getBoundingClientRect();
                        const style = getComputedStyle(el);
                        return {
                            left: r.left,
                            right: r.right,
                            width: r.width,
                            height: r.height,
                            visible:
                                style.display !== 'none' &&
                                style.visibility !== 'hidden' &&
                                r.width > 0 &&
                                r.height > 0,
                        };
                    };
                    return {
                        shell: rect(shell),
                        viewportWidth: document.documentElement.clientWidth,
                        login: rect(login),
                        register: rect(register),
                        paused: rect(paused),
                        loginHref: login?.getAttribute('href'),
                        registerHref: register?.getAttribute('href'),
                        pausedText: paused?.textContent?.trim(),
                    };
                });
                const withinViewport = (rect) =>
                    !!rect &&
                    rect.visible &&
                    rect.left >= -1 &&
                    rect.right <= width + 1;
                if (
                    !withinViewport(account.login) ||
                    account.loginHref !== '/login'
                )
                    errors.push(
                        'Signed-out Login CTA missing or outside viewport',
                    );
                if (account.register || account.registerHref)
                    errors.push(
                        'Registration link exposed while verification mail is unavailable',
                    );
                if (
                    !withinViewport(account.paused) ||
                    account.pausedText !== 'Registration paused'
                )
                    errors.push(
                        'Paused-registration status missing or outside viewport',
                    );
                if (
                    !withinViewport(account.shell) ||
                    Math.abs(account.shell.width - account.viewportWidth) > 1 ||
                    Math.abs(account.shell.left) > 1
                )
                    errors.push('Landing canvas must fill the viewport width');
                const expected = [
                    'Our Flagship Products',
                    'What We Build',
                    'A Complete and Connected Ecosystem',
                    'Industries We Serve',
                    'Our Roadmap',
                ];
                const headings = await page.locator('h2').allTextContents();
                let previous = -1;
                for (const heading of expected) {
                    const index = headings.indexOf(heading);
                    if (index <= previous)
                        errors.push('Missing or reordered section: ' + heading);
                    previous = index;
                }
                if (await page.locator('.lock-kristi-box').count())
                    errors.push('Kristi must start collapsed');
                await page
                    .getByRole('button', { name: 'Ask Kristi', exact: true })
                    .click();
                await page
                    .getByRole('button', {
                        name: 'Licensing & pricing',
                        exact: true,
                    })
                    .click();
                if (
                    !(
                        await page
                            .locator('.lock-kristi-box')
                            .getByRole('status')
                            .innerText()
                    ).includes('Licensing Hub')
                )
                    errors.push('Kristi guidance failed');
                await page
                    .getByRole('textbox', { name: 'Ask Kristi', exact: true })
                    .fill('technical support');
                await page
                    .getByRole('button', { name: 'Send message', exact: true })
                    .click();
                if (
                    !(
                        await page
                            .locator('.lock-kristi-box')
                            .getByRole('status')
                            .innerText()
                    ).includes('Visit support')
                )
                    errors.push(
                        'Typed technical support selected the wrong topic',
                    );
                const overview = page.getByRole('button', {
                    name: 'Company overview',
                });
                await overview.click();
                await page
                    .getByRole('dialog', { name: 'Company overview' })
                    .waitFor();
                await page.keyboard.press('Escape');
                await page
                    .getByRole('dialog', { name: 'Company overview' })
                    .waitFor({ state: 'hidden' });
                if (
                    !(await overview.evaluate(
                        (element) => element === document.activeElement,
                    ))
                )
                    errors.push(
                        'Company overview did not restore keyboard focus',
                    );
                await page
                    .getByRole('button', { name: 'Close Kristi', exact: true })
                    .click();
                await page
                    .getByRole('button', {
                        name: 'Ask Kristi',
                        exact: true,
                    })
                    .click();
                await page
                    .getByRole('button', { name: 'Close Kristi', exact: true })
                    .click();
            } else if (name === 'super-admin') {
                // Canonical URL is required; a preview silently serving the
                // guest landing at this path must never satisfy visual QA.
                const ownerShell = await page
                    .locator('.owner-lock')
                    .boundingBox();
                const availableWidth = await page.evaluate(
                    () => document.documentElement.clientWidth,
                );
                if (
                    !ownerShell ||
                    Math.abs(ownerShell.x) > 1 ||
                    Math.abs(ownerShell.width - availableWidth) > 1
                )
                    errors.push(
                        'Owner Command OS must fill the viewport width',
                    );
                await page.keyboard.press('Control+k');
                await page.getByRole('dialog').waitFor();
                await page
                    .getByRole('textbox', {
                        name: 'Search owner workspaces and catalog products',
                    })
                    .fill('payment');
                if (
                    !(await page.getByRole('dialog').innerText()).includes(
                        'Orders & Payments',
                    )
                )
                    errors.push('Command search failed');
                const picker = page.getByRole('dialog');
                await picker.getByRole('textbox').fill('kmj-codebridge');
                const product = picker
                    .getByRole('link')
                    .filter({ hasText: 'Catalog product' });
                if (
                    (await product.count()) !== 1 ||
                    (await product.getAttribute('href')) !==
                        '/operator/products?product=kmj-codebridge'
                )
                    errors.push(
                        'Product search lost the selected catalog editor',
                    );
                if (
                    await page
                        .locator('.owner-stat')
                        .filter({ hasText: /NaN|undefined/ })
                        .count()
                )
                    errors.push('Invalid owner snapshot amount');

                await page.keyboard.press('Escape');
                await page.getByRole('dialog').waitFor({ state: 'hidden' });
                if (width <= 390) {
                    await page
                        .getByRole('button', {
                            name: 'Toggle owner navigation',
                        })
                        .click();
                    await page
                        .getByRole('navigation', { name: 'BUSINESS' })
                        .waitFor({ state: 'visible' });
                    await page.keyboard.press('Escape');
                }
            }
            if (name === 'owner-devices') {
                if (
                    (await page
                        .locator(
                            '.owner-sidebar a[aria-current="page"][href="/services/kmj-codebridge#codebridge-device-control"]',
                        )
                        .count()) !== 1
                )
                    errors.push(
                        'CodeBridge owner plan lost its active sidebar link',
                    );
                if (
                    (await page
                        .getByRole('heading', {
                            name: 'CodeBridge Control Center',
                            exact: true,
                        })
                        .count()) !== 1
                )
                    errors.push('Owner CodeBridge controls missing');
                if (
                    await page
                        .getByRole('textbox', {
                            name: 'Search devices and projects',
                        })
                        .count()
                )
                    errors.push(
                        'Owner summary duplicated interactive device search',
                    );
                await page
                    .getByRole('region', {
                        name: 'Synthetic preview organization device summary',
                    })
                    .waitFor();
                await page
                    .getByText('Synthetic preview desktop', { exact: true })
                    .waitFor();
                if (
                    (await page
                        .getByRole('link', {
                            name: 'CodeBridge Control Center',
                            exact: true,
                        })
                        .getAttribute('href')) !==
                    '/services/kmj-codebridge#codebridge-device-control'
                )
                    errors.push('Owner summary lost canonical device link');
            }
            if (name === 'canonical-devices') {
                if (
                    (await page
                        .getByRole('heading', {
                            name: 'Device Control Center',
                            exact: true,
                        })
                        .count()) !== 1
                )
                    errors.push('Real device control component missing');
                const search = page.getByRole('textbox', {
                    name: 'Search devices and projects',
                });
                await search.fill('no-such-preview-device');
                if (
                    !(await page
                        .getByText('No devices match these filters.', {
                            exact: true,
                        })
                        .isVisible())
                )
                    errors.push('Device search failed');
                await search.fill('');
                await page
                    .getByRole('button', {
                        name: 'Details & diagnose',
                        exact: true,
                    })
                    .click();
                if (
                    (await page
                        .getByRole('button', {
                            name: 'Hide details',
                            exact: true,
                        })
                        .getAttribute('aria-expanded')) !== 'true'
                )
                    errors.push('Device details did not open');
                await page.evaluate(() => {
                    window.location.hash = 'overview';
                });
                await page
                    .getByRole('textbox', {
                        name: 'Search devices and projects',
                    })
                    .waitFor({ state: 'hidden' });
                await page.evaluate(() => {
                    window.location.hash = 'codebridge-device-control';
                });
                await page
                    .getByRole('textbox', {
                        name: 'Search devices and projects',
                    })
                    .waitFor({ state: 'visible' });
                await page.evaluate(() => {
                    window.location.hash = '';
                });
                await page
                    .getByRole('textbox', {
                        name: 'Search devices and projects',
                    })
                    .waitFor({ state: 'hidden' });
                await page.evaluate(() => {
                    window.location.hash = 'codebridge-device-control';
                });
                await page
                    .getByRole('textbox', {
                        name: 'Search devices and projects',
                    })
                    .waitFor({ state: 'visible' });
            }
            if (name === 'owner-ai-providers') {
                // Real React + Inertia page with synthetic owner data. No
                // external account login, API keys or billable model calls.
                if (
                    (await page
                        .getByRole('heading', {
                            name: 'Connect an AI provider',
                            exact: true,
                        })
                        .count()) !== 1
                ) {
                    errors.push('AI Provider quick-connect hub missing');
                }
                if (
                    (await page.locator('.kmj-ai-managed-provider').count()) !==
                    2
                ) {
                    errors.push('Synthetic provider summaries not rendered');
                }
                const managed = page
                    .locator('.kmj-ai-managed-provider')
                    .first();
                if (
                    (await page.locator('#ai-provider-key-form').count()) !== 0
                ) {
                    errors.push(
                        'Manual key form shown before provider selection',
                    );
                }
                if (
                    (await page
                        .getByRole('button', {
                            name: 'Connect another provider using an API key',
                        })
                        .count()) !== 1
                ) {
                    errors.push('Manual provider setup launcher missing');
                }
                if (
                    (await managed
                        .locator('input[type="password"]')
                        .count()) !== 0
                ) {
                    errors.push('Replace key leaked into collapsed summary');
                }
                // Suppress external navigation only in this visual QA fixture.
                // The real production anchor is unchanged and keeps its
                // official href, new-tab and noreferrer properties.
                await page.evaluate(() => {
                    const link = document.querySelector(
                        'a[href="https://console.groq.com/keys"]',
                    );
                    link?.addEventListener(
                        'click',
                        (event) => event.preventDefault(),
                        { once: true },
                    );
                });
                await page
                    .getByRole('link', { name: 'Connect Groq', exact: true })
                    .click();
                await page
                    .getByRole('heading', { name: 'Finish Groq connection' })
                    .waitFor({ state: 'visible' });
                if (
                    (await page
                        .locator('.kmj-ai-key-card[data-selected="true"]')
                        .count()) !== 1
                ) {
                    errors.push('Chosen provider card not highlighted');
                }
                if (
                    (await page
                        .locator('#ai-provider-key-form select')
                        .first()
                        .inputValue()) !== 'groq'
                ) {
                    errors.push('Official key connection not preselected');
                }
                const focused = await page.evaluate(() => {
                    const keyInput = document.querySelector(
                        '#ai-provider-key-form input[type="password"]',
                    );
                    return keyInput === document.activeElement;
                });
                if (!focused) {
                    errors.push('Guided key input did not receive focus');
                }
                // Synthetic, never-submitted draft must not survive provider
                // switching or leak into a different provider's key form.
                const secretInput = page.locator(
                    '#ai-provider-key-form input[type="password"]',
                );
                await secretInput.fill('synthetic-not-a-real-credential');
                await page.evaluate(() => {
                    const link = document.querySelector(
                        'a[href="https://aistudio.google.com/apikey"]',
                    );
                    link?.addEventListener(
                        'click',
                        (event) => event.preventDefault(),
                        { once: true },
                    );
                });
                await page
                    .getByRole('link', { name: 'Connect Gemini', exact: true })
                    .click();
                await page
                    .getByRole('heading', {
                        name: 'Finish Google Gemini connection',
                    })
                    .waitFor({ state: 'visible' });
                if ((await secretInput.inputValue()) !== '') {
                    errors.push('Key persisted across provider cards');
                }
                await secretInput.fill('synthetic-second-draft-key');
                await page
                    .locator('#ai-provider-key-form select')
                    .first()
                    .selectOption('mistral');
                if ((await secretInput.inputValue()) !== '') {
                    errors.push('Key persisted across manual preset change');
                }
                if (
                    (await page
                        .locator('.kmj-ai-key-card[data-selected="true"]')
                        .count()) !== 0
                ) {
                    errors.push('Stale guided selection after manual change');
                }
                await page
                    .getByRole('button', { name: 'Close key setup' })
                    .click();
                if (
                    (await page.locator('#ai-provider-key-form').count()) !== 0
                ) {
                    errors.push('Key wizard not closed on request');
                }
                if (
                    (await page
                        .locator('.kmj-ai-key-card[data-selected="true"]')
                        .count()) !== 0
                ) {
                    errors.push('Stale provider selection after closing');
                }
                await managed
                    .getByRole('button', { name: 'Manage settings' })
                    .click();
                if (
                    (await managed
                        .getByRole('button', { name: 'Hide settings' })
                        .getAttribute('aria-expanded')) !== 'true'
                ) {
                    errors.push('Manage settings did not expand');
                }
                if (
                    (await managed
                        .locator('input[type="password"]')
                        .count()) !== 0
                ) {
                    errors.push('Advanced key replacement not concealed');
                }
                await managed
                    .getByRole('button', { name: 'Replace API key' })
                    .click();
                if (
                    (await managed
                        .locator('input[type="password"]')
                        .count()) !== 1
                ) {
                    errors.push('Explicit replace-key control did not expand');
                }
                // Cancellation and collapse must discard unsubmitted secrets.
                const replacementInput = managed.locator(
                    'input[type="password"]',
                );
                await replacementInput.fill('synthetic-replacement-draft');
                await managed
                    .getByRole('button', { name: 'Cancel key replacement' })
                    .click();
                await managed
                    .getByRole('button', { name: 'Replace API key' })
                    .click();
                if ((await replacementInput.inputValue()) !== '') {
                    errors.push('Cancelled replacement key was retained');
                }
                await replacementInput.fill('synthetic-collapse-draft');
                await managed
                    .getByRole('button', { name: 'Hide settings' })
                    .click();
                await managed
                    .getByRole('button', { name: 'Manage settings' })
                    .click();
                if (
                    (await managed
                        .locator('input[type="password"]')
                        .count()) !== 0
                ) {
                    errors.push('Collapsed settings retained replacement key');
                }
                if (
                    (await page
                        .locator('.kmj-ai-admission-summary')
                        .count()) !== 2
                ) {
                    errors.push('Free model admission summary missing');
                }
            }
            if (name === 'owner-ops') {
                const views = page.getByRole('navigation', {
                    name: 'System views',
                });
                for (const link of await views.getByRole('link').all()) {
                    await link.click();
                    const target = await link.getAttribute('href');
                    await page.locator(target).waitFor({ state: 'visible' });
                    if (
                        (await page
                            .locator('.owner-section:visible')
                            .count()) !== 1
                    )
                        errors.push('System views must be isolated');
                }
                await views
                    .getByRole('link', { name: 'System health' })
                    .click();
                await page
                    .locator('#owner-readiness')
                    .waitFor({ state: 'visible' });

                if (
                    (await page
                        .getByRole('heading', {
                            name: 'KMJ Ops Command Center',
                            exact: true,
                        })
                        .count()) !== 1
                )
                    errors.push('Real Operations component missing');
                if (
                    (await page
                        .locator('aside[aria-label="Owner navigation"]')
                        .count()) !== 1
                )
                    errors.push('Shared owner sidebar missing');
                if (
                    (await page
                        .locator('.owner-sidebar [aria-current="page"]')
                        .count()) !== 1
                )
                    errors.push('Exactly one current owner module required');
                if (
                    (await page
                        .getByRole('navigation', {
                            name: 'Super Admin modules',
                        })
                        .count()) !== 1
                )
                    errors.push('Real Operations module tabs missing');
                if (
                    (await page
                        .getByText('My workspace', { exact: true })
                        .count()) > 0
                )
                    errors.push(
                        'Old customer workspace leaked into owner page',
                    );
                if (width <= 390) {
                    await page
                        .getByRole('button', {
                            name: 'Open owner navigation',
                        })
                        .click();
                    await page
                        .getByRole('button', {
                            name: 'Close owner navigation',
                        })
                        .waitFor({ state: 'visible' });
                    await page
                        .getByRole('navigation', { name: 'OPERATIONS' })
                        .waitFor({ state: 'visible' });
                    await page.keyboard.press('Escape');
                    await page
                        .getByRole('navigation', { name: 'OPERATIONS' })
                        .waitFor({ state: 'hidden' });
                    if (
                        !(await page
                            .getByRole('button', {
                                name: 'Open owner navigation',
                            })
                            .evaluate(
                                (button) => button === document.activeElement,
                            ))
                    )
                        errors.push(
                            'Owner mobile menu Escape focus not restored',
                        );
                }
            }
            if (name === 'landing') {
                await page.reload({ waitUntil: 'networkidle' });
                await page.setViewportSize({
                    width,
                    height: await page.evaluate(
                        () => document.documentElement.scrollHeight,
                    ),
                });
            }
            if (overflow && name === 'owner-products') {
                errors.push(
                    'Overflow elements: ' +
                        JSON.stringify(
                            await page.evaluate(() =>
                                [...document.querySelectorAll('main *')]
                                    .filter(
                                        (element) =>
                                            element.getBoundingClientRect()
                                                .right >
                                            innerWidth + 1,
                                    )
                                    .slice(0, 8)
                                    .map((element) => ({
                                        tag: element.tagName,
                                        class: element.className,
                                        right: Math.round(
                                            element.getBoundingClientRect()
                                                .right,
                                        ),
                                    })),
                            ),
                        ),
                );
            }
            const screenshot = path.join(out, `${name}-${width}.png`);
            await page.screenshot({ path: screenshot, fullPage: true });
            results.push({
                page: name,
                width,
                http: response.status(),
                broken,
                overflow,
                errors,
                screenshot,
                pass:
                    response.status() === 200 &&
                    !broken.length &&
                    !overflow &&
                    !errors.length,
            });
            await page.close();
        }
} finally {
    await browser.close();
}
await writeFile(
    path.join(out, 'verification.json'),
    JSON.stringify(
        { mode: 'local-real-components-synthetic-data', results },
        null,
        2,
    ),
);
console.log(JSON.stringify(results, null, 2));
if (results.some((r) => !r.pass)) process.exitCode = 1;
