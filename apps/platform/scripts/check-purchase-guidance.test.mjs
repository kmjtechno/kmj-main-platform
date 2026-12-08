import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { orderProgress } from '../resources/js/lib/order-progress.ts';

void test('every order status has a plain-language label and next step', () => {
    assert.equal(orderProgress('requested').step, 1);
    assert.equal(orderProgress('confirmed').step, 2);
    assert.equal(orderProgress('cancelled').label, 'Cancelled');
    assert.match(orderProgress('confirmed').message, /dashboard/);
    assert.equal(orderProgress('weird').label, 'weird');
});

void test('purchase page explains the path and no longer uses internal jargon', () => {
    const page = readFileSync(
        new URL('../resources/js/pages/purchase.tsx', import.meta.url),
        'utf8',
    );
    assert.doesNotMatch(page, /Revenue lane|Governed manual sales/);
    assert.match(page, /KMJ confirms payment/);
    assert.match(page, /Access activated/);
    assert.match(page, /Browse the catalog/);
    assert.match(page, /orderProgress\(order\.status\)/);
    assert.match(page, /minorDigits\(order\.currency\)/);
    assert.match(page, /Not published yet/);
    assert.match(page, /purchase-plan-summary/);
    assert.doesNotMatch(page, /entitlement|Platform Owner|authority chain/);
});

void test('guests are told an account is needed before requesting access', () => {
    const page = readFileSync(
        new URL('../resources/js/pages/products/show.tsx', import.meta.url),
        'utf8',
    );
    assert.match(page, /Requesting access needs a KMJ\s+account/);
    assert.match(page, /No\s+payment\s+is\s+taken\s+at\s+this\s+step/);
    assert.match(page, /!signedIn/);
});

void test('purchase plan selection is optional and never posts a client price', () => {
    const page = readFileSync(
        new URL('../resources/js/pages/purchase.tsx', import.meta.url),
        'utf8',
    );
    const fields = readFileSync(
        new URL(
            '../resources/js/components/pricing/purchase-plan-fields.tsx',
            import.meta.url,
        ),
        'utf8',
    );
    assert.match(fields, /Request a manual quote/);
    assert.match(page, /plan_name: ''/);
    assert.match(page, /billing_period: ''/);
    assert.match(page, /units: ''/);
    assert.match(page, /minimum_units/);
    assert.match(page, /quote_from_minor === undefined/);
    assert.match(page, /if \(!canRequest\) return/);
    assert.match(fields, /No payment is taken\s+now/);
    assert.doesNotMatch(page, /form\.setData\(['"]amount_minor/);
});

void test('owner order readback uses the immutable request ledger', () => {
    const route = readFileSync(
        new URL('../routes/web.php', import.meta.url),
        'utf8',
    );
    const operator = readFileSync(
        new URL('../resources/js/pages/operator.tsx', import.meta.url),
        'utf8',
    );
    assert.match(route, /commerce\.order\.requested/);
    assert.match(route, /'plan_selection' => is_array\(\$planSelection\)/);
    assert.match(operator, /plan\.subtotal_minor/);
    assert.match(operator, /GST \(list subtotal\)/);
});
