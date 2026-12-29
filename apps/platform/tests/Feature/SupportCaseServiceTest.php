<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Services\Staff\PlatformStaffAuthority;
use App\Services\Staff\StaffDirectory;
use App\Services\Support\SupportCaseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use KMJ\MainPlatform\Catalog\Models\Product;
use KMJ\MainPlatform\Commerce\Services\CommercialOrderService;
use KMJ\MainPlatform\Organizations\Models\OrganizationMembership;
use KMJ\MainPlatform\Organizations\Services\OrganizationCreator;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

final class SupportCaseServiceTest extends TestCase
{
    use RefreshDatabase;

    private function person(bool $owner = false): User
    {
        $user = User::factory()->create(['email_verified_at' => now(), 'is_platform_owner' => $owner]);
        DB::table('passkeys')->insert([
            'user_id' => $user->id, 'name' => 'Synthetic support test',
            'credential_id' => 'support-test-'.$user->id, 'credential' => '{}',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $user;
    }

    private function member(User $owner, string $department = 'Support'): User
    {
        $user = $this->person();
        $directory = app(StaffDirectory::class);
        $directory->change($owner, $user->id, 0, 'invite', $department, 7);
        $directory->change($user, $user->id, 1, 'accept');

        return $user;
    }

    /** @return array{User, User, string, string} */
    private function fixture(): array
    {
        $owner = $this->person(true);
        $buyer = $this->person();
        $organization = app(OrganizationCreator::class)->create('Support Lab', $buyer->id);
        $product = Product::query()->create(['slug' => 'support-lab', 'name' => 'Support Lab', 'status' => 'preview']);
        $order = app(CommercialOrderService::class)->request($organization->getKey(), $product->getKey(), $buyer->id, 'support-lab-request');

        return [$owner, $buyer, (string) $organization->getKey(), (string) $order->getKey()];
    }

    private function denied(int $status, callable $action): void
    {
        try {
            $action();
            self::fail('Expected a denied support capability.');
        } catch (HttpExceptionInterface $error) {
            self::assertSame($status, $error->getStatusCode());
        }
    }

    public function test_only_current_order_requester_can_open_or_read_buyer_case(): void
    {
        [, $buyer, $organization, $order] = $this->fixture();
        $outsider = $this->person();
        $service = app(SupportCaseService::class);
        $id = (string) Str::uuid();
        $this->denied(404, fn () => $service->open($outsider, $id, $order, 'Synthetic problem'));
        self::assertSame($id, $service->open($buyer, $id, $order, 'Synthetic problem'));
        self::assertSame($id, $service->open($buyer, $id, $order, 'Synthetic problem'));
        $this->denied(409, fn () => $service->open($buyer, $id, $order, 'Different problem'));
        $this->denied(404, fn () => $service->view($outsider, $id));
        $case = $service->view($buyer, $id);
        self::assertSame('Synthetic problem', $case['summary']);
        self::assertArrayNotHasKey('actor_id', (array) $case['history'][0]);
        self::assertStringNotContainsString('Synthetic problem', DB::table('platform_support_cases')->where('id', $id)->value('encrypted_summary'));
        OrganizationMembership::query()->where('organization_id', $organization)->where('user_id', $buyer->id)->delete();
        $this->denied(404, fn () => $service->view($buyer, $id));
        $this->assertDatabaseCount('platform_support_cases', 1);
        $this->assertDatabaseCount('platform_support_case_events', 1);
    }

    public function test_assignment_is_owner_only_and_does_not_grant_financial_capabilities(): void
    {
        [$owner, $buyer, , $order] = $this->fixture();
        $staff = $this->member($owner);
        $other = $this->member($owner, 'Sales');
        $service = app(SupportCaseService::class);
        $id = $service->open($buyer, (string) Str::uuid(), $order, 'Synthetic problem');
        $this->denied(403, fn () => $service->assign($staff, $id, 1, $staff->id));
        $this->denied(422, fn () => $service->assign($owner, $id, 1, $buyer->id));
        $this->denied(404, fn () => $service->view($staff, $id));
        $service->assign($owner, $id, 1, $staff->id);
        self::assertSame('assigned', $service->view($staff, $id)['status']);
        $this->denied(404, fn () => $service->view($other, $id));
        $this->denied(404, fn () => $service->transition($other, $id, 2, 'close'));
        self::assertFalse(app(PlatformStaffAuthority::class)->allows($staff, PlatformStaffAuthority::BILLING_REFUND_RECORD));
        $this->assertDatabaseCount('platform_support_case_events', 2);
    }

    public function test_escalation_withdraws_delegation_and_closure_is_revisioned_and_terminal(): void
    {
        [$owner, $buyer, , $order] = $this->fixture();
        $staff = $this->member($owner);
        $service = app(SupportCaseService::class);
        $ledgerCount = DB::table('commerce_ledger')->count();
        $id = $service->open($buyer, (string) Str::uuid(), $order, 'Synthetic problem');
        $service->assign($owner, $id, 1, $staff->id);
        $this->denied(409, fn () => $service->transition($staff, $id, 1, 'escalate'));
        $service->transition($staff, $id, 2, 'escalate');
        $this->denied(404, fn () => $service->view($staff, $id));
        $this->denied(404, fn () => $service->transition($staff, $id, 3, 'close'));
        $service->assign($owner, $id, 3, $staff->id);
        $service->transition($owner, $id, 4, 'close');
        $this->denied(409, fn () => $service->assign($owner, $id, 5, $staff->id));
        $case = $service->view($owner, $id);
        self::assertSame('closed', $case['status']);
        self::assertSame(['close', 'assign', 'escalate', 'assign', 'open'], array_column($case['history'], 'action'));
        $this->assertDatabaseHas('platform_support_case_events', ['case_id' => $id, 'action' => 'escalate', 'actor_id' => $staff->id, 'revision' => 3]);
        $this->assertDatabaseCount('commerce_ledger', $ledgerCount);
        $this->assertDatabaseCount('commerce_order_refund_records', 0);
    }

    public function test_membership_revision_and_passkey_changes_invalidate_old_delegation(): void
    {
        [$owner, $buyer, , $order] = $this->fixture();
        $staff = $this->member($owner);
        $directory = app(StaffDirectory::class);
        $service = app(SupportCaseService::class);
        $id = $service->open($buyer, (string) Str::uuid(), $order, 'Synthetic problem');
        $service->assign($owner, $id, 1, $staff->id);
        $directory->change($owner, $staff->id, 2, 'suspend');
        $this->denied(404, fn () => $service->view($staff, $id));
        $directory->change($owner, $staff->id, 3, 'resume');
        $this->denied(404, fn () => $service->view($staff, $id));
        $service->assign($owner, $id, 2, $staff->id);
        DB::table('passkeys')->where('user_id', $staff->id)->delete();
        $this->denied(404, fn () => $service->view($staff, $id));
        $this->denied(404, fn () => $service->transition($staff, $id, 3, 'close'));
        $this->assertDatabaseCount('platform_support_case_events', 3);
    }

    public function test_mismatched_order_scope_fails_closed_even_for_owner(): void
    {
        [$owner, $buyer, , $order] = $this->fixture();
        $service = app(SupportCaseService::class);
        $id = $service->open($buyer, (string) Str::uuid(), $order, 'Synthetic problem');
        $other = app(OrganizationCreator::class)->create('Separate Support Lab', $buyer->id);
        DB::table('platform_support_cases')->where('id', $id)->update(['organization_id' => $other->getKey()]);
        $this->denied(404, fn () => $service->view($owner, $id));
        $this->denied(404, fn () => $service->view($buyer, $id));
        $this->assertDatabaseCount('platform_support_case_events', 1);
    }
}
