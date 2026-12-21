import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) => readFileSync(new URL(path, import.meta.url), 'utf8');

void test('popular payment gateway catalog includes 6 India and global gateways with fail-closed sandbox guards', () => {
    const php = read(
        '../app/Services/Payments/PopularPaymentGatewayCatalog.php',
    );
    const ts = read('../resources/js/lib/popular-payment-gateways.ts');
    const card = read(
        '../resources/js/components/payments/PaymentGatewayQuickSetupCard.tsx',
    );

    for (const id of [
        'razorpay',
        'cashfree',
        'stripe',
        'paypal',
        'phonepe',
        'payu',
    ]) {
        assert.match(php, new RegExp(`'${id}'`));
        assert.match(ts, new RegExp(`'${id}'`));
    }

    assert.match(php, /'live_charging_enabled' => false/);
    assert.match(php, /verifyStripeWebhook/);
    assert.match(php, /verifyPhonePeWebhook/);
    assert.match(php, /verifyPayUHash/);
    assert.match(card, /Live Checkout Locked/);
    assert.match(card, /target="_blank"/);
    assert.match(card, /rel="noopener noreferrer"/);
});
