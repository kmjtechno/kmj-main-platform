<?php

namespace Tests\Feature;

use App\Models\LicenseAuditEvent;
use App\Models\User;
use App\Services\Commerce\CloudOSProductCatalog;
use App\Services\Commerce\KmjProductCatalog;
use App\Services\Commerce\OrderRefundRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use KMJ\MainPlatform\Commerce\Services\CommercialOrderService;
use KMJ\MainPlatform\Entitlements\Models\Entitlement;
use KMJ\MainPlatform\Organizations\Services\OrganizationCreator;
use Tests\TestCase;

final class PlatformOwnerConsoleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Inertia HTTP assertions do not require bundled browser assets.
        // Real frontend compilation remains a separate mandatory release gate.
        $this->withoutVite();
    }

    public function test_super_admin_development_profile_requires_verified_owner_passkey(): void
    {
        $url = '/operator/super-admin/development-profile';

        $this->getJson($url)->assertUnauthorized();

        $regular = User::factory()->create(['email_verified_at' => now()]);
        $this->actingAs($regular)->withSession(['auth.password_confirmed_at' => time()])
            ->getJson($url)->assertForbidden();

        $owner = $this->createPasskeyOwner();
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->getJson($url)->assertForbidden();

        $owner->forceFill([
            'email' => 'kmjtechno.net@gmail.com',
            'email_verified_at' => null,
        ])->save();
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->getJson($url)->assertForbidden();

        $owner->forceFill(['email_verified_at' => now()])->save();
        app(KmjProductCatalog::class)->syncAll();

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->getJson($url)
            ->assertOk()
            ->assertJsonPath('profile', 'kmj.super-admin.hyperspeed')
            ->assertJsonPath('subject.email', $owner->email)
            ->assertJsonPath('scope.logical_task_backlog', 'unmetered')
            ->assertJsonPath('execution.max_parallel_jobs', 'signed-entitlement-and-current-resources')
            ->assertJsonPath('cost.unapproved_spend_inr_minor', 0)
            ->assertJsonPath('cost.automatic_paid_fallback_enabled', false)
            ->assertJsonPath('grants_product_license', false)
            ->assertJsonPath('changes_entitlements', false)
            ->assertJsonCount(15, 'scope.registered_product_slugs');
    }

    public function test_confirmed_super_admin_email_does_not_grant_owner_access(): void
    {
        $user = User::factory()->create([
            'email' => 'kmjtechno.net@gmail.com',
            'email_verified_at' => now(),
            'is_platform_owner' => false,
        ]);

        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
            ->getJson('/operator/super-admin/development-profile')
            ->assertForbidden();

        $user->forceFill([
            'is_platform_owner' => true,
            'platform_owner_granted_at' => now(),
        ])->save();

        // Even an owner with the exact confirmed email needs a registered passkey.
        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
            ->getJson('/operator/super-admin/development-profile')
            ->assertForbidden();
    }

    public function test_other_verified_platform_owner_cannot_open_single_account_super_admin_profile(): void
    {
        $other = $this->createPasskeyOwner();
        $this->actingAs($other)->withSession(['auth.password_confirmed_at' => time()])
            ->getJson('/operator/super-admin/development-profile')
            ->assertForbidden();
    }

    public function test_super_admin_route_is_owner_only_and_keeps_legacy_operator_url(): void
    {
        $regular = User::factory()->create(['email_verified_at' => now()]);

        $this->actingAs($regular)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get('/super-admin')->assertForbidden();

        $owner = $this->createPasskeyOwner();

        $this->actingAs($owner)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get('/super-admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('operator')
                ->has('metrics')
                ->has('catalogProducts'));

        $this->actingAs($owner)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get('/operator')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('operator'));

        $this->assertSame('/super-admin', route('super-admin.index', absolute: false));
        $this->assertSame('/operator', route('operator.index', absolute: false));
    }

    public function test_regular_user_cannot_open_operator_console(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);

        $response = $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get('/operator');

        $response->assertForbidden();
    }

    public function test_platform_owner_without_passkey_is_rejected(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
            'is_platform_owner' => true,
            'platform_owner_granted_at' => now(),
        ]);

        $response = $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get('/operator');

        $response->assertForbidden();
    }

    public function test_passkey_enabled_platform_owner_can_open_operator_console(): void
    {
        $user = $this->createPasskeyOwner();

        $response = $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get('/operator');

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('operator')
            ->where('metrics.users', 1)
            ->where('metrics.customers', 0)
            ->where('metrics.organizations', 0)
            ->where('metrics.entitlements', 0)
            ->where('metrics.orders', 0)
            ->where('metrics.confirmed_orders', 0)
            ->where('metrics.confirmed_inr_revenue_minor', 0)
            ->has('recentOrders', 0));
    }

    public function test_operator_console_exposes_canonical_product_and_licensing_matrix(): void
    {
        $user = $this->createPasskeyOwner();
        app(KmjProductCatalog::class)->syncAll();

        $response = $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get('/operator');

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('operator')
            ->has('catalogProducts', 15)
            ->where('canonicalProductCount', 15)
            ->has('missingCanonicalSlugs', 0)
            ->where('catalogProducts.0.active_policy_count', 1)
            ->where('catalogProducts.0.active_entitlement_count', 0)
            ->has('catalogProducts.0.lifecycle')
            ->has('catalogProducts.0.is_public')
            ->has('catalogProducts.0.purchase_enabled')
            ->has('catalogProducts.0.licensing_enabled')
            ->has('catalogProducts.0.image_path'));
    }

    public function test_customer_dashboard_separates_public_catalog_from_owned_entitlements(): void
    {
        $customer = User::factory()->create(['email_verified_at' => now()]);
        app(KmjProductCatalog::class)->syncAll();

        $response = $this->actingAs($customer)->get('/dashboard');

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->has('organizations', 0)
            ->has('discoverableProducts')
            ->where('canManageCodeBridgeOwnerPlan', false));
    }

    public function test_operator_reports_missing_canonical_product_registrations_without_issuing_any_entitlements(): void
    {
        $owner = $this->createPasskeyOwner();

        $response = $this->actingAs($owner)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get('/operator');

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('operator')
            ->where('canonicalProductCount', 15)
            ->has('missingCanonicalSlugs', 15)
            ->has('catalogProducts', 0)
            ->where('metrics.entitlements', 0));
    }

    public function test_operator_console_exposes_ready_fulfillment_state_for_confirmed_order(): void
    {
        $user = $this->createPasskeyOwner();
        [$order] = $this->createReadyOrder($user);

        $response = $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get('/operator');

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('operator')
            ->where('metrics.orders', 1)
            ->where('metrics.confirmed_orders', 1)
            ->where('metrics.confirmed_inr_revenue_minor', 9900)
            ->has('recentOrders', 1)
            ->where('recentOrders.0.id', $order->getKey())
            ->where('recentOrders.0.fulfillment_state', 'ready')
            ->where('recentOrders.0.entitlement_id', null)
            ->where('recentOrders.0.can_manage_license', false));
    }

    public function test_recorded_inr_revenue_includes_confirmed_orders_older_than_the_recent_twenty(): void
    {
        $owner = $this->createPasskeyOwner();
        [, $organization, $product] = $this->createReadyOrder($owner);

        $orders = app(CommercialOrderService::class);
        for ($index = 0; $index < 21; $index++) {
            $order = $orders->request(
                $organization->getKey(),
                $product->getKey(),
                $owner->id,
                'revenue-kpi-order-'.$index,
            );

            $orders->confirm(
                $order->getKey(),
                $owner->id,
                'INR',
                100,
                'revenue-kpi-confirmation-'.$index,
            );
        }

        $this->actingAs($owner)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get('/operator')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('metrics.orders', 22)
                ->where('metrics.confirmed_orders', 22)
                ->where('metrics.confirmed_inr_revenue_minor', 12000)
                ->has('recentOrders', 20));
    }

    public function test_recorded_revenue_reconciles_multiple_refunds_without_double_counting_gross(): void
    {
        $owner = $this->createPasskeyOwner();
        [$order, $organization, $product] = $this->createReadyOrder($owner);
        $recorder = app(OrderRefundRecorder::class);
        $recorder->record($owner->id, (string) $order->getKey(), 1000, 'partial', 'revenue-refund-1');
        $recorder->record($owner->id, (string) $order->getKey(), 900, 'partial', 'revenue-refund-2');

        $orders = app(CommercialOrderService::class);
        $sandbox = $orders->request($organization->getKey(), $product->getKey(), $owner->id, 'revenue-sandbox-order');
        $orders->confirm($sandbox->getKey(), $owner->id, 'INR', 50000, 'razorpay:pay_SANDBOX_SUMMARY');
        $foreign = $orders->request($organization->getKey(), $product->getKey(), $owner->id, 'revenue-usd-order');
        $orders->confirm($foreign->getKey(), $owner->id, 'USD', 50000, 'revenue-usd-confirmation');

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->get('/operator')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('metrics.confirmed_inr_revenue_minor', 9900)
                ->where('metrics.confirmed_inr_refunds_minor', 1900)
                ->where('metrics.confirmed_inr_net_recorded_minor', 8000)
                ->where('metrics.confirmed_inr_refund_review_orders', 0));

        DB::table('commerce_order_refund_records')->where('request_key', 'revenue-refund-2')
            ->update(['currency' => 'USD']);

        $this->get('/operator')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('metrics.confirmed_inr_revenue_minor', 9900)
                ->where('metrics.confirmed_inr_refunds_minor', 1000)
                ->where('metrics.confirmed_inr_net_recorded_minor', null)
                ->where('metrics.confirmed_inr_refund_review_orders', 1));
    }

    public function test_corrupt_refund_ledger_blocks_fulfillment_and_sandbox_handoff(): void
    {
        $owner = $this->createPasskeyOwner();
        [$order] = $this->createReadyOrder($owner);
        app(OrderRefundRecorder::class)->record($owner->id, (string) $order->getKey(), 100, 'partial', 'fulfill-review-001');
        DB::table('commerce_order_refund_records')->where('request_key', 'fulfill-review-001')
            ->update(['currency' => 'USD']);

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->get('/operator')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('recentOrders.0.fulfillment_state', 'blocked_refund_review')
                ->where('recentOrders.0.refund_ledger_review_required', true));
        $url = '/operator/orders/'.$order->getKey();
        $this->post($url.'/fulfill')->assertStatus(409);
        $this->post($url.'/sandbox-license')->assertStatus(409);
        $this->assertDatabaseCount('entitlements', 0);
    }

    public function test_passkey_owner_can_idempotently_fulfill_ready_order(): void
    {
        $user = $this->createPasskeyOwner();
        [$order, $organization, $product] = $this->createReadyOrder($user);
        $url = '/operator/orders/'.$order->getKey().'/fulfill';

        $response = $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->post($url);

        $response->assertRedirect('/operator');
        $this->assertDatabaseHas('entitlements', [
            'organization_id' => $organization->getKey(),
            'product_id' => $product->getKey(),
            'status' => 'active',
            'idempotency_key' => 'commercial-order:'.$order->getKey(),
        ]);
        $this->assertDatabaseHas('entitlement_ledger', [
            'organization_id' => $organization->getKey(),
            'event_type' => 'entitlement.issued',
        ]);

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->post($url)
            ->assertRedirect('/operator');

        $this->assertSame(1, Entitlement::query()->count());
        $entitlement = Entitlement::query()->firstOrFail();

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get('/operator')
            ->assertInertia(fn (Assert $page) => $page
                ->where('recentOrders.0.id', $order->getKey())
                ->where('recentOrders.0.fulfillment_state', 'entitled')
                ->where('recentOrders.0.entitlement_id', $entitlement->getKey())
                ->where('recentOrders.0.can_manage_license', true));
    }

    public function test_passkey_owner_can_issue_sandbox_license_from_entitled_order(): void
    {
        $user = $this->createPasskeyOwner();
        [$order] = $this->createReadyOrder($user);

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/orders/'.$order->getKey().'/fulfill')
            ->assertRedirect('/operator');

        $response = $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/orders/'.$order->getKey().'/sandbox-license');

        $response->assertRedirect('/sandbox-licenses');
        $response->assertSessionHas('sandbox_license.token');
        $response->assertSessionHas('sandbox_license.validation.valid', true);

        $this->assertDatabaseHas('license_audit_events', [
            'action' => 'sandbox_license.issued',
            'status' => 'success',
        ]);
        $event = LicenseAuditEvent::query()->latest('id')->firstOrFail();
        $this->assertSame('operator_handoff', $event->getAttribute('metadata')['source'] ?? null);
        $this->assertSame($order->getKey(), $event->getAttribute('metadata')['commercial_order_id'] ?? null);
    }

    public function test_regular_user_cannot_fulfill_ready_order(): void
    {
        $owner = $this->createPasskeyOwner();
        [$order] = $this->createReadyOrder($owner);
        $user = User::factory()->create(['email_verified_at' => now()]);

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->post('/operator/orders/'.$order->getKey().'/fulfill')
            ->assertForbidden();

        $this->assertDatabaseCount('entitlements', 0);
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
            'name' => 'Owner passkey',
            'credential_id' => 'owner-console-test-credential-'.$user->id,
            'credential' => '{}',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user;
    }

    private function createReadyOrder(User $user): array
    {
        $organization = app(OrganizationCreator::class)->create('Fulfillment Org', $user->id);
        $products = app(KmjProductCatalog::class)->syncAll();
        $product = $products[CloudOSProductCatalog::SLUG];
        $orders = app(CommercialOrderService::class);
        $order = $orders->request(
            $organization->getKey(),
            $product->getKey(),
            $user->id,
            'operator-fulfillment-ready',
        );
        $orders->confirm($order->getKey(), $user->id, 'INR', 9900, 'operator-test-confirmation');

        return [$order, $organization, $product];
    }
}
