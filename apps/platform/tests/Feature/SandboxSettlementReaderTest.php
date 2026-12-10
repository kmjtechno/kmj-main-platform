<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Payments\SandboxSettlementReader;
use DomainException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class SandboxSettlementReaderTest extends TestCase
{
    public function test_razorpay_matches_exact_payment_row_and_processed_settlement_without_bank_claim(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 9)->setTime(12, 0));
        $row = [
            'entity_id' => 'pay_TEST1', 'type' => 'payment', 'order_id' => 'order_TEST1',
            'currency' => 'INR', 'amount' => 10000, 'debit' => 0, 'credit' => 9764,
            'fee' => 236, 'tax' => 36, 'settled' => true, 'on_hold' => false,
            'dispute_id' => null, 'settled_at' => now()->subHour()->getTimestamp(),
            'settlement_id' => 'setl_TEST1', 'settlement_utr' => 'TESTUTR1',
        ];
        $rows = [$row];
        $disputes = ['entity' => 'collection', 'has_more' => false];
        $settlement = [
            'id' => 'setl_TEST1', 'entity' => 'settlement', 'currency' => 'INR',
            'status' => 'processed', 'utr' => 'TESTUTR1', 'amount' => 20000,
        ];
        Http::preventStrayRequests();
        Http::fake([
            'https://api.razorpay.com/v1/payments/pay_TEST1' => Http::response([
                'entity' => 'payment', 'id' => 'pay_TEST1', 'order_id' => 'order_TEST1',
                'status' => 'captured', 'captured' => true, 'currency' => 'INR',
                'amount' => 10000, 'amount_refunded' => 0,
            ]),
            'https://api.razorpay.com/v1/settlements/recon/combined*' => function () use (&$rows) {
                return Http::response(['entity' => 'collection', 'count' => count($rows), 'items' => $rows]);
            },
            'https://api.razorpay.com/v1/settlements/setl_TEST1' => function () use (&$settlement) {
                return Http::response($settlement);
            },
            'https://api.razorpay.com/v1/disputes*' => function () use (&$disputes) {
                return Http::response($disputes);
            },
        ]);
        $reader = app(SandboxSettlementReader::class);
        $verify = fn (): array => $reader->verify('razorpay', 'order_TEST1', 'pay_TEST1', 10000, '2026-12-09', 'rzp_test_KEY', 'secret');
        self::assertSame([
            'gross_minor' => 10000, 'net_minor' => 9764, 'deduction_minor' => 236,
            'settlement_sha256' => hash('sha256', 'razorpay|setl_TEST1'),
            'utr_sha256' => hash('sha256', 'razorpay|TESTUTR1'),
        ], $verify());
        foreach ([
            [],
            [$row, $row],
            [array_replace($row, ['settled' => false])],
            [array_replace($row, ['credit' => 9765])],
            [array_replace($row, ['dispute_id' => 'disp_TEST'])],
            [$row, ['type' => 'refund', 'payment_id' => 'pay_TEST1']],
            [array_replace($row, ['order_id' => 'order_OTHER'])],
            [array_replace($row, ['settled_at' => now()->subDay()->getTimestamp()])],
        ] as $rows) {
            $this->assertUnverified($verify);
        }
        $rows = [$row];
        $settlement['utr'] = 'OTHERUTR';
        $this->assertUnverified($verify);
        $settlement['utr'] = 'TESTUTR1';
        $otherDispute = ['id' => 'disp_OTHER1', 'entity' => 'dispute', 'payment_id' => 'pay_OTHER1'];
        $disputes = ['entity' => 'collection', 'has_more' => false, 'count' => '1', 'items' => [$otherDispute]];
        self::assertSame(9764, $verify()['net_minor']);
        foreach ([
            ['entity' => 'collection', 'has_more' => false, 'count' => '1', 'items' => [array_replace($otherDispute, ['payment_id' => 'pay_TEST1'])]],
            ['entity' => 'collection', 'has_more' => false, 'count' => '1', 'items' => []],
            ['entity' => 'collection', 'has_more' => true, 'count' => '1', 'items' => [$otherDispute]],
            ['entity' => 'collection', 'has_more' => false, 'count' => 2, 'items' => [$otherDispute, $otherDispute]],
            ['entity' => 'collection', 'count' => 0, 'items' => []],
        ] as $disputes) {
            $this->assertUnverified($verify);
        }
    }

    public function test_cashfree_requires_current_nested_contract_and_explained_exact_deductions(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 9)->setTime(12, 0));
        $body = [
            'order_details' => ['order_id' => 'order_CF1', 'order_currency' => 'INR', 'order_amount' => 100],
            'payment_details' => [
                'cf_payment_id' => '12345', 'payment_currency' => 'INR', 'payment_amount' => 100,
                'charges_currency' => 'INR', 'charge_type' => 'PREPAID', 'charged_to' => 'MERCHANT',
                'pg_service_charge' => 2, 'pg_service_tax' => 0.36, 'settlement_amount' => 97.64,
                'split_service_charge' => 0, 'split_service_tax' => 0, 'surcharge' => 0,
                'tax_on_surcharge' => 0, 'forex_conversion_handling_charge' => 0,
                'forex_conversion_handling_tax' => 0, 'vendor_commission' => 0,
            ],
            'settlement_details' => [
                'cf_settlement_id' => '123456', 'status' => 'SUCCESS', 'settlement_currency' => 'INR',
                'settlement_type' => 'NORMAL_SETTLEMENT', 'settlement_utr' => 'TESTUTR2',
                'settlement_processed_on' => '2026-12-09T09:00:00+05:30',
            ],
            'customer_details' => ['customer_name' => 'Do not retain'],
        ];
        $current = $body;
        $disputes = [];
        $disputeStatus = 200;
        Http::preventStrayRequests();
        Http::fake([
            'https://sandbox.cashfree.com/pg/orders/order_CF1/payments/12345' => Http::response([
                'entity' => 'payment', 'cf_payment_id' => '12345', 'order_id' => 'order_CF1',
                'payment_status' => 'SUCCESS', 'is_captured' => true, 'payment_currency' => 'INR',
                'order_currency' => 'INR', 'payment_amount' => 100, 'order_amount' => 100,
            ]),
            'https://sandbox.cashfree.com/pg/orders/order_CF1' => Http::response([
                'entity' => 'order', 'order_id' => 'order_CF1', 'order_status' => 'PAID',
                'order_currency' => 'INR', 'order_amount' => 100,
            ]),
            'https://sandbox.cashfree.com/pg/orders/order_CF1/refunds' => Http::response([]),
            'https://sandbox.cashfree.com/pg/orders/order_CF1/settlements' => function () use (&$current) {
                return Http::response($current);
            },
            'https://sandbox.cashfree.com/pg/payments/12345/disputes' => function () use (&$disputes, &$disputeStatus) {
                return Http::response($disputes, $disputeStatus);
            },
        ]);
        $reader = app(SandboxSettlementReader::class);
        $verify = fn (): array => $reader->verify('cashfree', 'order_CF1', '12345', 10000, '2026-12-09', 'test-id', 'test-secret');
        self::assertSame([
            'gross_minor' => 10000, 'net_minor' => 9764, 'deduction_minor' => 236,
            'settlement_sha256' => hash('sha256', 'cashfree|123456'),
            'utr_sha256' => hash('sha256', 'cashfree|TESTUTR2'),
        ], $verify());
        foreach ([
            ['settlement_details', 'status', 'PENDING'],
            ['settlement_details', 'settlement_utr', ''],
            ['settlement_details', 'settlement_processed_on', '2026-12-08T09:00:00+05:30'],
            ['payment_details', 'cf_payment_id', '12346'],
            ['payment_details', 'settlement_amount', '97.641'],
            ['payment_details', 'settlement_amount', 97.63],
            ['payment_details', 'split_service_charge', 1],
            ['payment_details', 'pg_service_tax', null],
        ] as [$section, $field, $value]) {
            $current = $body;
            $current[$section][$field] = $value;
            $this->assertUnverified($verify);
        }
        $current = $body;
        foreach ([
            [[['dispute_status' => 'CHARGEBACK_CREATED']], 200],
            ['{}', 200],
            ['null', 200],
            [[], 404],
            [[], 503],
        ] as [$disputes, $disputeStatus]) {
            $this->assertUnverified($verify);
        }
    }

    public function test_live_credentials_and_invalid_dates_cannot_fetch_a_report(): void
    {
        Http::fake();
        $reader = app(SandboxSettlementReader::class);
        foreach ([
            ['2026-02-30', 'rzp_test_KEY'],
            ['2026-01-01', 'rzp_live_KEY'],
        ] as [$date, $key]) {
            try {
                $reader->verify('razorpay', 'order_TEST1', 'pay_TEST1', 10000, $date, $key, 'secret');
                self::fail('Invalid settlement input must not trigger provider HTTP.');
            } catch (DomainException) {
                $this->addToAssertionCount(1);
            }
        }
        Http::assertNothingSent();
    }

    private function assertUnverified(callable $verify): void
    {
        try {
            $verify();
            self::fail('Ambiguous or mismatched settlement must not verify.');
        } catch (DomainException $exception) {
            self::assertSame('SANDBOX_SETTLEMENT_REVIEW_REQUIRED', $exception->getMessage());
        }
    }
}
