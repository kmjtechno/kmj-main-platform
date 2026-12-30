<?php

declare(strict_types=1);

namespace Tests\Feature\Commerce;

use App\Models\User;
use App\Services\Commerce\CloudOSProductCatalog;
use App\Services\Commerce\KmjProductCatalog;
use App\Services\Commerce\OrderRefundRecorder;
use App\Services\Commerce\RefundEntitlementRevoker;
use App\Services\Payments\RazorpayCheckoutOrders;
use App\Services\Payments\RazorpayWebhookReconciler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use KMJ\MainPlatform\Catalog\Models\Product;
use KMJ\MainPlatform\Commerce\Services\CommercialOrderService;
use KMJ\MainPlatform\Entitlements\Models\Entitlement;
use KMJ\MainPlatform\Organizations\Services\OrganizationCreator;
use Tests\TestCase;

final class PaymentReadinessRegressionTest extends TestCase
{
    use RefreshDatabase;

    public function test_provider_capture_with_matching_amount_but_wrong_currency_cannot_confirm_order(): void
    {
        Http::preventStrayRequests();
        DB::table('payment_gateway_settings')->insert([
            'provider' => 'razorpay',
            'environment' => 'sandbox',
            'merchant_status' => 'not_verified',
            'international_requested' => false,
            'encrypted_client_id' => Crypt::encryptString('rzp_test_PAYMENTREGRESSION'),
            'encrypted_client_secret' => Crypt::encryptString('synthetic-payment-fixture'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $buyer = User::factory()->create();
        $organization = app(OrganizationCreator::class)->create('Currency Regression Lab', $buyer->id);
        $product = Product::query()->create([
            'slug' => 'payment-currency-regression',
            'name' => 'Payment Currency Regression',
            'status' => 'preview',
        ]);
        $order = app(CommercialOrderService::class)->request(
            $organization->getKey(),
            $product->getKey(),
            $buyer->id,
            'request:payment-currency-regression',
        );
        $amount = 249900;
        Http::fake([
            'api.razorpay.com/v1/orders' => fn (Request $request) => Http::response([
                'id' => 'order_CURRENCY1',
                'receipt' => $request['receipt'],
                'currency' => 'INR',
                'amount' => $request['amount'],
                'status' => 'created',
                'amount_paid' => 0,
                'amount_due' => $request['amount'],
            ]),
            'api.razorpay.com/v1/payments/pay_CURRENCY1' => Http::response([
                'id' => 'pay_CURRENCY1',
                'order_id' => 'order_CURRENCY1',
                'status' => 'captured',
                'captured' => true,
                'currency' => 'USD',
                'amount' => $amount,
                'amount_refunded' => 0,
            ]),
        ]);

        app(RazorpayCheckoutOrders::class)->open($order->getKey(), $amount);
        $this->assertDatabaseHas('commerce_provider_orders', [
            'commercial_order_id' => $order->getKey(),
            'provider' => 'razorpay',
            'provider_order_id' => 'order_CURRENCY1',
            'environment' => 'sandbox',
            'currency' => 'INR',
            'amount_minor' => $amount,
        ]);

        // A synthetic receipt represents an already accepted webhook; only
        // the provider capture currency is wrong, not the expected amount.
        DB::table('payment_webhook_events')->insert([
            'provider' => 'razorpay',
            'event_id' => 'evt_currency_regression',
            'event_type' => 'payment.captured',
            'provider_order_id' => 'order_CURRENCY1',
            'provider_payment_id' => 'pay_CURRENCY1',
            'payload_sha256' => hash('sha256', 'currency-regression-fixture'),
            'processing_status' => 'received',
            'received_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $result = app(RazorpayWebhookReconciler::class)->reconcilePending();

        self::assertSame(1, $result['rejected']);
        self::assertSame(0, $result['reconciled']);
        self::assertSame('requested', $order->refresh()->status);
        $this->assertDatabaseHas('payment_webhook_events', [
            'event_id' => 'evt_currency_regression',
            'processing_status' => 'rejected',
            'processing_note' => 'AMOUNT_MISMATCH',
        ]);
        $this->assertDatabaseMissing('commerce_ledger', [
            'order_id' => $order->getKey(),
            'event_type' => 'commerce.order.confirmed',
        ]);
        $this->assertDatabaseCount('entitlements', 0);
        $this->assertDatabaseCount('kslp_licenses', 0);
        Http::assertSentCount(2);
    }

    public function test_full_refund_and_explicit_revocation_block_reissue_of_original_order(): void
    {
        Http::preventStrayRequests();
        Http::fake();
        $this->withoutVite();

        $owner = User::factory()->create([
            'email_verified_at' => now(),
            'is_platform_owner' => true,
            'platform_owner_granted_at' => now(),
        ]);
        DB::table('passkeys')->insert([
            'user_id' => $owner->id,
            'name' => 'Synthetic payment regression owner',
            'credential_id' => 'payment-regression-owner-'.$owner->id,
            'credential' => '{}',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // The organization and order are disposable test fixtures. No provider
        // payment or refund is requested and the refund record is local only.
        $organization = app(OrganizationCreator::class)->create('Refund Reissue Regression Lab', $owner->id);
        $product = app(KmjProductCatalog::class)->syncAll()[CloudOSProductCatalog::SLUG];
        $orders = app(CommercialOrderService::class);
        $order = $orders->request(
            $organization->getKey(),
            $product->getKey(),
            $owner->id,
            'request:payment-refund-reissue',
        );
        $orders->confirm($order->getKey(), $owner->id, 'INR', 9900, 'SYNTHETIC-REFUND-REISSUE');

        $url = '/operator/orders/'.$order->getKey();
        $this->actingAs($owner)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->post($url.'/fulfill')
            ->assertRedirect('/operator');

        $entitlement = Entitlement::query()
            ->where('idempotency_key', 'commercial-order:'.$order->getKey())
            ->firstOrFail();
        self::assertSame('active', $entitlement->status);
        app(OrderRefundRecorder::class)->record(
            $owner->id,
            $order->getKey(),
            9900,
            'Synthetic full refund regression',
            'refund-reissue-regression',
        );
        self::assertSame('active', $entitlement->refresh()->status);

        $revocation = app(RefundEntitlementRevoker::class)->revoke($owner->id, (string) $order->getKey());
        self::assertSame(1, $revocation['revoked']);
        self::assertSame('revoked', $entitlement->refresh()->status);
        $licenseCount = DB::table('kslp_licenses')->count();
        $issuedAuditCount = DB::table('license_audit_events')->where('action', 'sandbox_license.issued')->count();

        $this->post($url.'/fulfill')->assertStatus(409);
        $this->post($url.'/sandbox-license')->assertStatus(409);

        self::assertSame('revoked', $entitlement->refresh()->status);
        $this->assertDatabaseCount('entitlements', 1);
        $this->assertDatabaseCount('kslp_licenses', $licenseCount);
        self::assertSame($issuedAuditCount, DB::table('license_audit_events')->where('action', 'sandbox_license.issued')->count());
        Http::assertNothingSent();
    }
}
