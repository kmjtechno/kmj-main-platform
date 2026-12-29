<?php

namespace Tests\Feature\Commerce;

use App\Models\User;
use App\Services\Commerce\OrderRefundLedger;
use App\Services\Commerce\OrderRefundRecorder;
use App\Services\Staff\PlatformStaffAuthority;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use KMJ\MainPlatform\Catalog\Models\Product;
use KMJ\MainPlatform\Commerce\Services\CommercialOrderService;
use KMJ\MainPlatform\Organizations\Services\OrganizationCreator;
use Tests\TestCase;

final class StaffBillingBoundaryTest extends TestCase
{
    use RefreshDatabase;

    private function verifiedUser(bool $owner): User
    {
        $user = User::factory()->create(['is_platform_owner' => $owner, 'email_verified_at' => now()]);
        DB::table('passkeys')->insert([
            'user_id' => $user->id, 'name' => 'Test passkey',
            'credential_id' => 'staff-boundary-'.$user->id, 'credential' => '{}',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $user;
    }

    public function test_customer_ownership_never_inherits_platform_refund_authority(): void
    {
        $buyer = $this->verifiedUser(false);
        app(OrganizationCreator::class)->create('Customer Org', $buyer->id);
        $owner = $this->verifiedUser(true);
        $authority = app(PlatformStaffAuthority::class);
        $capabilities = [
            PlatformStaffAuthority::BILLING_REFUND_RECORD,
            PlatformStaffAuthority::ENTITLEMENT_REVOKE_AFTER_REFUND,
        ];
        foreach ($capabilities as $capability) {
            self::assertFalse($authority->allows($buyer, $capability));
            self::assertTrue($authority->allows($owner, $capability));
        }
        self::assertFalse($authority->allows($owner, 'billing.unknown'));
        DB::table('passkeys')->where('user_id', $owner->id)->delete();
        foreach ($capabilities as $capability) {
            self::assertFalse($authority->allows($owner, $capability));
        }
    }

    public function test_refund_evidence_binds_to_order_organization_currency_and_ceiling(): void
    {
        $owner = $this->verifiedUser(true);
        $buyer = $this->verifiedUser(false);
        $orgs = app(OrganizationCreator::class);
        $org = (string) $orgs->create('Billing Org', $buyer->id)->getKey();
        $other = (string) $orgs->create('Other Org', $this->verifiedUser(false)->id)->getKey();
        $product = Product::query()->create(['slug' => 'billing-lab', 'name' => 'Billing Lab', 'status' => 'preview']);
        $orders = app(CommercialOrderService::class);
        $id = (string) $orders->request($org, $product->getKey(), $buyer->id, 'request:billing-lab:1')->getKey();
        $orders->confirm($id, $owner->id, 'INR', 100000, 'receipt-billing-lab-1');
        $ledger = app(OrderRefundLedger::class);
        self::assertNull($ledger->verifiedTotal('', $org, 'INR', 100000));
        self::assertNull($ledger->verifiedTotal(" \t", $org, 'INR', 100000));
        self::assertNull($ledger->verifiedTotal($id, ' ', 'INR', 100000));
        self::assertNull($ledger->verifiedTotal($id, $org, ' ', 100000));
        self::assertSame(0, $ledger->verifiedTotal($id, $org, 'INR', 100000));
        app(OrderRefundRecorder::class)->record($owner->id, $id, 25000, 'partial', 'refund-boundary-001');
        self::assertSame(25000, $ledger->verifiedTotal($id, $org, 'INR', 100000));
        self::assertNull($ledger->verifiedTotal($id, $other, 'INR', 100000));
        self::assertNull($ledger->verifiedTotal($id, $org, 'USD', 100000));
        self::assertNull($ledger->verifiedTotal($id, $org, 'INR', 24999));
        $this->assertDatabaseCount('commerce_order_refund_records', 1);
    }
}
