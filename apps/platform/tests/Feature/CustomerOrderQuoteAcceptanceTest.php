<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Services\Commerce\KmjProductCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use KMJ\MainPlatform\Commerce\Models\CommercialLedgerEntry;
use KMJ\MainPlatform\Commerce\Services\CommercialOrderService;
use KMJ\MainPlatform\Organizations\Services\OrganizationCreator;
use Tests\TestCase;

final class CustomerOrderQuoteAcceptanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_requester_can_accept_exact_approved_quote_without_payment(): void
    {
        $customer = User::factory()->create(['email_verified_at' => now()]);
        $outsider = User::factory()->create(['email_verified_at' => now()]);
        $owner = User::factory()->create();
        $organization = app(OrganizationCreator::class)->create('Quote Customer', $customer->id);
        $product = app(KmjProductCatalog::class)->syncAll()['kmj-cloudos'];
        $orders = app(CommercialOrderService::class);
        $order = $orders->request($organization->getKey(), $product->getKey(), $customer->id, 'quote-acceptance-1');
        $url = '/purchase/orders/'.$order->getKey().'/quote';

        $this->actingAs($customer)->get($url)->assertOk();
        $this->post($url.'/accept', ['total_minor' => 11800])->assertSessionHasErrors('total_minor');

        $orders->approveQuote($order->getKey(), $owner->id, 10000, 1800);
        $this->actingAs($outsider)->get($url)->assertNotFound();
        $this->post($url.'/accept', ['total_minor' => 11800])->assertNotFound();

        $this->actingAs($customer)->get($url)->assertOk();
        $this->post($url.'/accept', ['total_minor' => 11799])->assertSessionHasErrors('total_minor');
        $this->post($url.'/accept', ['total_minor' => 11800])->assertRedirect($url);
        $this->post($url.'/accept', ['total_minor' => 11800])->assertRedirect($url);

        self::assertSame(1, CommercialLedgerEntry::query()
            ->where('order_id', $order->getKey())
            ->where('event_type', 'commerce.order.quote_accepted')->count());
        self::assertSame('requested', $order->refresh()->getAttribute('status'));
        self::assertNull($order->getAttribute('amount_minor'));
        $this->assertDatabaseCount('entitlements', 0);
    }
}
