<?php

declare(strict_types=1);

namespace Tests\Feature\Commerce;

use App\Models\User;
use App\Services\Commerce\ProductionOrderEvidence;
use App\Services\Payments\CashfreeCheckoutOrders;
use App\Services\Payments\CashfreeSandboxBindingEvidence;
use App\Services\Payments\CashfreeWebhookReconciler;
use App\Services\Payments\OwnerPaymentGatewaySettings;
use App\Services\Payments\PaymentWebhookReceiver;
use App\Services\Payments\RazorpayCheckoutOrders;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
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

    private string $providerOrderId;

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
        $requester = User::factory()->create(['email_verified_at' => now()]);
        $organization = app(OrganizationCreator::class)->create('Cashfree Sandbox Lab', $requester->id);
        $product = Product::query()->create(['slug' => 'cashfree-sandbox-lab', 'name' => 'Cashfree Sandbox Lab', 'status' => 'preview']);
        $orders = app(CommercialOrderService::class);
        $order = $orders->request($organization->getKey(), $product->getKey(), $requester->id, 'request:cashfree-sandbox:1');
        $orders->approveQuote($order->getKey(), $requester->id, 10000, 1800);
        $orders->acceptQuote($order->getKey(), $requester->id, 11800);

        $this->providerOrderId = CashfreeCheckoutOrders::providerOrderId((string) $order->getKey());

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
                'provider_order_id' => $this->providerOrderId,
                'amount_minor' => 11800,
                'currency' => 'INR',
                'environment' => 'sandbox',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $revision = app(OwnerPaymentGatewaySettings::class)->sandboxCredentialSnapshot('cashfree')['revision'];
            app(CashfreeSandboxBindingEvidence::class)->record($requester->id, $order->getKey(), $this->providerOrderId, 11800, $revision);
        }

        return $order;
    }

    private function owner(): User
    {
        $owner = User::factory()->create(['is_platform_owner' => true, 'email_verified_at' => now()]);
        DB::table('passkeys')->insert([
            'user_id' => $owner->id,
            'name' => 'Owner sandbox test',
            'credential_id' => 'cashfree-sandbox-owner-'.$owner->id,
            'credential' => '{}',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $owner;
    }

    private function inbox(string $suffix = 'first'): void
    {
        $body = json_encode([
            'type' => 'PAYMENT_SUCCESS_WEBHOOK',
            'data' => [
                'order' => ['order_id' => $this->providerOrderId],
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
            'https://sandbox.cashfree.com/pg/orders/'.$this->providerOrderId.'/payments/12345' => Http::response([
                'entity' => 'payment',
                'cf_payment_id' => '12345',
                'order_id' => $this->providerOrderId,
                'payment_status' => 'SUCCESS',
                'is_captured' => true,
                'payment_currency' => 'INR',
                'order_currency' => 'INR',
                'payment_amount' => 118,
                'order_amount' => 118,
            ]),
            'https://sandbox.cashfree.com/pg/orders/'.$this->providerOrderId => Http::response([
                'entity' => 'order',
                'order_id' => $this->providerOrderId,
                'order_status' => 'PAID',
                'order_currency' => 'INR',
                'order_amount' => 118,
            ]),
            'https://sandbox.cashfree.com/pg/orders/'.$this->providerOrderId.'/refunds' => function () use ($refunds, $afterRead, $depth) {
                self::assertSame($depth, DB::transactionLevel(), 'Provider HTTP must run outside order locks.');
                if ($afterRead !== null) {
                    $afterRead();
                }

                return Http::response($refunds);
            },
        ]);
    }

    public function test_owner_reserved_order_to_signed_webhook_capture_is_atomic_sandbox_only(): void
    {
        $order = $this->fixture(link: false, intent: false);
        $owner = $this->owner();
        Http::preventStrayRequests();
        $depth = DB::transactionLevel();
        Http::fake(['https://sandbox.cashfree.com/pg/orders' => function (Request $request) use ($order, $depth) {
            self::assertSame($depth, DB::transactionLevel());
            $this->assertDatabaseHas('commerce_provider_order_intents', [
                'commercial_order_id' => $order->getKey(),
                'provider' => 'cashfree',
                'creation_status' => 'creating',
            ]);
            self::assertSame($this->providerOrderId, $request['order_id']);
            self::assertSame(118.0, (float) $request['order_amount']);

            return Http::response([
                'order_id' => $this->providerOrderId,
                'order_currency' => 'INR',
                'order_amount' => 118,
                'payment_session_id' => 'session_sandbox_only_12345',
            ]);
        }]);
        $checkout = app(CashfreeCheckoutOrders::class);
        $binding = $checkout->open($owner, $order->getKey(), '9876543210');
        self::assertSame([
            'provider_order_id' => $this->providerOrderId,
            'amount_minor' => 11800,
            'currency' => 'INR',
        ], $binding);
        self::assertSame($binding, $checkout->open($owner, $order->getKey(), '9876543210'));
        Http::assertSentCount(1);
        $this->assertDatabaseHas('commerce_provider_order_intents', [
            'commercial_order_id' => $order->getKey(),
            'creation_status' => 'linked',
        ]);

        $this->inbox();
        $this->provider();
        self::assertSame(1, app(CashfreeWebhookReconciler::class)->reconcilePending()['reconciled']);
        self::assertSame('confirmed', $order->refresh()->status);
        self::assertFalse(app(ProductionOrderEvidence::class)->permits($order->getKey()));
        $this->assertDatabaseCount('entitlements', 0);
        $this->assertDatabaseCount('kslp_licenses', 0);
    }

    public function test_unaccepted_quote_or_foreign_actor_cannot_open_provider_order(): void
    {
        $order = $this->fixture(link: false, intent: false);
        $owner = $this->owner();
        $regular = User::factory()->create(['email_verified_at' => now()]);
        Http::preventStrayRequests();
        Http::fake();
        $checkout = app(CashfreeCheckoutOrders::class);
        try {
            $checkout->open($regular, $order->getKey(), '9876543210');
            self::fail('A non-owner must not open a Cashfree sandbox order.');
        } catch (DomainException $exception) {
            self::assertSame('CASHFREE_SANDBOX_ORDER_DENIED', $exception->getMessage());
        }

        DB::table('commerce_ledger')->where('order_id', $order->getKey())
            ->where('event_type', 'commerce.order.quote_accepted')->delete();
        try {
            $checkout->open($owner, $order->getKey(), '9876543210');
            self::fail('An order without exact acceptance must not open a provider order.');
        } catch (DomainException $exception) {
            self::assertSame('SANDBOX_ACCEPTED_QUOTE_REQUIRED', $exception->getMessage());
        }
        $this->assertDatabaseCount('commerce_provider_order_intents', 0);
        Http::assertNothingSent();
    }

    public function test_uncertain_provider_creation_retains_reservation_and_blocks_both_gateways(): void
    {
        $order = $this->fixture(link: false, intent: false);
        $owner = $this->owner();
        Http::preventStrayRequests();
        Http::fake(['https://sandbox.cashfree.com/pg/orders' => Http::response([], 503)]);
        $checkout = app(CashfreeCheckoutOrders::class);
        try {
            $checkout->open($owner, $order->getKey(), '9876543210');
            self::fail('A failed provider response cannot return a binding.');
        } catch (DomainException $exception) {
            self::assertSame('CASHFREE_SANDBOX_PROVIDER_UNAVAILABLE', $exception->getMessage());
        }

        $this->assertDatabaseHas('commerce_provider_order_intents', [
            'commercial_order_id' => $order->getKey(),
            'provider' => 'cashfree',
            'creation_status' => 'creating',
        ]);
        try {
            $checkout->open($owner, $order->getKey(), '9876543210');
            self::fail('Uncertain remote creation must not retry automatically.');
        } catch (DomainException $exception) {
            self::assertSame('CASHFREE_SANDBOX_CREATION_PENDING_REVIEW', $exception->getMessage());
        }
        try {
            app(RazorpayCheckoutOrders::class)->open($order->getKey(), 11800);
            self::fail('Switching gateways cannot bypass an unresolved reservation.');
        } catch (DomainException $exception) {
            self::assertSame('RAZORPAY_OTHER_GATEWAY_RESERVED', $exception->getMessage());
        }
        Http::assertSentCount(1);
        $this->assertDatabaseCount('commerce_provider_orders', 0);
        self::assertSame('requested', $order->refresh()->status);
    }

    public function test_cashfree_cannot_open_when_another_gateway_reserved_the_order(): void
    {
        $order = $this->fixture(link: false, intent: false);
        $owner = $this->owner();
        DB::table('commerce_provider_order_intents')->insert([
            'commercial_order_id' => $order->getKey(),
            'provider' => 'razorpay',
            'amount_minor' => 11800,
            'currency' => 'INR',
            'creation_status' => 'creating',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Http::fake();
        $this->expectExceptionMessage('CASHFREE_SANDBOX_OTHER_GATEWAY_RESERVED');
        try {
            app(CashfreeCheckoutOrders::class)->open($owner, $order->getKey(), '9876543210');
        } finally {
            Http::assertNothingSent();
            $this->assertDatabaseCount('commerce_provider_orders', 0);
        }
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

    public function test_matching_amount_wrong_payment_currency_never_confirms_and_requires_bounded_review(): void
    {
        $order = $this->fixture();
        $this->inbox('wrong-payment-currency');
        Http::preventStrayRequests();
        Http::fake([
            'https://sandbox.cashfree.com/pg/orders/'.$this->providerOrderId.'/payments/12345' => Http::response([
                'entity' => 'payment',
                'cf_payment_id' => '12345',
                'order_id' => $this->providerOrderId,
                'payment_status' => 'SUCCESS',
                'is_captured' => true,
                'payment_currency' => 'USD',
                'order_currency' => 'INR',
                'payment_amount' => 118,
                'order_amount' => 118,
            ]),
        ]);

        $service = app(CashfreeWebhookReconciler::class);
        self::assertSame(['reconciled' => 0, 'unmatched' => 0, 'rejected' => 0, 'retry_later' => 1], $service->reconcilePending());
        $this->assertDatabaseHas('payment_webhook_events', [
            'provider' => 'cashfree',
            'provider_order_id' => $this->providerOrderId,
            'processing_status' => 'awaiting_provider',
            'processing_note' => 'CAPTURE_EVIDENCE_UNVERIFIED',
        ]);
        self::assertSame('requested', $order->refresh()->status);

        $idle = ['reconciled' => 0, 'unmatched' => 0, 'rejected' => 0, 'retry_later' => 0];
        self::assertSame($idle, $service->reconcilePending());
        Http::assertSentCount(1);

        $this->travel(61)->minutes();
        self::assertSame(['reconciled' => 0, 'unmatched' => 0, 'rejected' => 1, 'retry_later' => 0], $service->reconcilePending());
        $this->assertDatabaseHas('payment_webhook_events', [
            'provider' => 'cashfree',
            'provider_order_id' => $this->providerOrderId,
            'processing_status' => 'review_required',
            'processing_note' => 'CAPTURE_REVIEW_REQUIRED',
        ]);
        self::assertSame($idle, $service->reconcilePending());
        Http::assertSentCount(2);
        self::assertSame('requested', $order->refresh()->status);
        $this->assertDatabaseMissing('commerce_ledger', [
            'order_id' => $order->getKey(),
            'event_type' => 'commerce.order.confirmed',
        ]);
        $this->assertDatabaseCount('entitlements', 0);
        $this->assertDatabaseCount('kslp_licenses', 0);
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

    public function test_current_capture_cannot_adopt_an_order_from_an_old_credential_pair(): void
    {
        $order = $this->fixture();
        $this->inbox();
        DB::table('payment_gateway_settings')->where('provider', 'cashfree')
            ->update(['encrypted_client_secret' => Crypt::encryptString('new-merchant-test-secret')]);
        Http::fake();

        self::assertSame(1, app(CashfreeWebhookReconciler::class)->reconcilePending()['rejected']);
        $this->assertDatabaseHas('payment_webhook_events', ['processing_note' => 'BINDING_CREDENTIAL_REVIEW_REQUIRED']);
        self::assertSame('requested', $order->refresh()->status);
        Http::assertNothingSent();
    }

    public function test_absent_or_duplicate_creation_receipt_cannot_authorize_confirmation(): void
    {
        $order = $this->fixture();
        DB::table('operator_action_audits')->where('action', 'payment_gateway.cashfree_sandbox_link')->delete();
        $this->inbox('missing-binding');
        Http::fake();
        $service = app(CashfreeWebhookReconciler::class);
        self::assertSame(1, $service->reconcilePending()['rejected']);
        $revision = app(OwnerPaymentGatewaySettings::class)->sandboxCredentialSnapshot('cashfree')['revision'];
        $bindings = app(CashfreeSandboxBindingEvidence::class);
        $bindings->record((int) $order->requester_user_id, $order->getKey(), $this->providerOrderId, 11800, $revision);
        $bindings->record((int) $order->requester_user_id, $order->getKey(), $this->providerOrderId, 11800, $revision);
        $this->inbox('duplicate-binding');
        self::assertSame(1, $service->reconcilePending()['rejected']);
        self::assertSame('requested', $order->refresh()->status);
        Http::assertNothingSent();
    }

    public function test_manual_cashfree_command_is_nonproduction_and_bounded(): void
    {
        $order = $this->fixture();
        $this->inbox();
        Http::fake();
        $this->artisan('payments:reconcile-cashfree-sandbox', ['--limit' => '0'])
            ->expectsOutputToContain('RECONCILIATION=INVALID_LIMIT')->assertExitCode(2);

        $original = app()->environment();
        app()->instance('env', 'production');
        try {
            $this->artisan('payments:reconcile-cashfree-sandbox')
                ->expectsOutputToContain('RECONCILIATION=SKIPPED_PRODUCTION_REVIEW_REQUIRED')->assertSuccessful();
        } finally {
            app()->instance('env', $original);
        }

        self::assertSame('requested', $order->refresh()->status);
        $this->assertDatabaseHas('payment_webhook_events', ['processing_status' => 'received']);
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
