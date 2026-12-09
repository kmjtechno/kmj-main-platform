<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Commerce\CloudOSPaidOrderAccess;
use App\Services\Commerce\CloudOSPaidOrderTermPreparation;
use App\Services\Commerce\CloudOSProductCatalog;
use App\Services\Commerce\CommercialProductPublisher;
use App\Services\Commerce\KmjProductCatalog;
use App\Services\Commerce\OrderRefundRecorder;
use App\Services\Commerce\PublishedPlanSelection;
use App\Services\Commerce\RefundEntitlementRevoker;
use App\Services\Licensing\CloudOSLicenseEligibility;
use App\Services\Licensing\Kslp\KslpActivationProof;
use App\Services\Licensing\Kslp\KslpKeyRegistry;
use App\Services\Licensing\Kslp\KslpLicenseControlPlane;
use App\Services\Licensing\Kslp\KslpOfflineLeaseGuard;
use App\Services\Licensing\Kslp\KslpSigner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use KMJ\MainPlatform\Catalog\Models\Product;
use KMJ\MainPlatform\Catalog\Services\ProductCatalog;
use KMJ\MainPlatform\Commerce\Models\CommercialOrder;
use KMJ\MainPlatform\Commerce\Services\CommercialOrderService;
use KMJ\MainPlatform\Entitlements\Models\Entitlement;
use KMJ\MainPlatform\Entitlements\Services\EntitlementPolicyRegistry;
use KMJ\MainPlatform\Organizations\Services\OrganizationCreator;
use Tests\TestCase;

