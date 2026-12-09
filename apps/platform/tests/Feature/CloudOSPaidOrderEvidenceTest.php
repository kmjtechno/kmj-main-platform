<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Services\Commerce\CloudOSPaidOrderEvidence;
use App\Services\Commerce\KmjProductCatalog;
use App\Services\Commerce\PublishedPlanSelection;
use DateTimeImmutable;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use KMJ\MainPlatform\Commerce\Models\CommercialOrder;
use KMJ\MainPlatform\Commerce\Services\CommercialOrderService;
use KMJ\MainPlatform\Organizations\Services\OrganizationCreator;
use Tests\TestCase;

final class CloudOSPaidOrderEvidenceTest extends TestCase
{
    use RefreshDatabase;

    private function confirmedOrder(string $reference = 'MANUAL-PAID-TERM'): CommercialOrder
    {
        $customer = User::factory()->create(['email_verified_at' => now()]);
        $owner = User::factory()->create();
        $organization = app(OrganizationCreator::class)->create('Paid Term Buyer', $customer->id);
        $product = app(KmjProductCatalog::class)->syncAll()['kmj-cloudos'];
        $selection = app(PublishedPlanSelection::class)->resolve('kmj-cloudos', 'Professional', 'monthly', 1);
        $orders = app(CommercialOrderService::class);
        $order = $orders->request($organization->getKey(), $product->getKey(), $customer->id, 'paid-term-evidence', $selection);
        $orders->approveQuote($order->getKey(), $owner->id, 49900, 8982);
        $orders->acceptQuote($order->getKey(), $customer->id, 58882);

        return $orders->confirm($order->getKey(), $owner->id, 'INR', 58882, $reference);
    }

    public function test_exact_paid_order_qualifies_only_for_read_only_term_calculation(): void
    {
        $this->travelTo(now()->setDate(2027, 1, 31)->setTime(12, 0));
        $order = $this->confirmedOrder();
        $start = $order->getAttribute('confirmed_at');
        $term = app(CloudOSPaidOrderEvidence::class)->inspect($order->getKey(), $order->getAttribute('organization_id'), $start);

        self::assertSame('professional', $term['plan']);
        self::assertSame('monthly', $term['period']);
        self::assertSame('2027-02-28', $term['expires_at']->format('Y-m-d'));
        $this->assertDatabaseCount('entitlements', 0);
        $this->assertDatabaseCount('kslp_licenses', 0);
    }

    public function test_sandbox_reference_is_not_eligible(): void
    {
        $order = $this->confirmedOrder('razorpay:pay_SANDBOX');
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('CLOUDOS_PAID_ORDER_EVIDENCE_REQUIRED');
        app(CloudOSPaidOrderEvidence::class)->inspect($order->getKey(), $order->getAttribute('organization_id'), new DateTimeImmutable('+1 day'));
    }

    public function test_foreign_organization_is_not_eligible(): void
    {
        $order = $this->confirmedOrder();
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('CLOUDOS_PAID_ORDER_EVIDENCE_REQUIRED');
        app(CloudOSPaidOrderEvidence::class)->inspect($order->getKey(), (string) Str::uuid(), new DateTimeImmutable('+1 day'));
    }

    public function test_term_cannot_start_before_payment_confirmation(): void
    {
        $order = $this->confirmedOrder();
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('CLOUDOS_PAID_TERM_START_INVALID');
        app(CloudOSPaidOrderEvidence::class)->inspect($order->getKey(), $order->getAttribute('organization_id'), new DateTimeImmutable('-1 day'));
    }

    public function test_cashfree_sandbox_reference_is_not_eligible(): void
    {
        $order = $this->confirmedOrder('cashfree:pay_SANDBOX');
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('CLOUDOS_PAID_ORDER_EVIDENCE_REQUIRED');
        app(CloudOSPaidOrderEvidence::class)->inspect($order->getKey(), $order->getAttribute('organization_id'), new DateTimeImmutable('+1 day'));
    }

    public function test_out_of_sequence_ledger_cannot_qualify_for_paid_term(): void
    {
        $order = $this->confirmedOrder();
        $rows = DB::table('commerce_ledger')->where('order_id', $order->getKey())
            ->whereIn('event_type', ['commerce.order.quote_approved', 'commerce.order.quote_accepted'])
            ->orderBy('sequence')->get();
        self::assertCount(2, $rows);
        DB::table('commerce_ledger')->where('sequence', $rows[0]->sequence)
            ->update(['event_type' => 'commerce.order.quote_accepted']);
        DB::table('commerce_ledger')->where('sequence', $rows[1]->sequence)
            ->update(['event_type' => 'commerce.order.quote_approved']);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('CLOUDOS_PAID_LEDGER_REQUIRED');
        app(CloudOSPaidOrderEvidence::class)->inspect($order->getKey(), $order->getAttribute('organization_id'), $order->getAttribute('confirmed_at'));
    }

    public function test_missing_pricebook_digest_cannot_qualify_for_paid_term(): void
    {
        $order = $this->confirmedOrder();
        $request = DB::table('commerce_ledger')->where('order_id', $order->getKey())
            ->where('event_type', 'commerce.order.requested')->first();
        self::assertNotNull($request);
        $payload = json_decode((string) $request->payload, true, 512, JSON_THROW_ON_ERROR);
        unset($payload['plan_selection']['pricebook_sha256']);
        DB::table('commerce_ledger')->where('sequence', $request->sequence)
            ->update(['payload' => json_encode($payload, JSON_THROW_ON_ERROR)]);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('CLOUDOS_PAID_PRICEBOOK_EVIDENCE_REQUIRED');
        app(CloudOSPaidOrderEvidence::class)->inspect($order->getKey(), $order->getAttribute('organization_id'), $order->getAttribute('confirmed_at'));
    }

    public function test_confirmation_ledger_mismatch_is_rejected(): void
    {
        $order = $this->confirmedOrder();
        $order->forceFill(['amount_minor' => 1])->save();
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('CLOUDOS_PAID_LEDGER_MISMATCH');
        app(CloudOSPaidOrderEvidence::class)->inspect($order->getKey(), $order->getAttribute('organization_id'), new DateTimeImmutable('+1 day'));
    }
}
