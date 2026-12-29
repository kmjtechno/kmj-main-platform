<?php

namespace Tests\Feature\Commerce;

use App\Models\User;
use App\Services\Commerce\BuyerInvoiceLedger;
use App\Services\Commerce\InvoicePreviewPdf;
use App\Services\Commerce\OrderRefundRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use KMJ\MainPlatform\Catalog\Models\Product;
use KMJ\MainPlatform\Commerce\Services\CommercialOrderService;
use KMJ\MainPlatform\Organizations\Services\OrganizationCreator;
use Tests\TestCase;

final class BuyerInvoiceTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0:User,1:string,2:string,3:User} owner, confirmed order id, other (requested) order id */
    private function fixture(): array
    {
        $owner = User::factory()->create(['is_platform_owner' => true, 'email_verified_at' => now()]);
        DB::table('passkeys')->insert([
            'user_id' => $owner->id, 'name' => 'Owner passkey',
            'credential_id' => 'refund-test-credential-'.$owner->id, 'credential' => '{}',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $requester = User::factory()->create(['email_verified_at' => now()]);
        $organization = app(OrganizationCreator::class)->create('Refund Lab', $requester->id);
        $product = Product::query()->create(['slug' => 'refund-lab', 'name' => 'Refund Lab', 'status' => 'preview']);
        $orders = app(CommercialOrderService::class);
        $order = $orders->request($organization->getKey(), $product->getKey(), $requester->id, 'request:refund-lab:1');
        $orders->confirm($order->getKey(), $owner->id, 'INR', 100000, 'manual-receipt-refund-1');
        $pending = $orders->request($organization->getKey(), $product->getKey(), $requester->id, 'request:refund-lab:2');

        return [$owner, (string) $order->getKey(), (string) $pending->getKey(), $requester];
    }

    public function test_verified_buyer_alone_can_download_without_creating_records(): void
    {
        [$owner, $id, $pending, $buyer] = $this->fixture();
        $url = "/customer/orders/{$id}/invoice-preview.pdf";
        $before = DB::table('commerce_ledger')->count();
        $this->getJson($url)->assertUnauthorized();
        $this->actingAs($owner)->get($url)->assertNotFound();
        $this->actingAs($buyer)->get("/customer/orders/{$pending}/invoice-preview.pdf")->assertNotFound();
        $first = $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        self::assertTrue($first->headers->hasCacheControlDirective('no-store'));
        self::assertStringStartsWith('%PDF-1.4', $first->getContent());
        self::assertStringNotContainsString('manual-receipt', $first->getContent());
        self::assertSame($first->getContent(), $this->get($url)->assertOk()->getContent());
        $this->assertDatabaseCount('commerce_ledger', $before);
        $this->assertDatabaseCount('commerce_order_refund_records', 0);
    }

    public function test_partial_and_full_credit_notes_balance_without_changing_reference(): void
    {
        [$owner, $id, , $buyer] = $this->fixture();
        $ledger = app(BuyerInvoiceLedger::class);
        $original = $ledger->forBuyer($buyer, $id);
        self::assertSame(100000, $original['line_minor']);
        $recorder = app(OrderRefundRecorder::class);
        for ($i = 0; $i < 2; $i++) {
            $recorder->record($owner->id, $id, 40000, 'internal note', 'refund-key-0001');
        }
        $partial = $ledger->forBuyer($buyer, $id);
        self::assertCount(1, $partial['credits']);
        self::assertSame(60000, $partial['net_minor']);
        self::assertSame(40000, $partial['credits'][0]['amount_minor']);
        $recorder->record($owner->id, $id, 60000, 'balance', 'refund-key-0002');
        $full = $ledger->forBuyer($buyer, $id);
        self::assertSame($original['reference'], $full['reference']);
        self::assertSame($partial['credits'][0], $full['credits'][0]);
        self::assertSame(0, $full['net_minor']);
        self::assertSame($full['line_minor'], $full['credited_minor']);
        DB::table('commerce_order_refund_records')->where('order_id', $id)->update(['currency' => 'USD']);
        self::assertNull($ledger->forBuyer($buyer, $id));
    }

    public function test_duplicate_confirmation_is_hidden(): void
    {
        [, $id, , $buyer] = $this->fixture();
        $ledger = app(BuyerInvoiceLedger::class);
        $event = (array) DB::table('commerce_ledger')->where('order_id', $id)
            ->where('event_type', 'commerce.order.confirmed')->first();
        unset($event['sequence']);
        DB::table('commerce_ledger')->insert($event);
        self::assertNull($ledger->forBuyer($buyer, $id));
    }

    public function test_mismatched_organization_cannot_supply_invoice_evidence(): void
    {
        [, $id, , $buyer] = $this->fixture();
        $other = app(OrganizationCreator::class)->create('Second Lab', $buyer->id);
        DB::table('commerce_ledger')->where('order_id', $id)
            ->where('event_type', 'commerce.order.confirmed')->update(['organization_id' => $other->getKey()]);
        $this->actingAs($buyer)->get("/customer/orders/{$id}/invoice-preview.pdf")->assertNotFound();
    }

    public function test_provider_orders_are_hidden(): void
    {
        [, $id, , $buyer] = $this->fixture();
        DB::table('commerce_orders')->where('id', $id)->update(['confirmation_reference' => 'razorpay:test']);
        self::assertNull(app(BuyerInvoiceLedger::class)->forBuyer($buyer, $id));
    }

    public function test_pdf_offsets_and_pagination_cover_all_credits(): void
    {
        [, $id, , $buyer] = $this->fixture();
        $data = app(BuyerInvoiceLedger::class)->forBuyer($buyer, $id);
        $data['credits'] = array_fill(0, 40, ['reference' => 'CN-1', 'amount_minor' => 1]);
        $data['credited_minor'] = 40;
        $data['net_minor'] -= 40;
        $pdf = app(InvoicePreviewPdf::class)->render($data);
        self::assertStringContainsString('Page 2 of 2', $pdf);
        self::assertSame(40, substr_count($pdf, 'CN-1 '));
        preg_match_all('/^(\d{10}) 00000 n /m', $pdf, $matches);
        self::assertCount(7, $matches[1]);
        foreach ($matches[1] as $index => $position) {
            self::assertStringStartsWith(($index + 1).' 0 obj', substr($pdf, (int) $position));
        }
    }
}