final class ManualSalesFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_organization_owner_can_idempotently_request_active_product(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $organization = app(OrganizationCreator::class)->create('Buyer Org', $user->id);
        $product = app(CommercialProductPublisher::class)->publish('buyer-product', 'Buyer Product');
        $product->forceFill(['lifecycle' => 'available', 'purchase_enabled' => true])->save();
        $payload = [
            'organization_id' => $organization->getKey(),
            'product_id' => $product->getKey(),
            'idempotency_key' => 'purchase-request-1',
        ];

        $this->actingAs($user)
            ->post('/purchase/orders', $payload)
            ->assertRedirect('/purchase');

        $this->actingAs($user)
            ->post('/purchase/orders', $payload)
            ->assertRedirect('/purchase');

        $this->assertSame(1, CommercialOrder::query()->count());
        $this->assertDatabaseHas('commerce_orders', [
            'organization_id' => $organization->getKey(),
            'product_id' => $product->getKey(),
            'requester_user_id' => $user->id,
            'status' => 'requested',
            'idempotency_key' => 'purchase-request-1',
        ]);
    }

    public function test_purchase_request_rejects_active_product_without_fulfillment_policy(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $organization = app(OrganizationCreator::class)->create('Policy Buyer', $user->id);
        $product = app(ProductCatalog::class)->ensureCommercialProduct('policyless-product', 'Policyless Product');
        $product->forceFill(['lifecycle' => 'available', 'purchase_enabled' => true])->save();

        $this->actingAs($user)
            ->post('/purchase/orders', [
                'organization_id' => $organization->getKey(),
                'product_id' => $product->getKey(),
                'idempotency_key' => 'policyless-order-1',
            ])
            ->assertNotFound();

        $this->assertDatabaseCount('commerce_orders', 0);
    }

    public function test_non_member_cannot_request_purchase_for_another_organization(): void
    {
        $owner = User::factory()->create(['email_verified_at' => now()]);
        $outsider = User::factory()->create(['email_verified_at' => now()]);
        $organization = app(OrganizationCreator::class)->create('Protected Org', $owner->id);
        $product = app(CommercialProductPublisher::class)->publish('protected-product', 'Protected Product');

        $this->actingAs($outsider)
            ->post('/purchase/orders', [
                'organization_id' => $organization->getKey(),
                'product_id' => $product->getKey(),
                'idempotency_key' => 'outsider-attempt',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('commerce_orders', 0);
    }

    public function test_platform_owner_can_activate_commercial_product_with_fulfillment_policy(): void
    {
        $operator = $this->createPasskeyOwner();

        $this->actingAs($operator)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/products', [
                'name' => 'KMJ Revenue Product',
                'slug' => 'kmj-revenue-product',
                'lifecycle' => 'planned',
                'is_public' => false,
                'purchase_enabled' => false,
                'licensing_enabled' => false,
            ])
            ->assertRedirect('/');

        $product = app(CommercialProductPublisher::class)
            ->publish('kmj-revenue-product', 'KMJ Revenue Product');

        $this->assertDatabaseHas('products', [
            'id' => $product->getKey(),
            'slug' => 'kmj-revenue-product',
            'name' => 'KMJ Revenue Product',
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('entitlement_policies', [
            'product_id' => $product->getKey(),
            'code' => 'commercial.'.$product->getKey().'.default',
            'capability' => 'product.access',
            'status' => 'active',
        ]);
    }

    public function test_payment_confirmation_does_not_grant_access_until_explicit_fulfillment(): void
    {
        $customer = User::factory()->create(['email_verified_at' => now()]);
        $operator = $this->createPasskeyOwner();
        $organization = app(OrganizationCreator::class)->create('Paid Buyer', $customer->id);
        $product = app(CommercialProductPublisher::class)->publish('paid-product', 'Paid Product');
        $order = app(CommercialOrderService::class)->request(
            $organization->getKey(),
            $product->getKey(),
            $customer->id,
            'paid-order-1',
        );

        $this->actingAs($operator)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/orders/'.$order->getKey().'/confirm', [
                'currency' => 'INR',
                'amount_minor' => 499900,
                'confirmation_reference' => 'UTR-FAST-EARNING-001',
            ])
            ->assertRedirect('/operator');

        $this->assertDatabaseHas('commerce_orders', [
            'id' => $order->getKey(),
            'status' => 'confirmed',
            'currency' => 'INR',
            'amount_minor' => 499900,
            'confirmation_reference' => 'UTR-FAST-EARNING-001',
        ]);
        $this->assertSame(0, Entitlement::query()->count());

        $this->actingAs($operator)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/orders/'.$order->getKey().'/fulfill')
            ->assertRedirect('/operator');

        $this->assertDatabaseHas('entitlements', [
            'organization_id' => $organization->getKey(),
            'product_id' => $product->getKey(),
            'status' => 'active',
            'idempotency_key' => 'commercial-order:'.$order->getKey(),
        ]);
    }

    public function test_sandbox_confirmed_order_cannot_grant_production_access_or_inflate_revenue(): void
    {
        $customer = User::factory()->create(['email_verified_at' => now()]);
        $owner = $this->createPasskeyOwner();
        $organization = app(OrganizationCreator::class)->create('Sandbox Buyer', $customer->id);
        $product = app(CommercialProductPublisher::class)->publish('sandbox-revenue-product', 'Sandbox Revenue Product');
        $orders = app(CommercialOrderService::class);
        $order = $orders->request($organization->getKey(), $product->getKey(), $customer->id, 'sandbox-revenue-test');
        DB::table('commerce_provider_orders')->insert([
            'commercial_order_id' => $order->getKey(),
            'provider' => 'razorpay',
            'provider_order_id' => 'order_SANDBOXREVENUE',
            'amount_minor' => 499900,
            'currency' => 'INR',
            'environment' => 'sandbox',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $orders->confirm($order->getKey(), $customer->id, 'INR', 499900, 'razorpay:pay_SANDBOXREVENUE');

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/orders/'.$order->getKey().'/fulfill')->assertStatus(409);
        $this->post('/operator/orders/'.$order->getKey().'/sandbox-license')->assertStatus(409);
        $this->get('/operator')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('metrics.confirmed_orders', 0)
                ->where('metrics.confirmed_inr_revenue_minor', 0)
                ->where('recentOrders.0.fulfillment_state', 'blocked_payment_evidence'));

        $this->assertDatabaseCount('entitlements', 0);
        $this->assertDatabaseHas('commerce_orders', [
            'id' => $order->getKey(),
            'status' => 'confirmed',
        ]);
    }

    public function test_unresolved_gateway_intent_cannot_be_treated_as_manual_production_payment(): void
    {
        $customer = User::factory()->create(['email_verified_at' => now()]);
        $owner = $this->createPasskeyOwner();
        $organization = app(OrganizationCreator::class)->create('Uncertain Payment Buyer', $customer->id);
        $product = app(CommercialProductPublisher::class)->publish('uncertain-payment-product', 'Uncertain Payment Product');
        $orders = app(CommercialOrderService::class);
        $order = $orders->request($organization->getKey(), $product->getKey(), $customer->id, 'uncertain-payment-request');
        DB::table('commerce_provider_order_intents')->insert([
            'commercial_order_id' => $order->getKey(),
            'provider' => 'razorpay',
            'amount_minor' => 10000,
            'currency' => 'INR',
            'creation_status' => 'creating',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $orders->confirm($order->getKey(), $owner->id, 'INR', 10000, 'UNVERIFIED-MANUAL-REFERENCE');

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/orders/'.$order->getKey().'/fulfill')->assertStatus(409);
        $this->post('/operator/orders/'.$order->getKey().'/sandbox-license')->assertStatus(409);
        $this->get('/operator')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('metrics.confirmed_orders', 0)
                ->where('metrics.confirmed_inr_revenue_minor', 0)
                ->where('recentOrders.0.fulfillment_state', 'blocked_payment_evidence'));
        $this->assertDatabaseCount('entitlements', 0);
    }

    public function test_purchase_center_lists_cloudos_but_not_calibration_preview(): void
    {
        $customer = User::factory()->create(['email_verified_at' => now()]);
        app(OrganizationCreator::class)->create('Catalog Buyer', $customer->id);
        app(KmjProductCatalog::class)->syncAll();

        $this->actingAs($customer)
            ->get('/purchase')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('purchase')
                ->has('products', 1)
                ->where('products.0.slug', CloudOSProductCatalog::SLUG)
                ->where('products.0.name', CloudOSProductCatalog::NAME));
    }

    public function test_canonical_purchase_requires_matching_native_policy_and_preserves_existing_replay(): void
    {
        $customer = User::factory()->create(['email_verified_at' => now()]);
        $organization = app(OrganizationCreator::class)->create('Canonical Purchase Buyer', $customer->id);
        $product = app(KmjProductCatalog::class)->syncAll()[CloudOSProductCatalog::SLUG];
        app(EntitlementPolicyRegistry::class)->ensure(
            (string) $product->getKey(),
            'cloudos.unrelated.purchase',
            'product.access',
        );
        $native = DB::table('entitlement_policies')->where('product_id', $product->getKey())
            ->where('capability', CloudOSProductCatalog::CAPABILITY);
        $native->update(['status' => 'inactive']);
        $payload = [
            'organization_id' => $organization->getKey(),
            'product_id' => $product->getKey(),
            'idempotency_key' => 'canonical-purchase-policy',
        ];

        $this->actingAs($customer)->get('/purchase')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('products', 0));
        $this->post('/purchase/orders', $payload)->assertNotFound();

        $native->update(['status' => 'active']);
        $this->get('/purchase')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('products', 1)
                ->where('products.0.features', [CloudOSProductCatalog::CAPABILITY]));
        $this->post('/purchase/orders', $payload)->assertRedirect('/purchase');

        $product->forceFill(['licensing_enabled' => false])->save();
        $this->get('/purchase')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('products', 0));
        $this->post('/purchase/orders', [...$payload, 'idempotency_key' => 'canonical-purchase-policy-2'])
            ->assertNotFound();
        $this->post('/purchase/orders', $payload)->assertRedirect('/purchase');
        $this->assertDatabaseCount('commerce_orders', 1);
        $this->assertDatabaseCount('entitlements', 0);
    }

    public function test_owner_purchase_control_blocks_new_requests_and_hides_product_without_rewriting_orders(): void
    {
        $customer = User::factory()->create(['email_verified_at' => now()]);
        $organization = app(OrganizationCreator::class)->create('Purchase Control Buyer', $customer->id);
        $product = app(CommercialProductPublisher::class)->publish('controlled-product', 'Controlled Product');
        $product->forceFill(['lifecycle' => 'available', 'purchase_enabled' => true])->save();

        $payload = [
            'organization_id' => $organization->getKey(),
            'product_id' => $product->getKey(),
            'idempotency_key' => 'before-owner-disable',
        ];

        $this->actingAs($customer)->post('/purchase/orders', $payload)
            ->assertRedirect('/purchase');

        $product->forceFill(['purchase_enabled' => false])->save();
        $this->actingAs($customer)->get('/purchase')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('products', 0));
        $this->actingAs($customer)->post('/purchase/orders', [
            ...$payload,
            'idempotency_key' => 'after-owner-disable',
        ])->assertNotFound();

        $product->forceFill(['purchase_enabled' => true, 'lifecycle' => 'retired'])->save();
        $this->actingAs($customer)->post('/purchase/orders', [
            ...$payload,
            'idempotency_key' => 'after-retirement',
        ])->assertNotFound();

        $this->assertDatabaseCount('commerce_orders', 1);
        $this->assertDatabaseHas('commerce_orders', [
            'idempotency_key' => 'before-owner-disable',
            'status' => 'requested',
        ]);
    }

    public function test_canonical_lifecycle_blocks_calibration_purchase_and_allows_cloudos_request(): void
    {
        $customer = User::factory()->create(['email_verified_at' => now()]);
        $organization = app(OrganizationCreator::class)->create('Canonical Buyer', $customer->id);
        app(KmjProductCatalog::class)->syncAll();

        $cloudOS = Product::query()->where('slug', CloudOSProductCatalog::SLUG)->firstOrFail();
        $calibration = Product::query()
            ->where('slug', KmjProductCatalog::CALIBRATION_SLUG)
            ->firstOrFail();

        $this->actingAs($customer)
            ->post('/purchase/orders', [
                'organization_id' => $organization->getKey(),
                'product_id' => $calibration->getKey(),
                'idempotency_key' => 'calibration-preview-order',
            ])
            ->assertNotFound();

        $this->assertDatabaseCount('commerce_orders', 0);

        $this->actingAs($customer)
            ->post('/purchase/orders', [
                'organization_id' => $organization->getKey(),
                'product_id' => $cloudOS->getKey(),
                'idempotency_key' => 'cloudos-order',
            ])
            ->assertRedirect('/purchase');

        $this->assertDatabaseHas('commerce_orders', [
            'organization_id' => $organization->getKey(),
            'product_id' => $cloudOS->getKey(),
            'status' => 'requested',
            'idempotency_key' => 'cloudos-order',
        ]);
    }

    public function test_cloudos_license_eligibility_appears_only_after_explicit_fulfillment(): void
    {
        $customer = User::factory()->create(['email_verified_at' => now()]);
        $operator = $this->createPasskeyOwner();
        $organization = app(OrganizationCreator::class)->create('CloudOS License Buyer', $customer->id);
        $products = app(KmjProductCatalog::class)->syncAll();
        $cloudOS = $products[CloudOSProductCatalog::SLUG];
        $orders = app(CommercialOrderService::class);
        $order = $orders->request(
            $organization->getKey(),
            $cloudOS->getKey(),
            $customer->id,
            'cloudos-license-order',
        );

        $orders->confirm(
            $order->getKey(),
            $operator->id,
            'INR',
            10000,
            'CLOUDOS-LICENSE-CONFIRMATION',
        );

        self::assertNull(
            app(CloudOSLicenseEligibility::class)
                ->eligibleEntitlement((string) $organization->getKey()),
        );

        $this->actingAs($operator)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/orders/'.$order->getKey().'/fulfill')
            ->assertRedirect('/operator');

        $eligible = app(CloudOSLicenseEligibility::class)
            ->eligibleEntitlement((string) $organization->getKey());

        self::assertNotNull($eligible);
        self::assertSame(CloudOSProductCatalog::CAPABILITY, $eligible->getAttribute('capability'));
        self::assertSame($cloudOS->getKey(), $eligible->getAttribute('product_id'));
    }

    public function test_canonical_fulfillment_requires_native_capability_and_owner_licensing_control(): void
    {
        $customer = User::factory()->create(['email_verified_at' => now()]);
        $operator = $this->createPasskeyOwner();
        $organization = app(OrganizationCreator::class)->create('Native Policy Buyer', $customer->id);
        $cloudOS = app(KmjProductCatalog::class)->syncAll()[CloudOSProductCatalog::SLUG];
        $wrong = app(EntitlementPolicyRegistry::class)->ensure(
            (string) $cloudOS->getKey(),
            'cloudos.generic.wrong',
            'product.access',
        );
        $wrong->forceFill(['created_at' => now()->subDay()])->save();
        $orders = app(CommercialOrderService::class);
        $order = $orders->request($organization->getKey(), $cloudOS->getKey(), $customer->id, 'native-policy-order');
        $orders->confirm($order->getKey(), $operator->id, 'INR', 10000, 'NATIVE-POLICY-UTR');

        $cloudOS->forceFill(['licensing_enabled' => false])->save();
        $this->actingAs($operator)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/orders/'.$order->getKey().'/fulfill')->assertStatus(409);
        $this->assertDatabaseCount('entitlements', 0);

        $cloudOS->forceFill(['licensing_enabled' => true])->save();
        $this->post('/operator/orders/'.$order->getKey().'/fulfill')->assertRedirect('/operator');
        $this->assertDatabaseHas('entitlements', [
            'idempotency_key' => 'commercial-order:'.$order->getKey(),
            'capability' => CloudOSProductCatalog::CAPABILITY,
        ]);
        $this->assertDatabaseMissing('entitlements', ['policy_id' => $wrong->getKey()]);
    }

    public function test_published_monthly_order_cannot_receive_permanent_entitlement(): void
    {
        $customer = User::factory()->create(['email_verified_at' => now()]);
        $operator = $this->createPasskeyOwner();
        $organization = app(OrganizationCreator::class)->create('Monthly Plan Buyer', $customer->id);
        $cloudOS = app(KmjProductCatalog::class)->syncAll()[CloudOSProductCatalog::SLUG];
        $selection = app(PublishedPlanSelection::class)->resolve(CloudOSProductCatalog::SLUG, 'Professional', 'monthly', 1);
        $orders = app(CommercialOrderService::class);
        $order = $orders->request($organization->getKey(), $cloudOS->getKey(), $customer->id, 'monthly-term-order', $selection);
        $orders->approveQuote($order->getKey(), $operator->id, 49900, 8982);
        $orders->acceptQuote($order->getKey(), $customer->id, 58882);
        $orders->confirm($order->getKey(), $operator->id, 'INR', 58882, 'MONTHLY-TERM-UTR');

        $this->actingAs($operator)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/orders/'.$order->getKey().'/fulfill')->assertStatus(409);
        $this->get('/operator')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('recentOrders.0.fulfillment_state', 'blocked_term_contract'));

        $quoteUrl = '/operator/orders/'.$order->getKey().'/quote';
        $this->get($quoteUrl)->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('operator-order-quote')
                ->where('paidTermPreview.status', 'illustration_only')
                ->where('paidTermPreview.plan', 'professional')
                ->where('paidTermPreview.period', 'monthly')
                ->has('paidTermPreview.starts_at')
                ->has('paidTermPreview.expires_at'));
        $this->actingAs($customer)->withSession(['auth.password_confirmed_at' => time()])
            ->get($quoteUrl)->assertForbidden();

        app(OrderRefundRecorder::class)->record($operator->id, $order->getKey(), 100, 'Partial refund', 'term-preview-refund');
        $this->actingAs($operator)->withSession(['auth.password_confirmed_at' => time()])
            ->get($quoteUrl)->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('paidTermPreview.status', 'review_required')
                ->missing('paidTermPreview.expires_at'));
        $this->assertDatabaseCount('entitlements', 0);
        $this->assertDatabaseCount('kslp_licenses', 0);
    }

    public function test_missing_request_evidence_cannot_fall_back_to_permanent_grant(): void
    {
        $operator = $this->createPasskeyOwner();
        $organization = app(OrganizationCreator::class)->create('Missing Evidence Buyer', $operator->id);
        $product = app(KmjProductCatalog::class)->syncAll()[CloudOSProductCatalog::SLUG];
        $orders = app(CommercialOrderService::class);
        $order = $orders->request($organization->getKey(), $product->getKey(), $operator->id, 'missing-term-evidence');
        $orders->confirm($order->getKey(), $operator->id, 'INR', 10000, 'MISSING-EVIDENCE-UTR');
        DB::table('commerce_ledger')->where('order_id', $order->getKey())
            ->where('event_type', 'commerce.order.requested')->delete();

        $this->actingAs($operator)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/orders/'.$order->getKey().'/fulfill')->assertStatus(409);
        $this->post('/operator/orders/'.$order->getKey().'/sandbox-license')->assertStatus(409);
        $this->assertDatabaseCount('entitlements', 0);
    }

    public function test_mismatched_request_product_or_actor_blocks_legacy_fulfillment(): void
    {
        $operator = $this->createPasskeyOwner();
        $other = User::factory()->create();
        $organization = app(OrganizationCreator::class)->create('Evidence Buyer', $operator->id);
        $product = app(KmjProductCatalog::class)->syncAll()[CloudOSProductCatalog::SLUG];
        $orders = app(CommercialOrderService::class);
        $order = $orders->request($organization->getKey(), $product->getKey(), $operator->id, 'mismatched-term-evidence');
        $orders->confirm($order->getKey(), $operator->id, 'INR', 10000, 'MISMATCHED-EVIDENCE-UTR');
        $ledger = DB::table('commerce_ledger')->where('order_id', $order->getKey())
            ->where('event_type', 'commerce.order.requested');
        $original = (clone $ledger)->first();
        self::assertNotNull($original);
        (clone $ledger)->update(['payload' => json_encode(['product_id' => 'other-product', 'status' => 'requested'], JSON_THROW_ON_ERROR)]);

        $this->actingAs($operator)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/orders/'.$order->getKey().'/fulfill')->assertStatus(409);
        $this->post('/operator/orders/'.$order->getKey().'/sandbox-license')->assertStatus(409);

        (clone $ledger)->update(['payload' => $original->payload, 'actor_user_id' => $other->id]);
        $this->post('/operator/orders/'.$order->getKey().'/fulfill')->assertStatus(409);
        $this->post('/operator/orders/'.$order->getKey().'/sandbox-license')->assertStatus(409);
        $this->assertDatabaseCount('entitlements', 0);
    }

    public function test_paid_term_preparation_is_owner_only_idempotent_and_never_grants_access(): void
    {
        $customer = User::factory()->create(['email_verified_at' => now()]);
        $operator = $this->createPasskeyOwner();
        $organization = app(OrganizationCreator::class)->create('Prepared Term Buyer', $customer->id);
        $product = app(KmjProductCatalog::class)->syncAll()[CloudOSProductCatalog::SLUG];
        $selection = app(PublishedPlanSelection::class)->resolve(CloudOSProductCatalog::SLUG, 'Professional', 'monthly', 1);
        $orders = app(CommercialOrderService::class);
        $order = $orders->request($organization->getKey(), $product->getKey(), $customer->id, 'prepared-paid-term', $selection);
        $orders->approveQuote($order->getKey(), $operator->id, 49900, 8982);
        $orders->acceptQuote($order->getKey(), $customer->id, 58882);
        $orders->confirm($order->getKey(), $operator->id, 'INR', 58882, 'PREPARED-TERM-UTR');
        $service = app(CloudOSPaidOrderTermPreparation::class);

        try {
            $service->prepare($customer->id, $order->getKey(), 'Unauthorized preparation');
            self::fail('Customer cannot prepare a paid term.');
        } catch (\DomainException $exception) {
            self::assertSame('CLOUDOS_PAID_TERM_OWNER_REQUIRED', $exception->getMessage());
        }
        $this->assertDatabaseCount('cloudos_paid_order_terms', 0);
        $plan = DB::table('plans')->where('product_id', $product->getKey())
            ->where('code', 'cloudos.professional');
        $plan->update(['status' => 'disabled']);
        try {
            $service->prepare($operator->id, $order->getKey(), 'Disabled native plan');
            self::fail('An unavailable native plan cannot prepare a paid term.');
        } catch (\DomainException $exception) {
            self::assertSame('KSLP_ENTITLEMENT_POLICY_NOT_CONFIGURED', $exception->getMessage());
        }
        $this->assertDatabaseCount('cloudos_paid_order_terms', 0);
        $plan->update(['status' => 'active']);
        try {
            $service->prepare($operator->id, $order->getKey(), 'Empty native plan');
            self::fail('A plan with no native features or limits cannot prepare a paid term.');
        } catch (\DomainException $exception) {
            self::assertSame('KSLP_ENTITLEMENT_POLICY_NOT_CONFIGURED', $exception->getMessage());
        }
        $this->assertDatabaseCount('cloudos_paid_order_terms', 0);
        // Synthetic test-only native profile. Do not invent production plan features.
        $plan->update(['features' => json_encode(['hosting' => true], JSON_THROW_ON_ERROR)]);

        $first = $service->prepare($operator->id, $order->getKey(), 'Verified manual order');
        $retry = $service->prepare($operator->id, $order->getKey(), 'Retry original order');
        self::assertSame($first->order_id, $retry->order_id);
        self::assertSame('Verified manual order', $retry->reason);
        self::assertSame('professional', $retry->plan);
        self::assertSame('monthly', $retry->period);
        $this->assertDatabaseCount('cloudos_paid_order_terms', 1);
        $this->assertDatabaseCount('entitlements', 0);
        $this->assertDatabaseCount('kslp_licenses', 0);

        app(OrderRefundRecorder::class)->record($operator->id, $order->getKey(), 100, 'Partial refund', 'prepared-term-refund');
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('CLOUDOS_PAID_REFUND_REVIEW_REQUIRED');
        $service->prepare($operator->id, $order->getKey(), 'Retry after refund');
    }

    public function test_prepared_paid_order_links_exact_grant_and_native_record_atomically(): void
    {
        $customer = User::factory()->create(['email_verified_at' => now()]);
        $operator = $this->createPasskeyOwner();
        $organization = app(OrganizationCreator::class)->create('Linked Term Buyer', $customer->id);
        $product = app(KmjProductCatalog::class)->syncAll()[CloudOSProductCatalog::SLUG];
        DB::table('plans')->where('product_id', $product->getKey())
            ->where('code', 'cloudos.professional')
            ->update(['features' => json_encode(['hosting' => true], JSON_THROW_ON_ERROR)]);
        $selection = app(PublishedPlanSelection::class)->resolve(CloudOSProductCatalog::SLUG, 'Professional', 'monthly', 1);
        $orders = app(CommercialOrderService::class);
        $order = $orders->request($organization->getKey(), $product->getKey(), $customer->id, 'linked-paid-term', $selection);
        $orders->approveQuote($order->getKey(), $operator->id, 49900, 8982);
        $orders->acceptQuote($order->getKey(), $customer->id, 58882);
        $orders->confirm($order->getKey(), $operator->id, 'INR', 58882, 'LINKED-TERM-UTR');
        $control = app(KslpLicenseControlPlane::class);

        try {
            $control->issuePreparedPaidOrder($operator->id, $order->getKey(), 'No preparation');
            self::fail('A paid term must be explicitly prepared first.');
        } catch (\DomainException $exception) {
            self::assertSame('CLOUDOS_PAID_TERM_PREPARATION_REQUIRED', $exception->getMessage());
        }
        app(CloudOSPaidOrderTermPreparation::class)->prepare($operator->id, $order->getKey(), 'Prepare linked term');
        $license = $control->issuePreparedPaidOrder($operator->id, $order->getKey(), 'Issue linked term');
        $retry = $control->issuePreparedPaidOrder($operator->id, $order->getKey(), 'Retry linked term');
        self::assertSame($license['id'], $retry['id']);
        $term = DB::table('cloudos_paid_order_terms')->where('order_id', $order->getKey())->first();
        $grant = Entitlement::query()->findOrFail($term->entitlement_id);
        self::assertSame($organization->getKey(), $grant->organization_id);
        self::assertSame('commercial-order:'.$order->getKey(), $grant->idempotency_key);
        self::assertSame($order->getKey(), $license['commercial_order_id']);
        self::assertSame($organization->getKey(), $license['customer_id']);
        self::assertSame('professional', $license['plan']);
        self::assertNull($license['grace_until']);
        $this->assertDatabaseCount('entitlements', 1);
        $this->assertDatabaseCount('kslp_licenses', 1);
        $this->assertDatabaseCount('kslp_license_events', 1);

        $signer = $this->createMock(KslpSigner::class);
        $signer->expects(self::never())->method('sign');
        $signer->expects(self::never())->method('kid');
        try {
            $control->lease($license['id'], 'not-activated', $signer);
            self::fail('Order-linked signing must remain disabled.');
        } catch (\DomainException $exception) {
            self::assertSame('KSLP_PAID_ORDER_ACTIVATION_NOT_ENABLED', $exception->getMessage());
        }
        try {
            $control->renew($license['id'], Carbon::instance(now()->addYear()), (string) $operator->id, 'Unlinked renewal');
            self::fail('A generic renewal must not extend an order-linked term.');
        } catch (\DomainException $exception) {
            self::assertSame('KSLP_PAID_ORDER_LIFECYCLE_NOT_ENABLED', $exception->getMessage());
        }

        $access = app(CloudOSPaidOrderAccess::class);
        $access->assertEligible($order->getKey(), $organization->getKey(), $license['id']);
        DB::table('kslp_licenses')->where('id', $license['id'])->update(['plan' => 'business']);
        try {
            $access->assertEligible($order->getKey(), $organization->getKey(), $license['id']);
            self::fail('A changed native plan must not pass order-linked access checks.');
        } catch (\DomainException $exception) {
            self::assertSame('CLOUDOS_PAID_GRANT_LINK_CONFLICT', $exception->getMessage());
        }
        DB::table('kslp_licenses')->where('id', $license['id'])->update(['plan' => 'professional']);

        $keyPair = sodium_crypto_sign_keypair();
        $server = 'ed25519:'.rtrim(strtr(base64_encode(sodium_crypto_sign_publickey($keyPair)), '+/', '-_'), '=');
        $makeProof = function () use ($license, $server, $keyPair): array {
            $challenge = app(KslpActivationProof::class)->challenge($license['id'], $server);
            $signature = sodium_crypto_sign_detached('KSLP-ACTIVATE-v1|'.$license['id'].'|'.$challenge['nonce'], sodium_crypto_sign_secretkey($keyPair));

            return [$challenge['challenge_id'], $challenge['nonce'], rtrim(strtr(base64_encode($signature), '+/', '-_'), '=')];
        };
        $proof = $makeProof();
        try {
            $control->activatePreparedPaidOrder($operator, $order->getKey(), $organization->getKey(), $license['id'], $server, str_repeat('a', 64), 'paid-device-binding', ...$proof);
            self::fail('A platform operator without tenant membership cannot bind the device.');
        } catch (\DomainException $exception) {
            self::assertSame('KSLP_PAID_ORDER_ACTIVATION_DENIED', $exception->getMessage());
        }
        $binding = $control->activatePreparedPaidOrder($customer, $order->getKey(), $organization->getKey(), $license['id'], $server, str_repeat('a', 64), 'paid-device-binding', ...$proof);
        try {
            $control->activatePreparedPaidOrder($customer, $order->getKey(), $organization->getKey(), $license['id'], $server, str_repeat('a', 64), 'paid-device-binding', ...$proof);
            self::fail('A consumed possession proof cannot be replayed.');
        } catch (\DomainException $exception) {
            self::assertSame('KSLP_REPLAY', $exception->getMessage());
        }
        $again = $control->activatePreparedPaidOrder($customer, $order->getKey(), $organization->getKey(), $license['id'], $server, str_repeat('a', 64), 'paid-device-binding', ...$makeProof());
        self::assertSame($binding['id'], $again['id']);
        $this->assertDatabaseCount('kslp_activations', 1);

        $signingPair = sodium_crypto_sign_keypair();
        $public = sodium_crypto_sign_publickey($signingPair);
        $kid = 'paid-lease-test-key';
        app(KslpKeyRegistry::class)->publish($kid, 'license', rtrim(strtr(base64_encode($public), '+/', '-_'), '='));
        $nativeSigner = $this->createMock(KslpSigner::class);
        $nativeSigner->method('kid')->willReturn($kid);
        $nativeSigner->expects(self::once())->method('sign')->willReturnCallback(
            fn (string $message): string => sodium_crypto_sign_detached($message, sodium_crypto_sign_secretkey($signingPair)),
        );
        [$challengeId, $nonce, $signature] = $makeProof();
        $token = $control->leasePreparedPaidOrder($customer, $order->getKey(), $organization->getKey(), $license['id'], $binding['id'], $challengeId, $nonce, $signature, $nativeSigner);
        $now = now()->getTimestamp();
        $claims = app(KslpOfflineLeaseGuard::class)->verifyPaid($token, fn (string $key): ?string => $key === $kid ? $public : null, $server, $organization->getKey(), $binding['id'], $license['id'], $now, $now, 1);
        try {
            app(KslpOfflineLeaseGuard::class)->verifyPaid($token, fn (string $key): ?string => $key === $kid ? $public : null, $server, 'foreign-organization', $binding['id'], $license['id'], $now, $now, 1);
            self::fail('An authentic paid lease cannot be reused by another organization.');
        } catch (\DomainException $exception) {
            self::assertSame('KSLP_ACTIVATION_CONFLICT', $exception->getMessage());
        }
        try {
            app(KslpOfflineLeaseGuard::class)->verifyPaid($token, fn (string $key): ?string => $key === $kid ? $public : null, $server, $organization->getKey(), $binding['id'], $license['id'], $now + 300, $now, 1);
            self::fail('A paid lease is invalid at its exact expiry.');
        } catch (\DomainException $exception) {
            self::assertSame('KSLP_EXPIRED', $exception->getMessage());
        }
        self::assertSame($organization->getKey(), $claims['customer_id']);
        self::assertSame(300, $claims['exp'] - $claims['iat']);
        self::assertNull($claims['grace_until']);

        $shortKid = 'paid-lease-short-key';
        $shortExpiry = now()->addSeconds(90);
        app(KslpKeyRegistry::class)->publish($shortKid, 'license', rtrim(strtr(base64_encode($public), '+/', '-_'), '='), 'active', null, $shortExpiry);
        $wrongPair = sodium_crypto_sign_keypair();
        $wrongSigner = $this->createMock(KslpSigner::class);
        $wrongSigner->method('kid')->willReturn($shortKid);
        $wrongSigner->expects(self::once())->method('sign')->willReturnCallback(
            fn (string $message): string => sodium_crypto_sign_detached($message, sodium_crypto_sign_secretkey($wrongPair)),
        );
        [$challengeId, $nonce, $signature] = $makeProof();
        try {
            $control->leasePreparedPaidOrder($customer, $order->getKey(), $organization->getKey(), $license['id'], $binding['id'], $challengeId, $nonce, $signature, $wrongSigner);
            self::fail('An unregistered private key cannot sign a paid lease.');
        } catch (\DomainException $exception) {
            self::assertSame('KSLP_PAID_SIGNER_KEY_MISMATCH', $exception->getMessage());
        }
        $this->assertDatabaseHas('kslp_activation_challenges', ['id' => $challengeId, 'used_at' => null]);

        $shortSigner = $this->createMock(KslpSigner::class);
        $shortSigner->method('kid')->willReturn($shortKid);
        $shortSigner->expects(self::once())->method('sign')->willReturnCallback(
            fn (string $message): string => sodium_crypto_sign_detached($message, sodium_crypto_sign_secretkey($signingPair)),
        );
        $shortToken = $control->leasePreparedPaidOrder($customer, $order->getKey(), $organization->getKey(), $license['id'], $binding['id'], $challengeId, $nonce, $signature, $shortSigner);
        $now = now()->getTimestamp();
        $shortClaims = app(KslpOfflineLeaseGuard::class)->verify($shortToken, fn (string $key): ?string => $key === $shortKid ? $public : null, $server, $binding['id'], $license['id'], $now, $now, 1);
        self::assertSame($shortExpiry->getTimestamp(), $shortClaims['exp']);

        app(KslpKeyRegistry::class)->publish($shortKid, 'license', rtrim(strtr(base64_encode($public), '+/', '-_'), '='), 'retiring', null, $shortExpiry);
        [$challengeId, $nonce, $signature] = $makeProof();
        try {
            $control->leasePreparedPaidOrder($customer, $order->getKey(), $organization->getKey(), $license['id'], $binding['id'], $challengeId, $nonce, $signature, $shortSigner);
            self::fail('A retiring key must not issue new paid leases.');
        } catch (\DomainException $exception) {
            self::assertSame('KSLP_PAID_SIGNING_KEY_NOT_ACTIVE', $exception->getMessage());
        }
        $this->assertDatabaseHas('kslp_activation_challenges', ['id' => $challengeId, 'used_at' => null]);

        self::assertNull(app(CloudOSLicenseEligibility::class)->eligibleEntitlement($organization->getKey()));
        app(OrderRefundRecorder::class)->record($operator->id, $order->getKey(), 100, 'Partial refund', 'linked-term-refund');
        try {
            $control->activatePreparedPaidOrder($customer, $order->getKey(), $organization->getKey(), $license['id'], $server, str_repeat('a', 64), 'paid-device-binding', ...$makeProof());
            self::fail('Refunded orders cannot bind or replay a device.');
        } catch (\DomainException $exception) {
            self::assertSame('CLOUDOS_PAID_REFUND_REVIEW_REQUIRED', $exception->getMessage());
        }
        [$challengeId, $nonce, $signature] = $makeProof();
        try {
            $control->leasePreparedPaidOrder($customer, $order->getKey(), $organization->getKey(), $license['id'], $binding['id'], $challengeId, $nonce, $signature, $nativeSigner);
            self::fail('A refund must prevent a new signed lease.');
        } catch (\DomainException $exception) {
            self::assertSame('CLOUDOS_PAID_REFUND_REVIEW_REQUIRED', $exception->getMessage());
        }
        try {
            $access->assertEligible($order->getKey(), $organization->getKey(), $license['id']);
            self::fail('A refunded term cannot authorize new native access.');
        } catch (\DomainException $exception) {
            self::assertSame('CLOUDOS_PAID_REFUND_REVIEW_REQUIRED', $exception->getMessage());
        }
        try {
            $control->issuePreparedPaidOrder($operator->id, $order->getKey(), 'Retry refunded term');
            self::fail('A refunded order must not replay issuance.');
        } catch (\DomainException $exception) {
            self::assertSame('CLOUDOS_PAID_REFUND_REVIEW_REQUIRED', $exception->getMessage());
        }
        app(OrderRefundRecorder::class)->record($operator->id, $order->getKey(), 58782, 'Remaining refund', 'linked-term-final-refund');
        $revoker = app(RefundEntitlementRevoker::class);
        $result = $revoker->revoke($operator->id, $order->getKey());
        self::assertSame(1, $result['revoked']);
        self::assertSame('revoked', $grant->fresh()->status);
        $this->assertDatabaseHas('kslp_licenses', ['id' => $license['id'], 'status' => 'revoked']);
        self::assertSame(1, $revoker->revoke($operator->id, $order->getKey())['already_revoked']);
        $this->assertDatabaseCount('kslp_license_events', 3);
    }

    public function test_expired_paid_term_renews_only_with_an_explicit_new_order(): void
    {
        $customer = User::factory()->create(['email_verified_at' => now()]);
        $operator = $this->createPasskeyOwner();
        $organization = app(OrganizationCreator::class)->create('Renewal Buyer', $customer->id);
        $product = app(KmjProductCatalog::class)->syncAll()[CloudOSProductCatalog::SLUG];
        DB::table('plans')->where('product_id', $product->getKey())
            ->where('code', 'cloudos.professional')
            ->update(['features' => json_encode(['hosting' => true], JSON_THROW_ON_ERROR)]);
        $selection = app(PublishedPlanSelection::class)->resolve(CloudOSProductCatalog::SLUG, 'Professional', 'monthly', 1);
        $orders = app(CommercialOrderService::class);
        $prepare = app(CloudOSPaidOrderTermPreparation::class);
        $control = app(KslpLicenseControlPlane::class);
        $paidOrder = function (string $key) use ($orders, $organization, $product, $customer, $operator, $selection): string {
            $order = $orders->request($organization->getKey(), $product->getKey(), $customer->id, $key, $selection);
            $orders->approveQuote($order->getKey(), $operator->id, 49900, 8982);
            $orders->acceptQuote($order->getKey(), $customer->id, 58882);
            $orders->confirm($order->getKey(), $operator->id, 'INR', 58882, $key.'-UTR');

            return (string) $order->getKey();
        };

        $this->travelTo(Carbon::parse('2027-01-31 12:00:00', 'Asia/Kolkata'));
        $firstOrder = $paidOrder('initial-renewal-test');
        $prepare->prepare($operator->id, $firstOrder, 'Prepare initial term');
        $first = $control->issuePreparedPaidOrder($operator->id, $firstOrder, 'Issue initial term');

        $this->travelTo(Carbon::parse('2027-02-15 12:00:00', 'Asia/Kolkata'));
        $earlyOrder = $paidOrder('early-renewal-test');
        try {
            $prepare->prepare($operator->id, $earlyOrder, 'Early successor', $firstOrder);
            self::fail('Overlapping paid terms must be denied.');
        } catch (\DomainException $exception) {
            self::assertSame('CLOUDOS_PAID_RENEWAL_PREDECESSOR_INVALID', $exception->getMessage());
        }

        $this->travelTo(Carbon::parse('2027-03-01 12:00:00', 'Asia/Kolkata'));
        $nextOrder = $paidOrder('successor-renewal-test');
        try {
            $prepare->prepare($operator->id, $nextOrder, 'Unlinked successor');
            self::fail('Renewal must name the exact previous paid order.');
        } catch (\DomainException $exception) {
            self::assertSame('CLOUDOS_PAID_RENEWAL_PREDECESSOR_REQUIRED', $exception->getMessage());
        }
        DB::table('cloudos_paid_order_terms')->where('order_id', $firstOrder)
            ->update(['confirmation_sha256' => str_repeat('0', 64)]);
        try {
            $prepare->prepare($operator->id, $nextOrder, 'Tampered predecessor', $firstOrder);
            self::fail('Renewal cannot use altered predecessor payment evidence.');
        } catch (\DomainException $exception) {
            self::assertSame('CLOUDOS_PAID_RENEWAL_PREDECESSOR_INVALID', $exception->getMessage());
        }
        $this->assertDatabaseCount('cloudos_paid_order_terms', 1);
        DB::table('cloudos_paid_order_terms')->where('order_id', $firstOrder)
            ->update(['confirmation_sha256' => hash('sha256', 'initial-renewal-test-UTR')]);
        $prepared = $prepare->prepare($operator->id, $nextOrder, 'Prepare successor', $firstOrder);
        $competingOrder = $paidOrder('competing-renewal-test');
        try {
            $prepare->prepare($operator->id, $competingOrder, 'Competing successor', $firstOrder);
            self::fail('A predecessor cannot reserve two renewal orders.');
        } catch (\DomainException $exception) {
            self::assertSame('CLOUDOS_PAID_RENEWAL_ALREADY_PREPARED', $exception->getMessage());
        }
        $this->assertDatabaseCount('cloudos_paid_order_terms', 2);
        self::assertSame($firstOrder, $prepared->previous_order_id);
        $next = $control->issuePreparedPaidOrder($operator->id, $nextOrder, 'Issue successor');
        $again = $control->issuePreparedPaidOrder($operator->id, $nextOrder, 'Replay successor');
        self::assertSame($next['id'], $again['id']);
        self::assertNotSame($first['id'], $next['id']);
        self::assertSame($first['expires_at'], DB::table('kslp_licenses')->where('id', $first['id'])->value('expires_at'));
        $this->assertDatabaseCount('cloudos_paid_order_terms', 2);
        $this->assertDatabaseCount('entitlements', 2);
        $this->assertDatabaseCount('kslp_licenses', 2);
        $this->assertDatabaseCount('kslp_activations', 0);

        $another = $paidOrder('duplicate-renewal-test');
        try {
            $prepare->prepare($operator->id, $another, 'Reuse old predecessor', $firstOrder);
            self::fail('An older term cannot reserve a successor.');
        } catch (\DomainException $exception) {
            self::assertSame('CLOUDOS_PAID_RENEWAL_PREDECESSOR_INVALID', $exception->getMessage());
        }

        // A paid early renewal is only prepared until its exact boundary.
        $scheduledOrder = $paidOrder('scheduled-renewal-test');
        $scheduled = $prepare->prepare($operator->id, $scheduledOrder, 'Reserve next period', $nextOrder, 'scheduled_renewal');
        self::assertSame('scheduled_renewal', $scheduled->transition);
        self::assertSame(Carbon::parse($next['expires_at'], 'UTC')->getTimestamp(), Carbon::parse($scheduled->starts_at, 'UTC')->getTimestamp());
        try {
            $control->issuePreparedPaidOrder($operator->id, $scheduledOrder, 'Premature issue');
            self::fail('Future renewal cannot issue access early.');
        } catch (\DomainException $exception) {
            self::assertSame('CLOUDOS_PAID_TERM_NOT_STARTED', $exception->getMessage());
        }
        $this->assertDatabaseCount('kslp_licenses', 2);

        $this->travelTo(Carbon::parse('2027-04-01 12:00:00', 'Asia/Kolkata'));
        $renewed = $control->issuePreparedPaidOrder($operator->id, $scheduledOrder, 'Issue next period');
        self::assertSame('professional', $renewed['plan']);
        self::assertSame($next['expires_at'], DB::table('kslp_licenses')->where('id', $next['id'])->value('expires_at'));
        $this->assertDatabaseCount('kslp_licenses', 3);

        // An explicitly requested upgrade buys a full new Business term.
        // It does not reprice or cancel the remaining Professional term.
        DB::table('plans')->where('product_id', $product->getKey())
            ->where('code', 'cloudos.business')
            ->update(['features' => json_encode(['hosting' => true], JSON_THROW_ON_ERROR)]);
        $businessSelection = app(PublishedPlanSelection::class)->resolve(CloudOSProductCatalog::SLUG, 'Business', 'monthly', 1);
        $upgradeOrder = $orders->request($organization->getKey(), $product->getKey(), $customer->id, 'scheduled-upgrade-test', $businessSelection);
        $orders->approveQuote($upgradeOrder->getKey(), $operator->id, 149900, 26982);
        $orders->acceptQuote($upgradeOrder->getKey(), $customer->id, 176882);
        $orders->confirm($upgradeOrder->getKey(), $operator->id, 'INR', 176882, 'scheduled-upgrade-UTR');
        $upgrade = $prepare->prepare($operator->id, $upgradeOrder->getKey(), 'Reserve Business period', $scheduledOrder, 'scheduled_upgrade');
        self::assertSame('business', $upgrade->plan);
        try {
            $control->issuePreparedPaidOrder($operator->id, $upgradeOrder->getKey(), 'Premature upgrade');
            self::fail('The new plan must not begin before the paid boundary.');
        } catch (\DomainException $exception) {
            self::assertSame('CLOUDOS_PAID_TERM_NOT_STARTED', $exception->getMessage());
        }

        $this->travelTo(Carbon::parse('2027-05-01 12:00:00', 'Asia/Kolkata'));
        $upgraded = $control->issuePreparedPaidOrder($operator->id, $upgradeOrder->getKey(), 'Issue Business period');
        self::assertSame('business', $upgraded['plan']);
        self::assertSame($renewed['expires_at'], DB::table('kslp_licenses')->where('id', $renewed['id'])->value('expires_at'));
        $this->assertDatabaseCount('kslp_licenses', 4);
        $this->assertDatabaseCount('entitlements', 4);
        $this->assertDatabaseCount('kslp_activations', 0);
    }

    public function test_order_retry_requires_original_request_ledger_evidence(): void
    {
        $customer = User::factory()->create();
        $organization = app(OrganizationCreator::class)->create('Retry Evidence Buyer', $customer->id);
        $product = app(CommercialProductPublisher::class)->publish('retry-evidence-product', 'Retry Evidence Product');
        $orders = app(CommercialOrderService::class);
        $order = $orders->request($organization->getKey(), $product->getKey(), $customer->id, 'request-retry-evidence');
        $this->assertSame($order->getKey(), $orders->request($organization->getKey(), $product->getKey(), $customer->id, 'request-retry-evidence')->getKey());
        DB::table('commerce_ledger')->where('order_id', $order->getKey())
            ->where('event_type', 'commerce.order.requested')->delete();

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Existing order request evidence requires review.');
        $orders->request($organization->getKey(), $product->getKey(), $customer->id, 'request-retry-evidence');
    }

    public function test_full_refund_before_fulfillment_prevents_entitlement_issue(): void
    {
        $customer = User::factory()->create(['email_verified_at' => now()]);
        $operator = $this->createPasskeyOwner();
        $organization = app(OrganizationCreator::class)->create('Refunded Buyer', $customer->id);
        $product = app(CommercialProductPublisher::class)->publish('refunded-before-fulfillment', 'Refunded Product');
        $orders = app(CommercialOrderService::class);
        $order = $orders->request($organization->getKey(), $product->getKey(), $customer->id, 'refund-before-fulfillment');
        $orders->confirm($order->getKey(), $operator->id, 'INR', 10000, 'REFUNDED-BEFORE-ISSUE');
        app(OrderRefundRecorder::class)->record($operator->id, $order->getKey(), 10000, 'Full refund', 'refund-before-issue');

        $this->actingAs($operator)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/orders/'.$order->getKey().'/fulfill')->assertStatus(409);
        $this->assertDatabaseCount('entitlements', 0);
    }

    public function test_regular_user_cannot_confirm_payment(): void
    {
        $customer = User::factory()->create(['email_verified_at' => now()]);
        $organization = app(OrganizationCreator::class)->create('Customer Org', $customer->id);
        $product = app(CommercialProductPublisher::class)->publish('customer-product', 'Customer Product');
        $order = app(CommercialOrderService::class)->request(
            $organization->getKey(),
            $product->getKey(),
            $customer->id,
            'customer-order-1',
        );

        $this->actingAs($customer)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/orders/'.$order->getKey().'/confirm', [
                'currency' => 'INR',
                'amount_minor' => 10000,
                'confirmation_reference' => 'FORBIDDEN-CONFIRM',
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('commerce_orders', [
            'id' => $order->getKey(),
            'status' => 'requested',
        ]);
    }

    private function createPasskeyOwner(): User
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
            'is_platform_owner' => true,
            'platform_owner_granted_at' => now(),
        ]);

        DB::table('passkeys')->insert([
            'user_id' => $user->id,
            'name' => 'Revenue owner passkey',
            'credential_id' => 'manual-sales-owner-'.$user->id,
            'credential' => '{}',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user;
    }
}
