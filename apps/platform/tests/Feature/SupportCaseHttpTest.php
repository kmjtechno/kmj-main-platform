<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Services\Staff\StaffDirectory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use KMJ\MainPlatform\Catalog\Models\Product;
use KMJ\MainPlatform\Commerce\Services\CommercialOrderService;
use KMJ\MainPlatform\Organizations\Models\OrganizationMembership;
use KMJ\MainPlatform\Organizations\Services\OrganizationCreator;
use Tests\TestCase;

final class SupportCaseHttpTest extends TestCase
{
    use RefreshDatabase;

    private function person(bool $owner = false): User
    {
        $user = User::factory()->create(['email_verified_at' => now(), 'is_platform_owner' => $owner]);
        DB::table('passkeys')->insert([
            'user_id' => $user->id, 'name' => 'Synthetic support HTTP test',
            'credential_id' => 'support-http-'.$user->id, 'credential' => '{}',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $user;
    }

    private function signIn(User $user): void
    {
        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => now()->timestamp]);
    }

    /** @return array{User, User, string, string} */
    private function fixture(): array
    {
        $owner = $this->person(true);
        $buyer = $this->person();
        $organization = app(OrganizationCreator::class)->create('Synthetic support HTTP lab', $buyer->id);
        $product = Product::query()->create(['slug' => 'support-http-lab', 'name' => 'Support HTTP Lab', 'status' => 'preview']);
        $order = app(CommercialOrderService::class)->request($organization->getKey(), $product->getKey(), $buyer->id, 'support-http-request');

        return [$owner, $buyer, (string) $organization->getKey(), (string) $order->getKey()];
    }

    private function member(User $owner): User
    {
        $staff = $this->person();
        $directory = app(StaffDirectory::class);
        $directory->change($owner, $staff->id, 0, 'invite', 'Support', 7);
        $directory->change($staff, $staff->id, 1, 'accept');

        return $staff;
    }

    public function test_order_linked_case_is_private_and_requires_confirmed_buyer_access(): void
    {
        [, $buyer, $organization, $order] = $this->fixture();
        $form = '/customer/orders/'.$order.'/support-cases';
        $id = (string) Str::uuid();
        $detail = '/customer/support-cases/'.$id;
        $this->assertSame($form, route('support.buyer.create', ['orderId' => $order], false));
        $this->assertSame($form, route('support.buyer.open', ['orderId' => $order], false));
        $this->get($form)->assertRedirect();
        $this->actingAs($buyer)->withSession(['auth.password_confirmed_at' => 0]);
        $this->get($form)->assertRedirect();
        $this->signIn($this->person());
        $this->get($form)->assertNotFound();
        $this->post($form, ['case_id' => $id, 'summary' => 'Synthetic HTTP issue'])->assertNotFound();
        $this->signIn($buyer);
        $this->get($form)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertInertia(fn (Assert $page) => $page->component('support-cases')->where('portal', 'buyer')->where('order.id', $order));
        $this->post($form, ['case_id' => $id, 'summary' => 'Synthetic HTTP issue'])->assertRedirect($detail);
        $this->post($form, ['case_id' => $id, 'summary' => 'Synthetic HTTP issue'])->assertRedirect($detail);
        $this->get($detail)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('support-cases')->where('selected.summary', 'Synthetic HTTP issue')
            ->where('cases.data.0.id', $id)->missing('selected.history.0.actor_id')->where('assignees', []));
        $this->get('/operator/support-cases')->assertForbidden();
        OrganizationMembership::query()->where('organization_id', $organization)->where('user_id', $buyer->id)->delete();
        $this->get($detail)->assertNotFound();
        $this->get('/customer/support-cases')->assertOk()->assertInertia(fn (Assert $page) => $page->where('cases.data', []));
        $this->assertDatabaseCount('platform_support_cases', 1);
        $this->assertDatabaseCount('platform_support_case_events', 1);
    }

    public function test_owner_and_assigned_staff_portals_enforce_scope_revision_and_escalation(): void
    {
        [$owner, $buyer, , $order] = $this->fixture();
        $staff = $this->member($owner);
        $other = $this->member($owner);
        $id = (string) Str::uuid();
        $ownerCase = '/operator/support-cases/'.$id;
        $staffCase = '/staff/support-cases/'.$id;
        $ledgerCount = DB::table('commerce_ledger')->count();
        $this->signIn($buyer);
        $this->post('/customer/orders/'.$order.'/support-cases', ['case_id' => $id, 'summary' => 'Synthetic case'])->assertRedirect();
        $this->signIn($staff);
        $this->get($staffCase)->assertNotFound();
        $this->post($ownerCase.'/assign', ['revision' => 1, 'assignee_id' => $staff->id])->assertForbidden();
        $this->signIn($owner);
        $this->get($ownerCase)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('operator-support-cases')->where('portal', 'owner')->has('assignees', 2));
        $this->post($ownerCase.'/assign', ['revision' => 1, 'assignee_id' => $staff->id])->assertRedirect($ownerCase);
        $this->signIn($other);
        $this->get($staffCase)->assertNotFound();
        $this->post($staffCase.'/transition', ['revision' => 2, 'action' => 'close'])->assertNotFound();
        $this->signIn($staff);
        $this->get($staffCase)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('cases.data.0.id', $id)->where('selected.revision', 2)->missing('selected.history.0.actor_id')->where('assignees', []));
        $this->post($staffCase.'/transition', ['revision' => 1, 'action' => 'close'])->assertStatus(409);
        $this->post($staffCase.'/transition', ['revision' => 2, 'action' => 'escalate'])->assertRedirect('/staff/support-cases');
        $this->get($staffCase)->assertNotFound();
        $this->get('/staff/support-cases')->assertOk()->assertInertia(fn (Assert $page) => $page->where('cases.data', []));
        $this->assertDatabaseHas('platform_support_cases', ['id' => $id, 'status' => 'escalated', 'revision' => 3]);
        $this->assertDatabaseCount('commerce_ledger', $ledgerCount);
        $this->assertDatabaseCount('commerce_order_refund_records', 0);
    }

    public function test_staff_revocation_invalidates_existing_session_and_reinvitation_does_not_revive_assignment(): void
    {
        [$owner, $buyer, , $order] = $this->fixture();
        $staff = $this->member($owner);
        $id = (string) Str::uuid();
        $this->signIn($buyer);
        $this->post('/customer/orders/'.$order.'/support-cases', ['case_id' => $id, 'summary' => 'Synthetic issue'])->assertRedirect();
        $this->signIn($owner);
        $this->post('/operator/support-cases/'.$id.'/assign', ['revision' => 1, 'assignee_id' => $staff->id])->assertRedirect();
        $this->signIn($staff);
        $this->get('/staff/support-cases/'.$id)->assertOk();
        $directory = app(StaffDirectory::class);
        $directory->change($owner, $staff->id, 2, 'suspend');
        $this->get('/staff/support-cases')->assertForbidden();
        $directory->change($owner, $staff->id, 3, 'resume');
        $this->get('/staff/support-cases/'.$id)->assertNotFound();
        $this->get('/staff/support-cases')->assertOk()->assertInertia(fn (Assert $page) => $page->where('cases.data', []));
        $this->assertDatabaseCount('platform_support_case_events', 2);
    }
}
