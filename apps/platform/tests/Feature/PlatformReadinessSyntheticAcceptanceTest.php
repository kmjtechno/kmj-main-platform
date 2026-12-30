<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Contracts\Events\OutboxPublisher;
use App\Models\DomainOutboxMessage;
use App\Models\User;
use App\Services\Commerce\BuyerInvoiceLedger;
use App\Services\Commerce\KmjProductCatalog;
use App\Services\Commerce\PublishedPlanSelection;
use App\Services\Events\OutboxDispatcher;
use App\Services\Events\TransactionalOutbox;
use App\Services\Licensing\Kslp\KslpLicenseControlPlane;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use KMJ\MainPlatform\Commerce\Services\CommercialOrderService;
use KMJ\MainPlatform\Organizations\Services\OrganizationCreator;
use RuntimeException;
use Tests\TestCase;

final class PlatformReadinessSyntheticAcceptanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_accepted_quote_to_manual_invoice_preview_preserves_exact_order_and_buyer_scope(): void
    {
        $buyer = User::factory()->create(['email_verified_at' => now()]);
        $owner = User::factory()->create([
            'email_verified_at' => now(),
            'is_platform_owner' => true,
            'platform_owner_granted_at' => now(),
        ]);
        DB::table('passkeys')->insert([
            'user_id' => $owner->id,
            'name' => 'Synthetic acceptance passkey',
            'credential_id' => 'acceptance-owner-'.$owner->id,
            'credential' => '{}',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $organization = app(OrganizationCreator::class)->create('Synthetic Quote Buyer', $buyer->id);
        $product = app(KmjProductCatalog::class)->syncAll()['kmj-cloudos'];
        $selection = app(PublishedPlanSelection::class)->resolve('kmj-cloudos', 'Professional', 'monthly', 2);
        $order = app(CommercialOrderService::class)->request(
            $organization->getKey(),
            $product->getKey(),
            $buyer->id,
            'readiness-synthetic-quote',
            $selection,
        );
        $id = (string) $order->getKey();
        $operator = '/operator/orders/'.$id;
        $invoice = app(BuyerInvoiceLedger::class);

        self::assertNull($invoice->forBuyer($buyer, $id));
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post($operator.'/quote', ['subtotal_minor' => 99800, 'tax_minor' => 17964])
            ->assertRedirect('/operator');

        $quote = '/purchase/orders/'.$id.'/quote';
        $this->actingAs($buyer)->post($quote.'/accept', ['total_minor' => 117764])
            ->assertRedirect($quote);
        self::assertNull($invoice->forBuyer($buyer, $id));

        // Synthetic manual evidence in the test database only. No gateway call.
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post($operator.'/confirm', [
                'currency' => 'INR',
                'amount_minor' => 117764,
                'confirmation_reference' => 'SYNTHETIC-ACCEPTANCE-MANUAL-01',
            ])->assertRedirect('/operator');

        self::assertNull($invoice->forBuyer($owner, $id));
        $statement = $invoice->forBuyer($buyer, $id);
        self::assertNotNull($statement);
        self::assertSame('INR', $statement['currency']);
        self::assertSame(117764, $statement['line_minor']);
        self::assertSame(0, $statement['credited_minor']);
        self::assertSame(117764, $statement['net_minor']);
        self::assertSame($product->getKey(), $statement['product']);
        self::assertSame($statement, $invoice->forBuyer($buyer, $id));
        $this->assertDatabaseCount('commerce_ledger', 4);
        $this->assertDatabaseCount('entitlements', 0);
    }

    public function test_license_time_boundaries_and_manual_recovery_use_existing_state_machine(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 12:00:00', 'UTC'));
        $control = app(KslpLicenseControlPlane::class);
        $license = $control->issue('synthetic-readiness-trial', 'trial', 'test-owner');
        $id = $license['id'];
        $expires = Carbon::parse($license['expires_at']);
        $grace = Carbon::parse($license['grace_until']);

        self::assertSame('ACTIVE', $control->state($id));
        self::assertSame('RENEWAL_DUE', $control->state($id, $expires->copy()->subDay()));
        self::assertSame('GRACE', $control->state($id, $expires->copy()->addSecond()));
        self::assertSame('GRACE', $control->state($id, $grace->copy()));
        self::assertSame('RESTRICTED', $control->state($id, $grace->copy()->addSecond()));

        $this->travelTo($grace->copy()->addDay());
        self::assertSame('RESTRICTED', $control->state($id));
        $control->renew($id, Carbon::instance(now())->addDays(30), 'test-owner', 'Synthetic manual renewal');
        self::assertSame('ACTIVE', $control->state($id));
        $control->revoke($id, 'test-owner', 'Synthetic access revocation');
        self::assertSame('REVOKED', $control->state($id));
        $control->reactivate($id, 'test-owner', 'Synthetic access recovery');
        self::assertSame('ACTIVE', $control->state($id));
    }

    public function test_outbox_ack_loss_retries_same_key_to_an_idempotent_synthetic_receiver(): void
    {
        $message = app(TransactionalOutbox::class)->record(
            eventType: 'test.readiness.event',
            aggregateType: 'test',
            aggregateId: 'readiness-ack-loss',
            payload: ['synthetic' => true],
            idempotencyKey: 'readiness-ack-loss',
        );
        $publisher = new class implements OutboxPublisher
        {
            public array $attemptedKeys = [];

            public array $effects = [];

            public function publish(DomainOutboxMessage $message): void
            {
                $key = (string) $message->getAttribute('idempotency_key');
                $this->attemptedKeys[] = $key;

                // In-memory receiver owns deduplication; no external calls.
                $this->effects[$key] = true;
                if (count($this->attemptedKeys) === 1) {
                    throw new RuntimeException('Synthetic acknowledgement lost');
                }
            }
        };
        $dispatcher = app(OutboxDispatcher::class);
        $id = (string) $message->getKey();

        try {
            $dispatcher->publishOne($id, $publisher);
            self::fail('Expected retry after acknowledgement loss.');
        } catch (RuntimeException $exception) {
            self::assertSame('Outbox publication failed.', $exception->getMessage());
        }

        self::assertNull($message->refresh()->published_at);
        self::assertSame(1, $message->attempts);
        self::assertTrue($dispatcher->publishOne($id, $publisher));
        self::assertFalse($dispatcher->publishOne($id, $publisher));
        self::assertSame(['readiness-ack-loss', 'readiness-ack-loss'], $publisher->attemptedKeys);
        self::assertSame(['readiness-ack-loss' => true], $publisher->effects);
        self::assertNotNull($message->refresh()->published_at);
        self::assertSame(2, $message->attempts);
        self::assertNull($message->last_error);
    }
}
