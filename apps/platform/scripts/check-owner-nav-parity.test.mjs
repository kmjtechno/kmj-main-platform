import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

// Guards the owner navigation against drift: the dashboard sidebar
// (operator-command-os) and the module shell (owner-module-shell) keep
// separate lists, and a label pointing at different pages in each caused the
// "Communication opens the wrong page" bug.
const read = (path) => readFileSync(new URL(path, import.meta.url), 'utf8');
const dashboard = read('../resources/js/components/operator-command-os.tsx');
const shell = read('../resources/js/layouts/owner-module-shell.tsx');

const dashboardItems = new Map(
    [...dashboard.matchAll(/\[\s*'([^']+)',\s*'([^']+)',\s*\w+,?\s*\]/g)].map(
        (m) => [m[1], m[2]],
    ),
);
const shellItems = new Map(
    [...shell.matchAll(/label:\s*'([^']+)',\s*href:\s*'([^']+)'/g)].map((m) => [
        m[1],
        m[2],
    ]),
);

// On /super-admin the revenue panel is an in-page anchor.
const normalise = (href) => href.replace('/super-admin#', '#');

void test('labels present in both navs point to the same destination', () => {
    const shared = [...dashboardItems.keys()].filter((l) => shellItems.has(l));
    assert.ok(shared.length >= 15, 'expected the shared owner nav labels');
    for (const label of shared) {
        assert.equal(
            normalise(shellItems.get(label)),
            normalise(dashboardItems.get(label)),
            `${label} differs between dashboard and module shell`,
        );
    }
});

void test('both owner navs separate Mailbox from Mail Engine', () => {
    for (const items of [dashboardItems, shellItems]) {
        assert.equal(items.get('KMJ Mailbox'), '/operator/mail');
        assert.equal(items.get('KMJ Mail Engine'), '/operator/mail-engine');
        assert.equal(items.has('Communication (Mail)'), false);
    }
});

void test('revenue anchor targets a page that owns it', () => {
    assert.match(dashboard, /id="owner-revenue"/);
    assert.equal(
        shellItems.get('Revenue & Analytics'),
        '/super-admin#owner-revenue',
    );
});

void test('owner shortcuts distinguish the relay from individual product settings', () => {
    for (const items of [dashboardItems, shellItems]) {
        assert.equal(items.get('OmniDesk Relay'), '/operator/omnidesk/relay');
        assert.equal(
            items.get('Cinema product settings'),
            '/operator/products?product=kmj-cinema-platform',
        );
        assert.equal(
            items.get('Calibration product settings'),
            '/operator/products?product=kmj-calibration-pro',
        );
    }
});

void test('owner modules leave the main landmark to the shell', () => {
    assert.match(shell, /<main id="owner-main"/);
    for (const path of [
        '../resources/js/pages/operator-codebridge-owner.tsx',
        '../resources/js/pages/operator-directory.tsx',
        '../resources/js/pages/operator-payments.tsx',
        '../resources/js/pages/operator-products.tsx',
        '../resources/js/pages/operator-omnidesk-relay.tsx',
        '../resources/js/pages/operator-kristi-mobile.tsx',
        '../resources/js/pages/operator-order-quote.tsx',
        '../resources/js/components/modelfabric/routing-overview.tsx',
    ]) {
        assert.doesNotMatch(read(path), /<main\b|role="main"/, path);
    }
});

void test('both payment URL grids can shrink beside Copy', () => {
    const guide = read('../resources/js/components/webhook-setup-guide.tsx');
    const grids = guide.match(
        /<dl className="mt-2 grid min-w-0 grid-cols-1 gap-2"/g,
    );
    assert.equal(grids?.length, 2);
    assert.match(guide, /inline-flex min-h-9 shrink-0/);
});

void test('settings opens a dedicated directory and keeps the personal profile accessible', () => {
    for (const items of [dashboardItems, shellItems])
        assert.equal(
            items.get('Settings & Configuration'),
            '/operator#owner-settings',
        );
    const settings = read('../resources/js/components/owner-settings.tsx');
    assert.match(settings, /\/settings\/profile/);
    assert.match(settings, /\/operator\/mail-engine/);
    assert.doesNotMatch(settings, /router\.(put|post|delete|patch)\(/);
});

void test('every operations view has a unique destination in both navigation menus', () => {
    const ops = read('../resources/js/pages/operator-ops.tsx');
    const tabs = read('../resources/js/components/owner-sections.tsx');
    const ids = [...tabs.matchAll(/\['([\w-]+)', '/g)].map((match) => match[1]);
    assert.equal(new Set(ids).size, 8);
    for (const id of ids) {
        assert.equal(ops.split('id="' + id + '"').length, 2, id);
        assert.ok(ops.includes("active !== '" + id + "'"), id);
        for (const menu of [dashboard, shell])
            assert.ok(menu.includes('/operator/ops#' + id), id);
    }
});

void test('payment views preserve guided setup and isolate evidence', () => {
    const source = read('../resources/js/pages/operator-payments.tsx');
    for (const id of [
        'payment-overview',
        'payment-setup',
        'payment-webhooks',
        'payment-settlement',
        'payment-evidence',
        'payment-catalog',
    ]) {
        assert.equal(source.split('id="' + id + '"').length, 2);
        assert.ok(source.includes("view !== '" + id + "'"));
    }
    for (const anchor of [
        'gateway-',
        'webhook-setup',
        'sandbox-settlement-evidence',
        'product-revenue-readiness',
    ])
        assert.ok(source.includes("'" + anchor + "'"));
});

void test('preserved directory navigation scopes bulk selection to the current results', () => {
    const page = read('../resources/js/pages/operator-directory.tsx');
    const scope = page.slice(
        page.indexOf('const resultKey ='),
        page.indexOf('function DirectoryResults'),
    );
    for (const field of [
        'filters.users_q',
        'filters.users_status',
        'filters.orgs_q',
        'users.current_page',
        'organizations.current_page',
        'user.id',
        'user.is_platform_owner',
    ])
        assert.ok(scope.includes(field), field);
    assert.match(scope, /<DirectoryResults key=\{resultKey\}/);
    assert.ok(
        page.indexOf('const [selectedIds, setSelectedIds]') >
            page.indexOf('function DirectoryResults'),
    );
    assert.match(page, /const ids = \[\.\.\.selectedVisibleIds\]/);
});

void test('catalog filters hide keyed editors without discarding unsaved forms', () => {
    const manager = read(
        '../resources/js/components/operator-product-manager.tsx',
    );
    assert.ok(manager.includes('orderedProducts.map((product)'));
    assert.ok(manager.includes('key={product.id}'));
    assert.ok(manager.includes('hidden={!shown.has(product)}'));
    assert.ok(!manager.includes('shown.map((product)'));
});
