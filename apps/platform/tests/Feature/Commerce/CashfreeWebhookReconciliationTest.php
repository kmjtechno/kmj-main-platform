<?php

declare(strict_types=1);

namespace Tests\Feature\Commerce;

use App\Models\User;
use App\Services\Commerce\ProductionOrderEvidence;
use App\Services\Payments\CashfreeWebhookReconciler;
use App\Services\Payments\PaymentWebhookReceiver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use KMJ\MainPlatform\Catalog\Models\Product;
use KMJ\MainPlatform\Commerce\Models\CommercialOrder;
use KMJ\MainPlatform\Commerce\Services\CommercialOrderService;
use KMJ\MainPlatform\Organizations\Services\OrganizationCreator;
use Tests\TestCase;

final class CashfreeWebhookReconciliationTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'sandbox-webhook-test-secret';

    private function fixture(bool $link = true, bool $intent = true): CommercialOrder
    {
        DB::table('payment_gateway_settings')->insert([
            'provider' => 'cashfree',
            'environment' => 'sandbox',
            'merchant_status' => 'not_verified',
            'international_requested' => false,
            'encrypted_client_id' => Crypt::encryptString('test-cashfree-client'),
            'encrypted_client_secret' => Crypt::encryptString('test-cashfree-secret'),
            'encrypted_webhook_secret' => Crypt::encryptString(self::SECRET),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $requester = User::factory()->create();
        $organization = app(OrganizationCreator::class)->create('Cashfree Sandbox Lab', $requester->id);
        $product = Product::query()->create(['slug' => 'cashfree-sandbox-lab', 'name' => 'Cashfree Sandbox Lab', 'status' => 'preview']);
        $orders = app(CommercialOrderService::class);
        $order = $orders->request($organization->getKey(), $product->getKey(), $requester->id, 'request:cashfree-sandbox:1');
        $orders->approveQuote($order->getKey(), $requester->id, 10000, 1800);
        $orders->acceptQuote($order->getKey(), $requester->id, 11800);

        if ($intent) {
            DB::table('commerce_provider_order_intents')->insert([
                'commercial_order_id' => $order->getKey(),
                'provider' => 'cashfree',
                'amount_minor' => 11800,
                'currency' => 'INR',
                'creation_status' => 'linked',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        if ($link) {
            DB::table('commerce_provider_orders')->insert([
                'commercial_order_id' => $order->getKey(),
                'provider' => 'cashfree',
                'provider_order_id' => 'order_CF1',
                'amount_minor' => 11800,
                'currency' => 'INR',
                'environment' => 'sandbox',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $order;
    }

    private function inbox(string $suffix = 'first'): void
    {
        $body = json_encode([
            'type' => 'PAYMENT_SUCCESS_WEBHOOK',
            'data' => [
                'order' => ['order_id' => 'order_CF1'],
                'payment' => ['cf_payment_id' => '12345'],
            ],
            'test_delivery' => $suffix,
        ], JSON_THROW_ON_ERROR);
        $timestamp = (string) time();
        $result = app(PaymentWebhookReceiver::class)->receive('cashfree', $body, [
            'x-webhook-timestamp' => $timestamp,
            'x-webhook-signature' => base64_encode(hash_hmac('sha256', $timestamp.$body, self::SECRET, true)),
        ]);
        self::assertSame(PaymentWebhookReceiver::ACCEPTED, $result);
    }

    private function provider(array $refunds = [], ?callable $afterRead = null): void
    {
        Http::preventStrayRequests();
        $depth = DB::transactionLevel();
        Http::fake([
            'https://sandbox.cashfree.com/pg/orders/order_CF1/payments/12345' => Http::response([
                'entity' => 'payment',
                'cf_payment_id' => '12345',
                'order_id' => 'order_CF1',
                'payment_status' => 'SUCCESS',
                'is_captured' => true,
                'payment_currency' => 'INR',
                'order_currency' => 'INR',
                'payment_amount' => 118,
                'order_amount' => 118,
            ]),
            'https://sandbox.cashfree.com/pg/orders/order_CF1' => Http::response([
                'entity' => 'order',
                'order_id' => 'order_CF1',
                'order_status' => 'PAID',
                'order_currency' => 'INR',
                'order_amount' => 118,
            ]),
            'https://sandbox.cashfree.com/pg/orders/order_CF1/refunds' => function () use ($refunds, $afterRead, $depth) {
                self::assertSame($depth, DB::transactionLevel(), 'Provider HTTP must run outside order locks.');
                if ($afterRead !== null) {
                    $afterRead();
                }

                return Http::response($refunds);
            },
        ]);
    }

    public function test_exact_current_signed_capture_confirms_only_the_sandbox_order_once(): void
    {
        $order = $this->fixture();
        $this->inbox();
        $this->inbox('different-delivery');
        $this->provider();
        $service = app(CashfreeWebhookReconciler::class);

        $result = $service->reconcilePending();
        self::assertSame(2, $result['reconciled']);
        self::assertSame('confirmed', $order->refresh()->status);
        self::assertSame('cashfree:12345', $order->confirmation_reference);
        self::assertSame(1, DB::table('commerce_ledger')->where('order_id', $order->getKey())->where('event_type', 'commerce.order.confirmed')->count());
        self::assertSame(2, DB::table('payment_webhook_events')->where('processing_status', 'reconciled')->count());
        self::assertFalse(app(ProductionOrderEvidence::class)->permits($order->getKey()));
        self::assertSame(['reconciled' => 0, 'unmatched' => 0, 'rejected' => 0, 'retry_later' => 0], $service->reconcilePending());
        $this->assertDatabaseCount('entitlements', 0);
        $this->assertDatabaseCount('kslp_licenses', 0);
        Http::assertSentCount(6);
    }

    public function test_signed_event_without_local_link_never_reads_provider(): void
    {
        $order = $this->fixture(link: false, intent: false);
        $this->inbox();
        Http::fake();
        $service = app(CashfreeWebhookReconciler::class);
        self::assertSame(1, $service->reconcilePending()['retry_later']);
        $this->assertDatabaseHas('payment_webhook_events', ['processing_status' => 'awaiting_link']);
        $this->travel(61)->minutes();
        self::assertSame(1, $service->reconcilePending()['unmatched']);
        self::assertSame('requested', $order->refresh()->status);
        Http::assertNothingSent();
    }

    public function test_link_without_durable_intent_never_reads_provider(): void
    {
        $order = $this->fixture(intent: false);
        $this->inbox();
        Http::fake();

        self::assertSame(1, app(CashfreeWebhookReconciler::class)->reconcilePending()['rejected']);
        $this->assertDatabaseHas('payment_webhook_events', ['processing_note' => 'PROVIDER_INTENT_REVIEW_REQUIRED']);
        self::assertSame('requested', $order->refresh()->status);
        Http::assertNothingSent();
    }

    public function test_refunded_payment_never_confirms_and_goes_to_review_after_bounded_retry(): void
    {
        $order = $this->fixture();
        $this->inbox();
        $this->provider([['refund_status' => 'SUCCESS', 'refund_amount' => 1]]);
        $service = app(CashfreeWebhookReconciler::class);
        self::assertSame(1, $service->reconcilePending()['retry_later']);
        $this->assertDatabaseHas('payment_webhook_events', ['processing_status' => 'awaiting_provider']);
        $this->travel(61)->minutes();
        self::assertSame(1, $service->reconcilePending()['rejected']);
        $this->assertDatabaseHas('payment_webhook_events', ['processing_status' => 'review_required']);
        self::assertSame('requested', $order->refresh()->status);
        $this->assertDatabaseCount('entitlements', 0);
    }

    public function test_rotated_credentials_during_provider_read_cannot_confirm_order(): void
    {
        $order = $this->fixture();
        $this->inbox();
        $this->provider(afterRead: fn () => DB::table('payment_gateway_settings')->where('provider', 'cashfree')
            ->update(['encrypted_client_secret' => Crypt::encryptString('rotated-test-secret')]));

        self::assertSame(1, app(CashfreeWebhookReconciler::class)->reconcilePending()['retry_later']);
        $this->assertDatabaseHas('payment_webhook_events', ['processing_note' => 'CREDENTIALS_CHANGED']);
        self::assertSame('requested', $order->refresh()->status);
        $this->assertDatabaseCount('entitlements', 0);
    }

    public function test_old_verifier_revision_never_reads_provider(): void
    {
        $order = $this->fixture();
        $this->inbox();
        DB::table('payment_gateway_settings')->where('provider', 'cashfree')
            ->update(['encrypted_webhook_secret' => Crypt::encryptString('rotated-webhook-secret')]);
        Http::fake();

        self::assertSame(1, app(CashfreeWebhookReconciler::class)->reconcilePending()['rejected']);
        $this->assertDatabaseHas('payment_webhook_events', ['processing_note' => 'VERIFIER_REVISION_REVIEW_REQUIRED']);
        self::assertSame('requested', $order->refresh()->status);
        Http::assertNothingSent();
    }

    public function test_binding_changed_after_provider_read_cannot_confirm_order(): void
    {
        $order = $this->fixture();
        $this->inbox();
        $this->provider(afterRead: fn () => DB::table('commerce_provider_orders')->where('commercial_order_id', $order->getKey())
            ->update(['environment' => 'live']));

        self::assertSame(1, app(CashfreeWebhookReconciler::class)->reconcilePending()['rejected']);
        $this->assertDatabaseHas('payment_webhook_events', ['processing_note' => 'LINK_CHANGED_REVIEW_REQUIRED']);
        self::assertSame('requested', $order->refresh()->status);
        $this->assertDatabaseCount('entitlements', 0);
    }
}
