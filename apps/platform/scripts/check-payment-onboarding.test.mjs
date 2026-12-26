import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) => readFileSync(new URL(path, import.meta.url), 'utf8');

void test('both payment providers have explicit, opt-in dashboard onboarding', () => {
    const guide = read(
        '../resources/js/components/payment-gateway-onboarding.tsx',
    );
    assert.match(
        guide,
        /https:\/\/dashboard\.razorpay\.com\/app\/account-settings/,
    );
    assert.match(
        guide,
        /https:\/\/merchant\.cashfree\.com\/merchant\/pg#api-key/,
    );
    assert.match(guide, /selected\?\.storage_ready/);
    assert.match(guide, /gateway-settings-\$\{provider\}/);
    assert.match(guide, /target="_blank"/);
    assert.match(guide, /rel="noopener noreferrer"/);
});

void test('gateway setup is sandbox-only and publishes only the KMJ-owned webhook receiver', () => {
    const guide = read(
        '../resources/js/components/payment-gateway-onboarding.tsx',
    );
    const server = read('../app/Services/Payments/PaymentGatewayReadiness.php');
    const routes = read('../routes/payments-console.php');
    assert.match(guide, /live checkout locked/i);
    assert.match(guide, /does not prove webhook delivery/i);
    assert.match(guide, /Use only the KMJ webhook URL/i);
    assert.match(guide, /Never\s+substitute\s+an\s+arbitrary\s+URL/i);
    assert.match(
        read('../resources/js/pages/operator-payments.tsx'),
        /webhook_receiver_url/,
    );
    assert.match(
        server,
        /'webhook_receiver_url' => url\('\/webhooks\/payments\/'\.\$provider\)/,
    );
    assert.match(server, /'live_charging_enabled' => false/);
    assert.match(routes, /'environment' => \['required', 'in:sandbox'\]/);
    assert.doesNotMatch(routes, /Route::post\('payments\/webhooks\//);
});

void test('keys remain encrypted and owner access and validation stay mandatory', () => {
    const view = read(
        '../resources/js/components/operator-payment-settings.tsx',
    );
    const routes = read('../routes/payments-console.php');
    const vault = read(
        '../app/Services/Payments/OwnerPaymentGatewaySettings.php',
    );
    assert.match(view, /useForm\(/);
    assert.match(view, /type=\{/);
    assert.match(routes, /PlatformOwnerAccess/);
    assert.match(routes, /'password.confirm'/);
    assert.match(routes, /in:sandbox/);
    assert.match(vault, /Crypt::encryptString/);
    assert.match(vault, /Razorpay test keys only/);
});

void test('owner sandbox connection is explicit, rate limited and never charges money', () => {
    const probe = read(
        '../app/Services/Payments/PaymentGatewaySandboxProbe.php',
    );
    const page = read(
        '../resources/js/components/payment-gateway-onboarding.tsx',
    );
    const routes = read('../routes/payments-console.php');
    assert.match(routes, /test-connection/);
    assert.match(routes, /middleware\('throttle:3,10'\)/);
    assert.match(routes, /PlatformOwnerAccess/);
    assert.match(page, /Test Connection/);
    assert.match(page, /!keysSaved/);
    assert.match(page, /test_phone/);
    assert.match(probe, /sandboxCredentialSnapshot\(/);
    assert.match(probe, /RazorpaySandboxOrderClient/);
    assert.match(probe, /CashfreeSandboxOrderClient/);
    assert.match(probe, /'INR'/);
    assert.match(probe, /'charged' => false/);
    assert.match(probe, /'entitlement_issued' => false/);
    assert.doesNotMatch(probe, /rzp_live_/);
});

void test('one active merchant drives both guided steps and encrypted credential entry', () => {
    const page = read('../resources/js/pages/operator-payments.tsx');
    const wizard = read(
        '../resources/js/components/payment-gateway-onboarding.tsx',
    );
    const vault = read(
        '../resources/js/components/operator-payment-settings.tsx',
    );
    assert.match(page, /onProviderChange=\{setSelectedProvider\}/);
    assert.match(page, /selectedProvider=\{selectedProvider\}/);
    assert.match(wizard, /onProviderChange\(id\)/);
    assert.match(vault, /gatewaySettings\.find\(/);
    assert.doesNotMatch(vault, /gatewaySettings\.map\(/);
    assert.match(page, /Other payment options \(planned, not integrated\)/);
    assert.match(
        page,
        /gateway\.id === 'razorpay'\s*\|\|\s*gateway\.id === 'cashfree'/,
    );
    assert.match(
        page,
        /gateway\.id !== 'razorpay'\s*&&\s*gateway\.id !== 'cashfree'/,
    );
});

void test('Laravel route bootstrap avoids no-op global exception imports', () => {
    const routes = read('../routes/payments-console.php');
    assert.doesNotMatch(
        routes,
        /^use (DomainException|InvalidArgumentException);$/m,
    );
    assert.match(routes, /catch \(DomainException\|InvalidArgumentException\)/);
});

void test('server-only sandbox errors are safely narrowed without modifying test order payload', () => {
    const wizard = read(
        '../resources/js/components/payment-gateway-onboarding.tsx',
    );
    assert.match(wizard, /'sandbox_probe' in probe\.errors/);
    assert.match(wizard, /typeof probe\.errors\.sandbox_probe === 'string'/);
    assert.match(wizard, /sandboxProbeError/);
    assert.doesNotMatch(wizard, /\{probe\.errors\.sandbox_probe\}/);
    assert.match(wizard, /useForm<\{\s+test_phone: string;/);
    assert.match(wizard, /currency: 'INR' \| 'USD';/);
    assert.match(wizard, /sandbox_probe\?: string;\s+\}>/);
    assert.match(wizard, /test_phone: ''/);
});

void test('guided setup links the owner to the webhook secret generator', () => {
    const guide = read(
        '../resources/js/components/payment-gateway-onboarding.tsx',
    );
    const page = read('../resources/js/pages/operator-payments.tsx');
    assert.match(guide, /href="#webhook-setup"/);
    assert.match(guide, /Generate webhook secret/);
    assert.match(page, /id="webhook-setup"/);
});
