<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Services\Staff\StaffDirectory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class StaffPayslipWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    private function person(bool $owner = false, bool $passkey = true): User
    {
        $user = User::factory()->create(['email_verified_at' => now(), 'is_platform_owner' => $owner]);
        if ($passkey) {
            DB::table('passkeys')->insert([
                'user_id' => $user->id, 'name' => 'Synthetic payslip workspace test',
                'credential_id' => 'workspace-'.$user->id, 'credential' => '{}',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $user;
    }

    private function member(User $owner): User
    {
        $staff = $this->person();
        app(StaffDirectory::class)->change($owner, (int) $staff->id, 0, 'invite', 'Synthetic team', 30);
        app(StaffDirectory::class)->change($staff, (int) $staff->id, 1, 'accept');

        return $staff;
    }

    private function signIn(User $user): void
    {
        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => now()->timestamp]);
    }

    public function test_workspaces_keep_drafts_private_and_only_expose_own_published_statement(): void
    {
        $this->travelTo(Carbon::parse('2026-12-29 12:00:00', 'Asia/Kolkata'));
        $owner = $this->person(true);
        $staff = $this->member($owner);
        $other = $this->member($owner);
        $payload = ['staff_user_id' => $staff->id, 'period' => '2026-12', 'gross_minor' => 500000, 'deduction_minor' => 20000];
        $this->signIn($staff);
        $this->get('/operator/payroll')->assertForbidden();
        $this->post('/operator/payroll/drafts', $payload)->assertForbidden();
        $this->signIn($this->person(true, false));
        $this->get('/operator/payroll')->assertForbidden();

        $this->signIn($owner);
        $response = $this->get('/operator/payroll')->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertInertia(fn (Assert $page) => $page->component('operator-payroll')
                ->has('staff', 2)->has('statements', 0)->where('current_period', '2026-12'));
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        $this->post('/operator/payroll/drafts', $payload)->assertStatus(303)->assertRedirect('/operator/payroll');
        $id = (int) DB::table('platform_staff_pay_statements')->value('id');
        $this->get('/operator/payroll')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('operator-payroll')
                ->has('statements', 1)->where('statements.0.status', 'draft'));
        $this->signIn($staff);
        $this->get('/staff/payslips/workspace')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('staff-payslips')->has('statements', 0));
        $this->post('/operator/payroll/drafts/'.$id.'/publish', ['revision' => 1])->assertForbidden();

        $this->signIn($owner);
        $this->post('/operator/payroll/drafts/'.$id.'/publish', ['revision' => 2])->assertStatus(409);
        $this->post('/operator/payroll/drafts/'.$id.'/publish', ['revision' => 1])
            ->assertStatus(303)->assertRedirect('/operator/payroll');
        $this->signIn($other);
        $this->get('/staff/payslips/workspace?staff_user_id='.$staff->id)->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('staff-payslips')->has('statements', 0));
        $this->get('/staff/payslips/'.$id.'/download')->assertNotFound();
        $this->signIn($staff);
        $response = $this->get('/staff/payslips/workspace')->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertInertia(fn (Assert $page) => $page->component('staff-payslips')
                ->has('statements', 1)->where('statements.0.id', $id)
                ->where('statements.0.net_minor', 480000)->missing('statements.0.staff_user_id'));
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->get('/staff/payslips/'.$id.'/download')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        DB::table('passkeys')->where('user_id', $staff->id)->delete();
        $this->get('/staff/payslips/workspace')->assertForbidden();
        $this->assertDatabaseCount('platform_staff_pay_statements', 1);
    }
}
