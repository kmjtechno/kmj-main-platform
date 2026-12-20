<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Services\Commerce\KmjProductCatalog;
use App\Services\Commerce\PublishedPlanSelection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use KMJ\MainPlatform\Commerce\Models\CommercialLedgerEntry;
use KMJ\MainPlatform\Commerce\Models\CommercialOrder;
use KMJ\MainPlatform\Commerce\Services\CommercialOrderService;
use KMJ\MainPlatform\Organizations\Services\OrganizationCreator;
use Tests\TestCase;

final class PublishedPlanPurchaseRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_published_plan_selection_is_server_priced_and_immutable_on_replay(): void
    {
        $customer = User::factory()->create(['email_verified_at' => now()]);
        $organization = app(OrganizationCreator::class)->create('Plan Buyer', $customer->id);
        $product = app(KmjProductCatalog::class)->syncAll()['kmj-cloudos'];
        $payload = [
            'organization_id' => $organization->getKey(),
            'product_id' => $product->getKey(),
            'idempotency_key' => 'published-plan-request',
            'plan_name' => 'Professional',
            'billing_period' => 'monthly',
            'units' => 2,
            'amount_minor' => 1,
        ];

        $this->actingAs($customer)->post('/purchase/orders', $payload)->assertRedirect('/purchase');
        $this->actingAs($customer)->post('/purchase/orders', $payload)->assertRedirect('/purchase');
        $order = CommercialOrder::query()->sole();
        self::assertSame('requested', $order->getAttribute('status'));
        self::assertNull($order->getAttribute('amount_minor'));
        $ledger = CommercialLedgerEntry::query()->sole()->getAttribute('payload');
        self::assertSame('Professional', $ledger['plan_selection']['plan_name']);
        self::assertSame('2026-11-27.1', $ledger['plan_selection']['pricebook_version']);
        self::assertSame(hash_file('sha256', resource_path('pricing/published-prices.json')), $ledger['plan_selection']['pricebook_sha256']);
        self::assertSame(99800, $ledger['plan_selection']['subtotal_minor']);
        self::assertSame('plus_gst', $ledger['plan_selection']['tax']);

        $this->actingAs($customer)->post('/purchase/orders', [...$payload, 'units' => 3])
            ->assertSessionHasErrors('idempotency_key');
        $this->actingAs($customer)->post('/purchase/orders', [
            ...$payload,
            'idempotency_key' => 'unsupported-plan-request',
            'plan_name' => 'Not a published plan',
        ])->assertSessionHasErrors('plan_name');
        $this->actingAs($customer)->post('/purchase/orders', [
            ...$payload,
            'idempotency_key' => 'unsupported-billing-period',
            'plan_name' => 'Business',
            'billing_period' => 'annual',
        ])->assertSessionHasErrors('plan_name');

        $this->assertDatabaseCount('commerce_orders', 1);
        $this->assertDatabaseCount('commerce_ledger', 1);
        $this->assertDatabaseCount('entitlements', 0);
    }

    public function test_historical_plan_replay_does_not_invent_pricebook_provenance(): void
    {
        $customer = User::factory()->create(['email_verified_at' => now()]);
        $organization = app(OrganizationCreator::class)->create('Legacy Plan Buyer', $customer->id);
        $product = app(KmjProductCatalog::class)->syncAll()['kmj-cloudos'];
        $selection = app(PublishedPlanSelection::class)->resolve('kmj-cloudos', 'Professional', 'monthly', 1);
        unset($selection['pricebook_version'], $selection['pricebook_sha256']);
        $order = app(CommercialOrderService::class)->request($organization->getKey(), $product->getKey(), $customer->id, 'legacy-pricebook-order', $selection);
        $this->actingAs($customer)->post('/purchase/orders', [
            'organization_id' => $organization->getKey(),
            'product_id' => $product->getKey(),
            'idempotency_key' => 'legacy-pricebook-order',
            'plan_name' => 'Professional',
            'billing_period' => 'monthly',
            'units' => 1,
        ])->assertRedirect('/purchase');

        $this->assertDatabaseCount('commerce_orders', 1);
        $ledger = CommercialLedgerEntry::query()->where('order_id', $order->getKey())->sole()->getAttribute('payload');
        self::assertArrayNotHasKey('pricebook_version', $ledger['plan_selection']);
        self::assertArrayNotHasKey('pricebook_sha256', $ledger['plan_selection']);
    }

    public function test_retry_requires_one_original_request_from_the_correct_actor_and_tenant(): void
    {
        $customer = User::factory()->create(['email_verified_at' => now()]);
        $other = User::factory()->create(['email_verified_at' => now()]);
        $organization = app(OrganizationCreator::class)->create('Replay Evidence Buyer', $customer->id);
        $foreign = app(OrganizationCreator::class)->create('Foreign Evidence', $other->id);
        $product = app(KmjProductCatalog::class)->syncAll()['kmj-cloudos'];
        $request = [
            'organization_id' => $organization->getKey(),
            'product_id' => $product->getKey(),
            'plan_name' => 'Professional',
            'billing_period' => 'monthly',
            'units' => 1,
        ];

        foreach (['duplicate', 'foreign', 'wrong-actor', 'wrong-product', 'wrong-status', 'null-selection'] as $case) {
            $payload = [...$request, 'idempotency_key' => 'replay-evidence-'.$case];
            $this->actingAs($customer)->post('/purchase/orders', $payload)->assertRedirect('/purchase');
            $order = CommercialOrder::query()->where('idempotency_key', $payload['idempotency_key'])->sole();
            $entry = CommercialLedgerEntry::query()->where('order_id', $order->getKey())->sole();
            $facts = $entry->getAttribute('payload');

            if (in_array($case, ['duplicate', 'foreign'], true)) {
                CommercialLedgerEntry::query()->create([
                    'order_id' => $order->getKey(),
                    'organization_id' => $case === 'foreign' ? $foreign->getKey() : $organization->getKey(),
                    'actor_user_id' => $customer->id,
                    'event_type' => 'commerce.order.requested',
                    'payload' => $facts,
                    'occurred_at' => now(),
                ]);
            } elseif ($case === 'wrong-actor') {
                $entry->forceFill(['actor_user_id' => $other->id])->save();
            } else {
                $facts = match ($case) {
                    'wrong-product' => [...$facts, 'product_id' => 'unrelated'],
                    'wrong-status' => [...$facts, 'status' => 'confirmed'],
                    'null-selection' => [...$facts, 'plan_selection' => null],
                };
                $entry->forceFill(['payload' => $facts])->save();
            }

            $this->post('/purchase/orders', $payload)->assertSessionHasErrors('idempotency_key');
            self::assertSame('requested', $order->refresh()->getAttribute('status'));
            self::assertNull($order->getAttribute('amount_minor'));
        }

        $this->assertDatabaseCount('commerce_orders', 6);
        $this->assertDatabaseCount('commerce_ledger', 8);
        $this->assertDatabaseCount('entitlements', 0);
    }

    public function test_exact_retry_and_history_survive_owner_disabling_purchase(): void
    {
        $customer = User::factory()->create(['email_verified_at' => now()]);
        $organization = app(OrganizationCreator::class)->create('Replay Buyer', $customer->id);
        $product = app(KmjProductCatalog::class)->syncAll()['kmj-cloudos'];
        $payload = [
            'organization_id' => $organization->getKey(),
            'product_id' => $product->getKey(),
            'idempotency_key' => 'replay-disabled-product',
            'plan_name' => 'Professional',
            'billing_period' => 'monthly',
            'units' => 1,
        ];
        $this->actingAs($customer)->post('/purchase/orders', $payload)->assertRedirect('/purchase');
        $product->forceFill(['purchase_enabled' => false])->save();
        $this->post('/purchase/orders', $payload)->assertRedirect('/purchase');
        $this->post('/purchase/orders', [...$payload, 'units' => 2])->assertSessionHasErrors('idempotency_key');
        $this->post('/purchase/orders', [...$payload, 'idempotency_key' => 'new-disabled-product'])->assertNotFound();
        $this->get('/purchase')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('products', 0)
            ->where('recentOrders.0.product_name', $product->getAttribute('name')));
        $this->assertDatabaseCount('commerce_orders', 1);
        $this->assertDatabaseCount('commerce_ledger', 1);
        $this->assertDatabaseCount('entitlements', 0);
    }
}
