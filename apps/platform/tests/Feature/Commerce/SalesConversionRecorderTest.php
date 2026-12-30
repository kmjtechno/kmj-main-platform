<?php

declare(strict_types=1);

namespace Tests\Feature\Commerce;

use App\Models\User;
use App\Services\Commerce\KmjProductCatalog;
use App\Services\Commerce\SalesConversionRecorder;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use KMJ\MainPlatform\Commerce\Services\CommercialOrderService;
use KMJ\MainPlatform\Organizations\Services\OrganizationCreator;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

final class SalesConversionRecorderTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{User, User, string, string} */
    private function fixture(): array
    {
        $this->withoutVite();
        Mail::fake();
        $buyer = User::factory()->create([
            'email' => 'synthetic-conversion-buyer@example.com',
            'email_verified_at' => now(),
        ]);
        $owner = User::factory()->create([
            'is_platform_owner' => true,
            'email_verified_at' => now(),
            'platform_owner_granted_at' => now(),
        ]);
        DB::table('passkeys')->insert([
            'user_id' => $owner->id,
            'name' => 'Synthetic conversion owner passkey',
            'credential_id' => 'conversion-owner-'.$owner->id,
            'credential' => '{}',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $product = app(KmjProductCatalog::class)->syncAll()['kmj-cloudos'];
        $form = $this->get('/contact-sales?product=kmj-cloudos&source=product')->assertOk();
        $enquiry = $form->viewData('id');
        $this->post('/contact-sales', [
            'reference' => $enquiry,
            'product' => 'kmj-cloudos',
            'intent' => 'quote',
            'source' => 'product',
            'timeline' => 'month',
            'name' => 'Synthetic buyer',
            'email' => $buyer->email,
            'country' => 'India',
            'details' => 'Synthetic isolated acceptance enquiry.',
            'consent' => '1',
        ])->assertRedirect('/contact-sales');

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->put('/operator/sales/'.$enquiry, [
                'revision' => 1,
                'stage' => 'proposal',
                'scope' => 'Synthetic quoted order',
                'currency' => 'INR',
                'estimate' => 10000,
            ])->assertRedirect('/operator/sales');

        return [$owner, $buyer, (string) $product->getKey(), $enquiry];
    }

    private function confirmedOrder(User $owner, User $buyer, string $product, string $suffix): string
    {
        $organization = app(OrganizationCreator::class)->create('Synthetic Conversion '.$suffix, $buyer->id);
        $orders = app(CommercialOrderService::class);
        $order = $orders->request($organization->getKey(), $product, $buyer->id, 'conversion-'.$suffix);
        $id = (string) $order->getKey();
        $orders->approveQuote($id, $owner->id, 10000, 1800);
        $orders->acceptQuote($id, $buyer->id, 11800);
        $orders->confirm($id, $owner->id, 'INR', 11800, 'SYNTHETIC-CONVERSION-'.$suffix);

        return $id;
    }

    public function test_owner_records_one_immutable_enquiry_quote_order_and_invoice_binding(): void
    {
        [$owner, $buyer, $product, $enquiry] = $this->fixture();
        $order = $this->confirmedOrder($owner, $buyer, $product, 'primary');
        $recorder = app(SalesConversionRecorder::class);
        $ledgerCount = DB::table('commerce_ledger')->count();

        $first = $recorder->record($owner, $enquiry, 2, $order);
        self::assertSame($first, $recorder->record($owner, $enquiry, 2, $order));
        self::assertSame($enquiry, $first['enquiry_id']);
        self::assertSame($order, $first['order_id']);
        self::assertSame(11800, $first['total_minor']);
        self::assertSame('INR', $first['currency']);
        self::assertSame('INV-'.$first['confirmation_sequence'], $first['invoice_reference']);
        self::assertLessThan($first['accepted_quote_sequence'], $first['approved_quote_sequence']);
        self::assertLessThan($first['confirmation_sequence'], $first['accepted_quote_sequence']);
        $this->assertDatabaseHas('sales_conversion_records', [
            'enquiry_id' => $enquiry,
            'order_id' => $order,
            'recorded_by_user_id' => $owner->id,
        ]);
        $this->assertDatabaseCount('sales_conversion_records', 1);
        $this->assertDatabaseCount('commerce_ledger', $ledgerCount);
        $this->assertDatabaseCount('entitlements', 0);
        $this->assertDatabaseHas('sales_enquiries', ['id' => $enquiry, 'revision' => 2, 'stage' => 'proposal']);
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
    }

    public function test_nonowner_and_stale_revision_are_rejected_without_creating_record(): void
    {
        [$owner, $buyer, $product, $enquiry] = $this->fixture();
        $order = $this->confirmedOrder($owner, $buyer, $product, 'authorization');
        $recorder = app(SalesConversionRecorder::class);
        try {
            $recorder->record($buyer, $enquiry, 2, $order);
            self::fail('Nonowner must not link an enquiry.');
        } catch (HttpExceptionInterface $exception) {
            self::assertSame(403, $exception->getStatusCode());
        }

        try {
            $recorder->record($owner, $enquiry, 1, $order);
            self::fail('Stale enquiry revision must not be linked.');
        } catch (DomainException $exception) {
            self::assertSame('SALES_CONVERSION_SCOPE_INVALID', $exception->getMessage());
        }
        $this->assertDatabaseCount('sales_conversion_records', 0);
    }

    public function test_foreign_buyer_and_second_order_cannot_replace_the_binding(): void
    {
        [$owner, $buyer, $product, $enquiry] = $this->fixture();
        $recorder = app(SalesConversionRecorder::class);
        $foreign = User::factory()->create(['email_verified_at' => now()]);
        $foreignOrder = $this->confirmedOrder($owner, $foreign, $product, 'foreign');
        try {
            $recorder->record($owner, $enquiry, 2, $foreignOrder);
            self::fail('Foreign buyer must not be linked.');
        } catch (DomainException $exception) {
            self::assertSame('SALES_CONVERSION_CONTACT_INVALID', $exception->getMessage());
        }

        $order = $this->confirmedOrder($owner, $buyer, $product, 'original');
        $original = $recorder->record($owner, $enquiry, 2, $order);
        $otherOrder = $this->confirmedOrder($owner, $buyer, $product, 'second');
        try {
            $recorder->record($owner, $enquiry, 2, $otherOrder);
            self::fail('Existing conversion must not be replaced.');
        } catch (DomainException $exception) {
            self::assertSame('SALES_CONVERSION_CONFLICT', $exception->getMessage());
        }
        $this->assertDatabaseCount('sales_conversion_records', 1);
        self::assertSame($original, $recorder->record($owner, $enquiry, 2, $order));
    }
}
