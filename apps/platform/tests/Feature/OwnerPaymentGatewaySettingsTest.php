<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\OperatorActionAudit;
use App\Models\User;
use App\Services\Payments\OwnerPaymentGatewaySettings;
use App\Services\Payments\PaymentGatewayReadiness;
use App\Services\Payments\PaymentGatewaySandboxProbe;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ProviderRequest;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class OwnerPaymentGatewaySettingsTest extends TestCase
{
    use RefreshDatabase;

    public static function sandboxCurrencies(): array
    {
        return [
            'legacy INR default' => [[], 'INR'],
            'explicit USD' => [['currency' => 'USD'], 'USD'],
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_gateway_settings_are_denied_to_guest_regular_user_and_owner_without_passkey(): void
    {
        $url = '/operator/payments/gateways/razorpay';
        $data = $this->payload();

        $this->put($url, $data)->assertRedirect('/login');
        $this->get('/operator/payments')->assertRedirect('/login');

        $regular = User::factory()->create(['email_verified_at' => now()]);
        $this->actingAs($regular)->withSession(['auth.password_confirmed_at' => time()])
            ->put($url, $data)->assertForbidden();

        $untrustedOwner = User::factory()->create([
            'email_verified_at' => now(),
            'is_platform_owner' => true,
            'platform_owner_granted_at' => now(),
        ]);
        $this->actingAs($untrustedOwner)->withSession(['auth.password_confirmed_at' => time()])
            ->put($url, $data)->assertForbidden();

        $this->assertDatabaseCount('payment_gateway_settings', 0);
    }

    public function test_owner_can_save_write_only_encrypted_test_keys_and_sanitized_status(): void
    {
        $owner = $this->owner();
        $id = 'rzp_test_demoKey12345';
        $secret = 'sandbox_secret_example_12345';
        $webhook = 'sandbox_webhook_secret_12345';

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->put('/operator/payments/gateways/razorpay', [
                ...$this->payload(),
                'client_id' => $id,
                'client_secret' => $secret,
                'webhook_secret' => $webhook,
            ])->assertRedirect('/operator/payments');

        $row = DB::table('payment_gateway_settings')->where('provider', 'razorpay')->first();
        self::assertNotNull($row);
        self::assertSame('sandbox', $row->environment);
        self::assertSame('owner_reports_approved', $row->merchant_status);
        self::assertTrue((bool) $row->international_requested);
        self::assertNotSame($id, $row->encrypted_client_id);
        self::assertNotSame($secret, $row->encrypted_client_secret);
        self::assertNotSame($webhook, $row->encrypted_webhook_secret);
        self::assertSame($secret, Crypt::decryptString($row->encrypted_client_secret));

        $response = $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->get('/operator/payments');
        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('operator-payments')
            ->has('gatewaySettings', 2)
            ->where('gatewaySettings.1.client_id_stored', true)
            ->where('gatewaySettings.1.client_secret_stored', true)
            ->where('gatewaySettings.1.webhook_secret_stored', true)
            ->where('gatewaySettings.1.live_charging_enabled', false)
            ->where('gatewaySettings.1.sandbox_transaction_verified', false)
            ->where('paymentReadiness.providers.0.sandbox_credentials_present', true)
            ->where('paymentReadiness.providers.0.status', 'sandbox_validation_required')
            ->where('paymentReadiness.providers.0.webhook_secret_stored', true)
            ->where('paymentReadiness.providers.0.webhook_verification_configured', false)
            ->where('paymentReadiness.live_charging_enabled', false));
        $response->assertDontSee($id)
            ->assertDontSee($secret)
            ->assertDontSee($webhook);

        $audit = OperatorActionAudit::query()->latest('id')->firstOrFail();
        self::assertSame('payment_gateway.sandbox_settings_saved', $audit->action);
        self::assertSame(['client_id', 'client_secret', 'webhook_secret'], $audit->metadata['changed_secret_fields']);
        self::assertStringNotContainsString($secret, json_encode($audit->metadata, JSON_THROW_ON_ERROR));
    }

    #[DataProvider('sandboxCurrencies')]
    public function test_capture_receipt_is_owner_only_current_vault_bound_and_never_settles(array $currencyInput, string $currency): void
    {
        $owner = $this->owner();
        $url = '/operator/payments/gateways/razorpay/verify-capture';
        $input = ['order_id' => 'order_TEST1', 'payment_id' => 'pay_TEST1', 'amount_minor' => 11800, ...$currencyInput];
        Http::preventStrayRequests();
        Http::fake([
            'https://api.razorpay.com/v1/payments/pay_TEST1' => Http::response([
                'entity' => 'payment',
                'id' => 'pay_TEST1',
                'order_id' => 'order_TEST1',
                'status' => 'captured',
                'captured' => true,
                'currency' => $currency,
                'amount' => 11800,
                'amount_refunded' => 0,
            ]),
        ]);
        $regular = User::factory()->create(['email_verified_at' => now()]);
        $this->actingAs($regular)->withSession(['auth.password_confirmed_at' => time()])
            ->postJson($url, $input)->assertForbidden();
        Http::assertNothingSent();

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->put('/operator/payments/gateways/razorpay', [
                ...$this->payload(),
                'client_id' => 'rzp_test_captureKey',
                'client_secret' => 'test-capture-secret',
                'webhook_secret' => 'test-capture-webhook',
            ])->assertRedirect('/operator/payments');
        $this->postJson($url, [...$input, 'amount_minor' => 11801])->assertUnprocessable();
        $this->assertDatabaseMissing('operator_action_audits', ['action' => 'payment_gateway.sandbox_capture_proof']);
        $this->postJson($url, $input)->assertOk()
            ->assertJsonPath('verified', true)
            ->assertJsonPath('currency', $currency)
            ->assertJsonPath('settlement_verified', false)
            ->assertJsonPath('commercial_order_confirmed', false)
            ->assertJsonPath('live_charging_enabled', false);
        $audit = OperatorActionAudit::query()->where('action', 'payment_gateway.sandbox_capture_proof')->firstOrFail();
        self::assertSame(hash('sha256', 'razorpay|pay_TEST1'), $audit->metadata['payment_sha256']);
        self::assertSame($currency, $audit->metadata['currency']);
        self::assertFalse($audit->metadata['settlement_verified']);
        self::assertStringNotContainsString('test-capture-secret', json_encode($audit->metadata, JSON_THROW_ON_ERROR));
        $readiness = app(PaymentGatewayReadiness::class)->snapshot()['providers'][0];
        self::assertNotNull($readiness['sandbox_capture_proof_at']);
        self::assertFalse($readiness['sandbox_settlement_verified']);
        $this->assertDatabaseCount('commerce_orders', 0);
        $this->assertDatabaseCount('entitlements', 0);
        $this->assertDatabaseCount('kslp_licenses', 0);

        $this->put('/operator/payments/gateways/razorpay', [
            ...$this->payload(),
            'client_id' => 'rzp_test_rotatedKey',
            'client_secret' => 'test-rotated-secret',
        ])->assertRedirect('/operator/payments');
        self::assertNull(app(PaymentGatewayReadiness::class)->snapshot()['providers'][0]['sandbox_capture_proof_at']);
    }

    public function test_settlement_report_is_current_vault_bound_and_not_bank_credit(): void
    {
        $owner = $this->owner();
        $url = '/operator/payments/gateways/razorpay/verify-settlement-report';
        $input = [
            'order_id' => 'order_TEST1', 'payment_id' => 'pay_TEST1',
            'amount_minor' => 11800, 'settlement_date' => now('Asia/Kolkata')->format('Y-m-d'),
        ];
        $rotate = false;
        Http::preventStrayRequests();
        Http::fake([
            'https://api.razorpay.com/v1/payments/pay_TEST1' => Http::response([
                'entity' => 'payment', 'id' => 'pay_TEST1', 'order_id' => 'order_TEST1',
                'status' => 'captured', 'captured' => true, 'currency' => 'INR',
                'amount' => 11800, 'amount_refunded' => 0,
            ]),
            'https://api.razorpay.com/v1/settlements/recon/combined*' => Http::response([
                'entity' => 'collection', 'count' => 1, 'items' => [[
                    'entity_id' => 'pay_TEST1', 'type' => 'payment', 'order_id' => 'order_TEST1',
                    'currency' => 'INR', 'amount' => 11800, 'debit' => 0, 'credit' => 11564,
                    'fee' => 236, 'tax' => 36, 'settled' => true, 'on_hold' => false,
                    'dispute_id' => null, 'settled_at' => now()->getTimestamp(),
                    'settlement_id' => 'setl_TEST1', 'settlement_utr' => 'SECRETUTR123',
                ]],
            ]),
            'https://api.razorpay.com/v1/disputes*' => Http::response(['entity' => 'collection', 'has_more' => false]),
            'https://api.razorpay.com/v1/settlements/setl_TEST1' => function () use (&$rotate) {
                if ($rotate) {
                    DB::table('payment_gateway_settings')->where('provider', 'razorpay')->update([
                        'encrypted_client_secret' => Crypt::encryptString('rotated-settlement-secret'),
                    ]);
                }

                return Http::response([
                    'id' => 'setl_TEST1', 'entity' => 'settlement', 'currency' => 'INR',
                    'status' => 'processed', 'utr' => 'SECRETUTR123', 'amount' => 11564,
                ]);
            },
        ]);
        $regular = User::factory()->create(['email_verified_at' => now()]);
        $this->actingAs($regular)->withSession(['auth.password_confirmed_at' => time()])
            ->postJson($url, $input)->assertForbidden();
        Http::assertNothingSent();

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->put('/operator/payments/gateways/razorpay', [
                ...$this->payload(),
                'client_id' => 'rzp_test_settlementKey',
                'client_secret' => 'test-settlement-secret',
                'webhook_secret' => 'test-settlement-webhook',
            ])->assertRedirect('/operator/payments');
        $this->postJson($url, $input)->assertOk()
            ->assertJsonPath('verified', true)
            ->assertJsonPath('bank_credit_verified', false)
            ->assertJsonPath('settlement_verified', false)
            ->assertJsonPath('commercial_order_confirmed', false)
            ->assertJsonPath('live_charging_enabled', false);
        $audit = OperatorActionAudit::query()->where('action', 'payment_gateway.sandbox_settlement_report')->firstOrFail();
        self::assertSame(11564, $audit->metadata['net_minor']);
        self::assertSame(hash('sha256', 'razorpay|SECRETUTR123'), $audit->metadata['utr_sha256']);
        self::assertStringNotContainsString('SECRETUTR123', json_encode($audit->metadata, JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString('test-settlement-secret', json_encode($audit->metadata, JSON_THROW_ON_ERROR));
        $readiness = app(PaymentGatewayReadiness::class)->snapshot()['providers'][0];
        self::assertNotNull($readiness['sandbox_settlement_report_at']);
        self::assertFalse($readiness['sandbox_settlement_verified']);

        $rotate = true;
        $this->postJson($url, $input)->assertUnprocessable();
        self::assertSame(1, OperatorActionAudit::query()->where('action', 'payment_gateway.sandbox_settlement_report')->count());
        self::assertNull(app(PaymentGatewayReadiness::class)->snapshot()['providers'][0]['sandbox_settlement_report_at']);
        $this->assertDatabaseCount('commerce_orders', 0);
        $this->assertDatabaseCount('entitlements', 0);
        $this->assertDatabaseCount('kslp_licenses', 0);
    }

    public function test_last_changed_is_sent_as_explicit_utc_so_the_console_can_show_ist(): void
    {
        $owner = $this->owner();
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->put('/operator/payments/gateways/razorpay', [
                ...$this->payload(),
                'client_id' => 'rzp_test_demoKey12345',
                'client_secret' => 'sandbox_secret_example_12345',
                'webhook_secret' => 'sandbox_webhook_secret_12345',
            ])->assertRedirect('/operator/payments');

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->get('/operator/payments')
            ->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('gatewaySettings.1.last_updated', fn ($value): bool => is_string($value)
                && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d+)?Z$/', $value) === 1)
            ->where('gatewaySettings.0.last_updated', null));
    }

    public function test_empty_fields_preserve_secrets_and_revocation_removes_them(): void
    {
        $owner = $this->owner();
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->put('/operator/payments/gateways/cashfree', [
                ...$this->payload(),
                'client_id' => 'sandbox_cashfree_client',
                'client_secret' => 'sandbox_cashfree_secret',
            ])->assertRedirect('/operator/payments');

        $before = DB::table('payment_gateway_settings')->where('provider', 'cashfree')->first();
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->put('/operator/payments/gateways/cashfree', [
                ...$this->payload(),
                'merchant_status' => 'verification_pending',
                'client_id' => '',
                'client_secret' => '',
            ])->assertRedirect('/operator/payments');

        $after = DB::table('payment_gateway_settings')->where('provider', 'cashfree')->first();
        self::assertSame($before->encrypted_client_id, $after->encrypted_client_id);
        self::assertSame($before->encrypted_client_secret, $after->encrypted_client_secret);
        self::assertSame('verification_pending', $after->merchant_status);

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->delete('/operator/payments/gateways/cashfree/credentials')
            ->assertRedirect('/operator/payments');

        $revoked = DB::table('payment_gateway_settings')->where('provider', 'cashfree')->first();
        self::assertNull($revoked->encrypted_client_id);
        self::assertNull($revoked->encrypted_client_secret);
        self::assertNull($revoked->encrypted_webhook_secret);
        $this->assertDatabaseHas('operator_action_audits', [
            'action' => 'payment_gateway.sandbox_credentials_revoked',
            'outcome' => 'revoked',
        ]);
    }

    public function test_malformed_razorpay_test_like_key_is_rejected_and_legacy_vault_row_fails_closed(): void
    {
        $owner = $this->owner();
        $invalidId = 'rzp_test_bad'.chr(10).'key';

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->put('/operator/payments/gateways/razorpay', [
                ...$this->payload(),
                'client_id' => $invalidId,
                'client_secret' => 'synthetic_not_a_merchant_secret',
            ])->assertSessionHasErrors('client_id');

        $this->assertDatabaseCount('payment_gateway_settings', 0);

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->put('/operator/payments/gateways/razorpay', [
                ...$this->payload(),
                'client_id' => 'rzp_test_ABC123',
                'client_secret' => 'synthetic_not_a_merchant_secret',
            ])->assertRedirect('/operator/payments');

        // Simulate a legacy vault row created before strict validation.
        // No live credentials or provider network requests are involved.
        DB::table('payment_gateway_settings')->where('provider', 'razorpay')->update([
            'encrypted_client_id' => Crypt::encryptString($invalidId),
        ]);

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->get('/operator/payments')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('operator-payments')
                ->where('gatewaySettings.1.client_id_stored', false)
                ->where('paymentReadiness.providers.0.sandbox_credentials_present', false)
                ->where('paymentReadiness.live_charging_enabled', false));

        Http::preventStrayRequests();
        Http::fake();

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/payments/gateways/razorpay/test-connection')
            ->assertSessionHasErrors('sandbox_probe');

        Http::assertNothingSent();
    }

    public function test_corrupt_gateway_vault_ciphertext_never_claims_readiness_or_calls_provider(): void
    {
        $owner = $this->owner();

        Http::preventStrayRequests();
        Http::fake();

        foreach (['cashfree', 'razorpay'] as $provider) {
            $clientId = $provider === 'razorpay' ? 'rzp_test_ABC123' : 'cashfree_test_ABC123';
            $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
                ->put('/operator/payments/gateways/'.$provider, [
                    ...$this->payload(),
                    'client_id' => $clientId,
                    'client_secret' => 'synthetic_secret_never_live',
                ])->assertRedirect('/operator/payments');

            foreach (['encrypted_client_id', 'encrypted_client_secret'] as $damagedColumn) {
                DB::table('payment_gateway_settings')->where('provider', $provider)->update([
                    'encrypted_client_id' => Crypt::encryptString($clientId),
                    'encrypted_client_secret' => Crypt::encryptString('synthetic_secret_never_live'),
                    $damagedColumn => 'corrupt_not_decryptable',
                ]);

                $settingsIndex = $provider === 'cashfree' ? 0 : 1;
                $readinessIndex = $provider === 'razorpay' ? 0 : 1;
                $damagedFlag = $damagedColumn === 'encrypted_client_id'
                    ? 'client_id_stored' : 'client_secret_stored';

                $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
                    ->get('/operator/payments')
                    ->assertOk()
                    ->assertInertia(fn (Assert $page) => $page
                        ->component('operator-payments')
                        ->where('gatewaySettings.'.$settingsIndex.'.'.$damagedFlag, false)
                        ->where('paymentReadiness.providers.'.$readinessIndex.'.sandbox_credentials_present', false)
                        ->where('paymentReadiness.providers.'.$readinessIndex.'.status', 'credentials_required')
                        ->where('paymentReadiness.live_charging_enabled', false))
                    ->assertDontSee('synthetic_secret_never_live');

                // Credential recovery is a service contract, distinct from
                // the HTTP route's 3-per-10-minute security throttle. Other
                // feature tests cover authenticated owner-only access.
                try {
                    app(OwnerPaymentGatewaySettings::class)
                        ->sandboxCredentials($provider);
                    self::fail('Corrupt gateway credentials were returned.');
                } catch (\InvalidArgumentException $exception) {
                    self::assertSame('SANDBOX_CREDENTIALS_NOT_READY', $exception->getMessage());
                }

                try {
                    app(PaymentGatewaySandboxProbe::class)->run(
                        $owner,
                        $provider,
                        $provider === 'cashfree' ? '9876543210' : null,
                    );
                    self::fail('Corrupt gateway vault reached sandbox provider.');
                } catch (\DomainException $exception) {
                    self::assertSame('SANDBOX_PROBE_UNVERIFIED', $exception->getMessage());
                }
            }
        }

        Http::assertNothingSent();
        $this->assertDatabaseCount('operator_action_audits', 2);
    }

    public function test_webhook_secret_readiness_requires_decryptable_safe_ciphertext(): void
    {
        $owner = $this->owner();
        config()->set('payment-providers.providers.razorpay.webhook_secret', null);

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->put('/operator/payments/gateways/razorpay', [
                ...$this->payload(),
                'client_id' => 'rzp_test_ABC123',
                'client_secret' => 'synthetic_sandbox_secret',
                'webhook_secret' => 'synthetic_valid_webhook_secret',
            ])->assertRedirect('/operator/payments');

        foreach (['unreadable_ciphertext', Crypt::encryptString('invalid'.chr(10).'webhook')] as $badCiphertext) {
            DB::table('payment_gateway_settings')->where('provider', 'razorpay')->update([
                'encrypted_webhook_secret' => $badCiphertext,
            ]);

            $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
                ->get('/operator/payments')
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('operator-payments')
                    ->where('gatewaySettings.1.client_id_stored', true)
                    ->where('gatewaySettings.1.client_secret_stored', true)
                    ->where('gatewaySettings.1.webhook_secret_stored', false)
                    ->where('paymentReadiness.providers.0.webhook_secret_stored', false)
                    ->where('paymentReadiness.live_charging_enabled', false));

            self::assertNull(app(OwnerPaymentGatewaySettings::class)->webhookSecret('razorpay'));
        }

        DB::table('payment_gateway_settings')->where('provider', 'razorpay')->update([
            'encrypted_webhook_secret' => Crypt::encryptString('synthetic_valid_webhook_secret'),
        ]);

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->get('/operator/payments')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('operator-payments')
                ->where('gatewaySettings.1.webhook_secret_stored', true)
                ->where('paymentReadiness.providers.0.webhook_secret_stored', true)
                ->where('paymentReadiness.live_charging_enabled', false))
            ->assertDontSee('synthetic_valid_webhook_secret');
    }

    public function test_owner_webhook_revoke_blocks_legacy_environment_secret_and_signed_delivery(): void
    {
        $owner = $this->owner();
        $legacy = 'synthetic_legacy_config_webhook_secret';
        $vaultSecret = 'synthetic_owner_vault_webhook_secret';
        config()->set('payment-providers.providers.razorpay.webhook_secret', $legacy);
        $settings = app(OwnerPaymentGatewaySettings::class);
        $readiness = app(PaymentGatewayReadiness::class);
        config()->set('payment-providers.providers.cashfree.client_secret', 'synthetic_env_only_cashfree_secret');
        // Cashfree must not claim a configured verifier secret from env alone.
        self::assertFalse($readiness->snapshot()['providers'][1]['webhook_secret_stored']);

        // Legacy configuration remains readable until owner vault takes authority.
        self::assertSame($legacy, $settings->webhookSecret('razorpay'));
        self::assertTrue($readiness->snapshot()['providers'][0]['webhook_secret_stored']);

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->delete('/operator/payments/gateways/razorpay/credentials')
            ->assertRedirect('/operator/payments');

        // A revoke with no previous vault row must persist an explicit tombstone.
        $this->assertDatabaseHas('payment_gateway_settings', [
            'provider' => 'razorpay',
            'encrypted_webhook_secret' => null,
        ]);
        self::assertNull($settings->webhookSecret('razorpay'));
        self::assertFalse($readiness->snapshot()['providers'][0]['webhook_secret_stored']);

        $body = json_encode([
            'event' => 'payment.captured',
            'payload' => ['payment' => ['entity' => [
                'id' => 'pay_test_revoked',
                'order_id' => 'order_test_revoked',
            ]]],
        ], JSON_THROW_ON_ERROR);

        $this->call('POST', '/webhooks/payments/razorpay', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $body, $legacy),
            'HTTP_X_RAZORPAY_EVENT_ID' => 'evt_revoked_legacy',
        ], $body)->assertStatus(503);

        $this->assertDatabaseCount('payment_webhook_events', 0);

        // New owner-managed secret restores receipt trust; stale config never does.
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->put('/operator/payments/gateways/razorpay', [
                ...$this->payload(),
                'webhook_secret' => $vaultSecret,
            ])->assertRedirect('/operator/payments');
        self::assertSame($vaultSecret, $settings->webhookSecret('razorpay'));
        self::assertTrue($readiness->snapshot()['providers'][0]['webhook_secret_stored']);

        DB::table('payment_gateway_settings')->where('provider', 'razorpay')->update([
            'encrypted_webhook_secret' => 'corrupt_encrypted_webhook_secret',
        ]);
        self::assertNull($settings->webhookSecret('razorpay'));
        self::assertFalse($readiness->snapshot()['providers'][0]['webhook_secret_stored']);

        $this->assertDatabaseHas('operator_action_audits', [
            'action' => 'payment_gateway.sandbox_credentials_revoked',
            'outcome' => 'revoked',
        ]);
    }

    public function test_live_mode_invalid_provider_and_live_razorpay_key_fail_closed(): void
    {
        $owner = $this->owner();

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->put('/operator/payments/gateways/razorpay', [
                ...$this->payload(),
                'environment' => 'live',
            ])->assertSessionHasErrors('environment');

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->put('/operator/payments/gateways/razorpay', [
                ...$this->payload(),
                'client_id' => 'rzp_live_disallowed_key',
            ])->assertSessionHasErrors('client_id');

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->put('/operator/payments/gateways/paypal', $this->payload())->assertNotFound();

        $this->assertDatabaseCount('payment_gateway_settings', 0);
    }

    public function test_control_byte_sandbox_credentials_are_never_saved_or_flashed(): void
    {
        $owner = $this->owner();
        $cases = [
            ['cashfree', 'client_id', 'test'.chr(0).'key'],
            ['razorpay', 'client_secret', 'test'.chr(10).'secret'],
            ['cashfree', 'webhook_secret', 'test'.chr(127).'secret'],
        ];

        foreach ($cases as [$provider, $field, $value]) {
            $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
                ->from('/operator/payments')
                ->put('/operator/payments/gateways/'.$provider, [
                    ...$this->payload(),
                    $field => $value,
                ])->assertSessionHasErrors($field);

            $flashed = session()->get('_old_input', []);
            foreach (['client_id', 'client_secret', 'webhook_secret'] as $secretField) {
                self::assertArrayNotHasKey($secretField, $flashed);
            }
        }

        $this->assertDatabaseCount('payment_gateway_settings', 0);

        try {
            app(OwnerPaymentGatewaySettings::class)->save($owner, 'cashfree', [
                ...$this->payload(),
                'webhook_secret' => 'test'.chr(10).'secret',
            ]);
            self::fail('Service accepted an invalid stored webhook secret.');
        } catch (\InvalidArgumentException $exception) {
            self::assertSame('Unsafe sandbox credential.', $exception->getMessage());
        }

        $this->assertDatabaseCount('payment_gateway_settings', 0);
    }

    public function test_secret_fields_are_never_flashed_to_session_after_validation_failure(): void
    {
        $owner = $this->owner();
        $secret = 'TEST_SECRET_NEVER_FLASHED';
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->from('/operator/payments')
            ->put('/operator/payments/gateways/razorpay', [
                ...$this->payload(),
                'merchant_status' => 'bogus',
                'client_secret' => $secret,
            ])->assertSessionHasErrors('merchant_status');

        $flashed = session()->get('_old_input', []);
        self::assertArrayNotHasKey('client_secret', $flashed);
        self::assertArrayNotHasKey('client_id', $flashed);
        self::assertArrayNotHasKey('webhook_secret', $flashed);
        self::assertStringNotContainsString($secret, json_encode($flashed, JSON_THROW_ON_ERROR));
    }

    public function test_staged_deployment_without_settings_table_is_readable_but_rejects_writes(): void
    {
        $owner = $this->owner();
        Schema::dropIfExists('payment_gateway_settings');

        $this->actingAs($owner)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get('/operator/payments')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('operator-payments')
                ->where('gatewaySettings.0.storage_ready', false)
                ->where('gatewaySettings.1.storage_ready', false)
                ->where('paymentReadiness.live_charging_enabled', false));

        $this->actingAs($owner)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->put('/operator/payments/gateways/razorpay', $this->payload())
            ->assertStatus(503);

        $this->actingAs($owner)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->delete('/operator/payments/gateways/razorpay/credentials')
            ->assertStatus(503);
    }

    public function test_guest_regular_user_and_owner_without_keys_cannot_probe_provider(): void
    {
        Http::preventStrayRequests();
        Http::fake();

        $this->post('/operator/payments/gateways/razorpay/test-connection')
            ->assertRedirect('/login');

        $regular = User::factory()->create(['email_verified_at' => now()]);
        $this->actingAs($regular)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/payments/gateways/razorpay/test-connection')
            ->assertForbidden();

        $owner = $this->owner();
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/payments/gateways/razorpay/test-connection')
            ->assertSessionHasErrors('sandbox_probe');

        Http::assertNothingSent();
    }

    #[DataProvider('sandboxCurrencies')]
    public function test_owner_razorpay_test_connection_creates_only_a_nonpayable_sandbox_probe(array $currencyInput, string $currency): void
    {
        $owner = $this->owner();
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->put('/operator/payments/gateways/razorpay', [
                ...$this->payload(),
                'client_id' => 'rzp_test_ABC123',
                'client_secret' => 'sandbox_secret_12345678',
            ])->assertRedirect('/operator/payments');

        Http::preventStrayRequests();
        Http::fake(['api.razorpay.com/v1/orders' => function (ProviderRequest $request) use ($currency) {
            return Http::response([
                'id' => 'order_TEST123',
                'receipt' => $request['receipt'],
                'currency' => $currency,
                'amount' => 100,
                'status' => 'created',
                'amount_paid' => 0,
                'amount_due' => 100,
            ], 200);
        }]);

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/payments/gateways/razorpay/test-connection', $currencyInput)
            ->assertRedirect('/operator/payments');

        Http::assertSent(fn (ProviderRequest $request): bool => $request->method() === 'POST'
            && $request->url() === 'https://api.razorpay.com/v1/orders'
            && $request['amount'] === 100
            && $request['currency'] === $currency
            && $request['partial_payment'] === false
            && str_starts_with((string) $request['receipt'], 'kmjcb_probe_'));
        $audit = OperatorActionAudit::query()->where('action', 'payment_gateway.sandbox_order_probe')->firstOrFail();
        self::assertSame('sandbox_order_created_only', $audit->outcome);
        self::assertSame($currency, $audit->metadata['currency']);
        self::assertFalse((bool) app(PaymentGatewayReadiness::class)->snapshot()['live_charging_enabled']);
        $providers = collect(app(PaymentGatewayReadiness::class)->snapshot()['providers'])->keyBy('id');
        self::assertNotNull($providers['razorpay']['sandbox_order_probe_at']);
        self::assertNull($providers['cashfree']['sandbox_order_probe_at']);
    }

    public function test_probe_evidence_does_not_survive_credential_rotation_or_revocation(): void
    {
        $owner = $this->owner();
        $settings = app(OwnerPaymentGatewaySettings::class);
        $readiness = app(PaymentGatewayReadiness::class);
        $keys = [
            ...$this->payload(),
            'client_id' => 'rzp_test_ABC123',
            'client_secret' => 'synthetic_sandbox_secret',
        ];
        $settings->save($owner, 'razorpay', $keys);
        $revision = $settings->sandboxCredentialSnapshot('razorpay')['revision'];
        OperatorActionAudit::query()->create([
            'actor_user_id' => $owner->getKey(),
            'action' => 'payment_gateway.sandbox_order_probe',
            'outcome' => 'sandbox_order_created_only',
            'metadata' => [
                'provider' => 'razorpay',
                'credential_revision' => $revision,
                'charged' => false,
                'entitlement_issued' => false,
            ],
        ]);
        self::assertNotNull($readiness->snapshot()['providers'][0]['sandbox_order_probe_at']);

        // Metadata-only changes retain the encrypted pair and its proof.
        $settings->save($owner, 'razorpay', $this->payload());
        self::assertNotNull($readiness->snapshot()['providers'][0]['sandbox_order_probe_at']);

        // Re-entering the same plaintext still writes a new encrypted revision.
        $settings->save($owner, 'razorpay', $keys);
        self::assertNull($readiness->snapshot()['providers'][0]['sandbox_order_probe_at']);

        $settings->revoke($owner, 'razorpay');
        self::assertNull($readiness->snapshot()['providers'][0]['sandbox_order_probe_at']);
        self::assertFalse($readiness->snapshot()['live_charging_enabled']);
    }

    public function test_owner_cashfree_probe_requires_authorized_phone_and_never_creates_a_live_payment(): void
    {
        $owner = $this->owner();
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->put('/operator/payments/gateways/cashfree', [
                ...$this->payload(),
                'client_id' => 'test_cashfree_id',
                'client_secret' => 'test_cashfree_secret',
            ])->assertRedirect('/operator/payments');

        Http::preventStrayRequests();
        Http::fake(['https://sandbox.cashfree.com/pg/orders' => function (ProviderRequest $request) {
            return Http::response([
                'order_id' => $request['order_id'],
                'order_currency' => 'INR',
                'order_amount' => 1,
                'payment_session_id' => 'test_session_01234567890',
            ], 200);
        }]);

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/payments/gateways/cashfree/test-connection', [])
            ->assertSessionHasErrors('test_phone');
        Http::assertNothingSent();

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/payments/gateways/cashfree/test-connection', [
                'test_phone' => '9876543210',
            ])->assertRedirect('/operator/payments');

        Http::assertSent(fn (ProviderRequest $request): bool => $request->method() === 'POST'
            && $request->url() === 'https://sandbox.cashfree.com/pg/orders'
            && $request['order_amount'] === 1.0
            && $request['order_currency'] === 'INR'
            && $request['customer_details']['customer_phone'] === '9876543210');

        $audit = OperatorActionAudit::query()
            ->where('action', 'payment_gateway.sandbox_order_probe')
            ->firstOrFail();
        self::assertFalse((bool) $audit->metadata['charged']);
        self::assertFalse((bool) $audit->metadata['entitlement_issued']);
        self::assertStringNotContainsString('9876543210', json_encode($audit->metadata, JSON_THROW_ON_ERROR));
    }

    public function test_sandbox_probe_failure_never_flashes_gateway_secrets_or_claims_verified(): void
    {
        $owner = $this->owner();
        $secret = 'failure_should_be_redacted';
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->put('/operator/payments/gateways/razorpay', [
                ...$this->payload(),
                'client_id' => 'rzp_test_ABC123',
                'client_secret' => $secret,
            ])->assertRedirect('/operator/payments');

        Http::preventStrayRequests();
        Http::fake(['https://api.razorpay.com/v1/orders' => Http::response([
            'error' => $secret,
        ], 403)]);

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/payments/gateways/razorpay/test-connection')
            ->assertSessionHasErrors('sandbox_probe');

        self::assertSame(0, OperatorActionAudit::query()
            ->where('action', 'payment_gateway.sandbox_order_probe')->count());
        self::assertStringNotContainsString($secret, json_encode(session()->get('errors'), JSON_THROW_ON_ERROR));
    }

    /** @return array<string, bool|string> */
    private function payload(): array
    {
        return [
            'environment' => 'sandbox',
            'merchant_status' => 'owner_reports_approved',
            'international_requested' => true,
        ];
    }

    private function owner(): User
    {
        $owner = User::factory()->create([
            'email_verified_at' => now(),
            'is_platform_owner' => true,
            'platform_owner_granted_at' => now(),
        ]);
        DB::table('passkeys')->insert([
            'user_id' => $owner->getKey(),
            'name' => 'Owner passkey',
            'credential_id' => 'owner-payments-'.Str::uuid(),
            'credential' => '{}',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $owner;
    }
}
