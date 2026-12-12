<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Payments\SandboxPaymentCaptureReader;
use DomainException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class SandboxPaymentCaptureReaderTest extends TestCase
{
    public function test_razorpay_requires_exact_captured_unrefunded_payment(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://api.razorpay.com/v1/payments/pay_TEST1' => Http::response([
                'entity' => 'payment',
                'id' => 'pay_TEST1',
                'order_id' => 'order_TEST1',
                'status' => 'captured',
                'captured' => true,
                'currency' => 'INR',
                'amount' => 11800,
                'amount_refunded' => 0,
            ]),
        ]);
        $reader = app(SandboxPaymentCaptureReader::class);

        self::assertSame('sandbox', $reader->verify('razorpay', 'order_TEST1', 'pay_TEST1', 11800, 'INR', 'rzp_test_KEY', 'test-secret')['environment']);
        $this->expectException(DomainException::class);
        $reader->verify('razorpay', 'order_OTHER', 'pay_TEST1', 11800, 'INR', 'rzp_test_KEY', 'test-secret');
    }

    public function test_cashfree_requires_exact_order_amount_and_captured_success(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://sandbox.cashfree.com/pg/orders/order_TEST1/payments/12345' => Http::response([
                'entity' => 'payment',
                'cf_payment_id' => '12345',
                'order_id' => 'order_TEST1',
                'payment_status' => 'SUCCESS',
                'is_captured' => true,
                'payment_currency' => 'INR',
                'order_currency' => 'INR',
                'payment_amount' => 118.01,
                'order_amount' => 118.01,
            ]),
            'https://sandbox.cashfree.com/pg/orders/order_TEST1' => Http::response([
                'entity' => 'order',
                'order_id' => 'order_TEST1',
                'order_status' => 'PAID',
                'order_currency' => 'INR',
                'order_amount' => 118.01,
            ]),
            'https://sandbox.cashfree.com/pg/orders/order_TEST1/refunds' => Http::response([]),
        ]);
        $reader = app(SandboxPaymentCaptureReader::class);

        self::assertSame(11801, $reader->verify('cashfree', 'order_TEST1', '12345', 11801, 'INR', 'test-id', 'test-secret')['amount_minor']);
        $this->expectException(DomainException::class);
        $reader->verify('cashfree', 'order_TEST1', '12345', 11800, 'INR', 'test-id', 'test-secret');
    }

    public function test_cashfree_rejects_unknown_or_refunded_order_evidence(): void
    {
        Http::preventStrayRequests();
        $orderStatus = 'ACTIVE';
        $refunds = [];
        $refundStatus = 200;
        Http::fake([
            'https://sandbox.cashfree.com/pg/orders/order_TEST1/payments/12345' => Http::response([
                'entity' => 'payment',
                'cf_payment_id' => '12345',
                'order_id' => 'order_TEST1',
                'payment_status' => 'SUCCESS',
                'is_captured' => true,
                'payment_currency' => 'INR',
                'order_currency' => 'INR',
                'payment_amount' => 118.01,
                'order_amount' => 118.01,
            ]),
            'https://sandbox.cashfree.com/pg/orders/order_TEST1' => function () use (&$orderStatus) {
                return Http::response([
                    'entity' => 'order',
                    'order_id' => 'order_TEST1',
                    'order_status' => $orderStatus,
                    'order_currency' => 'INR',
                    'order_amount' => 118.01,
                ]);
            },
            'https://sandbox.cashfree.com/pg/orders/order_TEST1/refunds' => function () use (&$refunds, &$refundStatus) {
                return Http::response($refunds, $refundStatus);
            },
        ]);
        $reader = app(SandboxPaymentCaptureReader::class);

        foreach ([
            ['ACTIVE', [], 200],
            ['PAID', [['refund_status' => 'SUCCESS', 'refund_amount' => 1]], 200],
            ['PAID', [['refund_status' => 'PENDING']], 200],
            ['PAID', '{}', 200],
            ['PAID', 'null', 200],
            ['PAID', [], 503],
        ] as [$orderStatus, $refunds, $refundStatus]) {
            try {
                $reader->verify('cashfree', 'order_TEST1', '12345', 11801, 'INR', 'test-id', 'test-secret');
                self::fail('Ambiguous or refunded order evidence must not verify.');
            } catch (DomainException $exception) {
                self::assertSame('SANDBOX_CAPTURE_NOT_VERIFIED', $exception->getMessage());
            }
        }
    }

    public function test_live_razorpay_credentials_are_rejected_before_network_io(): void
    {
        Http::fake();

        try {
            app(SandboxPaymentCaptureReader::class)->verify('razorpay', 'order_TEST1', 'pay_TEST1', 11800, 'INR', 'rzp_live_KEY', 'test-secret');
            self::fail('Live credentials must not be accepted.');
        } catch (DomainException $exception) {
            self::assertSame('SANDBOX_CAPTURE_INVALID_INPUT', $exception->getMessage());
        }

        Http::assertNothingSent();
    }
}
