<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Services\Commerce\KmjProductCatalog;
use App\Services\Commerce\PublishedPlanSelection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use KMJ\MainPlatform\Commerce\Services\CommercialOrderService;
use KMJ\MainPlatform\Organizations\Services\OrganizationCreator;
use Tests\TestCase;

final class CommercialOrderQuoteTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_owner_can_approve_immutable_quote_and_confirm_exact_total(): void
    {
        $customer = User::factory()->create(['email_verified_at' => now()]);
        $owner = User::factory()->create([
            'email_verified_at' => now(),
            'is_platform_owner' => true,
            'platform_owner_granted_at' => now(),
        ]);
        DB::table('passkeys')->insert([
            'user_id' => $owner->id,
            'name' => 'Revenue owner passkey',
            'credential_id' => 'quote-owner-'.$owner->id,
            'credential' => '{}',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $organization = app(OrganizationCreator::class)->create('Quote Buyer', $customer->id);
        $product = app(KmjProductCatalog::class)->syncAll()['kmj-cloudos'];
        $selection = app(PublishedPlanSelection::class)->resolve('kmj-cloudos', 'Professional', 'monthly', 2);
        $order = app(CommercialOrderService::class)->request(
            $organization->getKey(),
            $product->getKey(),
            $customer->id,
            'quote-request-1',
            $selection,
        );
        $url = '/operator/orders/'.$order->getKey();
        $quote = ['subtotal_minor' => 99800, 'tax_minor' => 17964];

        $this->actingAs($customer)->withSession(['auth.password_confirmed_at' => time()])
            ->post($url.'/quote', $quote)->assertForbidden();

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post($url.'/quote', [...$quote, 'subtotal_minor' => 1])
            ->assertSessionHasErrors('subtotal_minor');

        $this->get($url.'/quote')->assertOk();
        $this->post($url.'/confirm', [
            'currency' => 'INR',
            'amount_minor' => 117764,
            'confirmation_reference' => 'UNQUOTED-PAYMENT',
        ])->assertSessionHasErrors('amount_minor');
        self::assertSame('requested', $order->refresh()->getAttribute('status'));

        $this->post($url.'/quote', $quote)->assertRedirect('/operator');
        $this->post($url.'/quote', $quote)->assertRedirect('/operator');
        $this->post($url.'/quote', [...$quote, 'tax_minor' => 0])
            ->assertSessionHasErrors('subtotal_minor');
        $this->assertDatabaseCount('commerce_ledger', 2);
        self::assertSame('requested', $order->refresh()->getAttribute('status'));
        self::assertNull($order->getAttribute('amount_minor'));

        $payment = [
            'currency' => 'INR',
            'amount_minor' => 117764,
            'confirmation_reference' => 'QUOTE-TEST-PAYMENT-01',
        ];
        $this->post($url.'/confirm', [...$payment, 'amount_minor' => 117763])
            ->assertSessionHasErrors('amount_minor');
        $this->post($url.'/confirm', [...$payment, 'currency' => 'USD'])
            ->assertSessionHasErrors('amount_minor');
        self::assertSame('requested', $order->refresh()->getAttribute('status'));

        $this->post($url.'/confirm', $payment)->assertSessionHasErrors('amount_minor');
        self::assertSame('requested', $order->refresh()->getAttribute('status'));
        $this->actingAs($customer)->post('/purchase/orders/'.$order->getKey().'/quote/accept', [
            'total_minor' => 117764,
        ])->assertRedirect('/purchase/orders/'.$order->getKey().'/quote');
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post($url.'/confirm', $payment)->assertRedirect('/operator');
        $this->post($url.'/confirm', $payment)->assertRedirect('/operator');
        self::assertSame('confirmed', $order->refresh()->getAttribute('status'));
        self::assertSame(117764, $order->getAttribute('amount_minor'));
        $this->assertDatabaseCount('commerce_ledger', 4);
        $this->assertDatabaseCount('entitlements', 0);
    }
}
