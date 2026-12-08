<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Services\Commerce\KmjProductCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use KMJ\MainPlatform\Commerce\Models\CommercialLedgerEntry;
use KMJ\MainPlatform\Commerce\Models\CommercialOrder;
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
}
