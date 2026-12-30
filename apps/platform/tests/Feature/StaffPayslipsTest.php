<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Services\Staff\PlatformStaffAuthority;
use App\Services\Staff\StaffDirectory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class StaffPayslipsTest extends TestCase
{
    use RefreshDatabase;

    private function person(bool $owner = false, bool $passkey = true): User
    {
        $user = User::factory()->create(['email_verified_at' => now(), 'is_platform_owner' => $owner]);
        if ($passkey) {
            DB::table('passkeys')->insert([
                'user_id' => $user->id, 'name' => 'Synthetic payslip test',
                'credential_id' => 'payslips-'.$user->id, 'credential' => '{}',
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

    public function test_draft_is_private_and_only_owner_can_publish_an_immutable_statement(): void
    {
        $this->travelTo(Carbon::parse('2026-12-29 12:00:00', 'Asia/Kolkata'));
        $owner = $this->person(true);
        $staff = $this->member($owner);
        $other = $this->member($owner);
        $payload = ['staff_user_id' => $staff->id, 'period' => '2026-12', 'gross_minor' => 500000, 'deduction_minor' => 20000];
        $this->signIn($staff);
        $this->postJson('/operator/payroll/statements', $payload)->assertForbidden();

        $this->signIn($owner);
        $id = (int) $this->postJson('/operator/payroll/statements', $payload)
            ->assertCreated()->assertJsonPath('status', 'draft')->json('id');
        $this->postJson('/operator/payroll/statements', $payload)->assertStatus(409);
        $this->signIn($staff);
        $this->getJson('/staff/payslips')->assertOk()->assertExactJson(['statements' => []]);
        $this->getJson('/staff/payslips/'.$id)->assertNotFound();
        $this->get('/staff/payslips/'.$id.'/download')->assertNotFound();
        $this->postJson('/operator/payroll/statements/'.$id.'/publish', ['revision' => 1])->assertForbidden();

        $this->signIn($owner);
        $this->postJson('/operator/payroll/statements/'.$id.'/publish', ['revision' => 2])->assertStatus(409);
        $this->postJson('/operator/payroll/statements/'.$id.'/publish', ['revision' => 1])->assertOk();
        $this->postJson('/operator/payroll/statements/'.$id.'/publish', ['revision' => 2])->assertStatus(409);
        $this->signIn($other);
        $this->getJson('/staff/payslips/'.$id)->assertNotFound();
        $this->get('/staff/payslips/'.$id.'/download')->assertNotFound();
        $this->getJson('/staff/payslips?staff_user_id='.$staff->id)->assertOk()->assertExactJson(['statements' => []]);

        $this->signIn($staff);
        $this->getJson('/staff/payslips/'.$id)->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertJsonPath('gross_minor', 500000)->assertJsonPath('net_minor', 480000)
            ->assertJsonMissingPath('created_by')->assertJsonMissingPath('published_by')
            ->assertJsonMissingPath('staff_user_id');
        $this->getJson('/staff/payslips')->assertOk()->assertJsonCount(1, 'statements');
        $pdf = $this->get('/staff/payslips/'.$id.'/download')->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'attachment; filename="payslip-2026-12.pdf"')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        self::assertStringContainsString('no-store', (string) $pdf->headers->get('Cache-Control'));
        self::assertStringStartsWith('%PDF-1.4', (string) $pdf->getContent());
        $this->assertDatabaseHas('platform_staff_pay_statements', [
            'id' => $id, 'staff_user_id' => $staff->id, 'created_by' => $owner->id,
            'published_by' => $owner->id, 'status' => 'published', 'revision' => 2,
        ]);
        self::assertFalse(app(PlatformStaffAuthority::class)->allows($staff, PlatformStaffAuthority::BILLING_REFUND_RECORD));
    }

    public function test_validation_revocation_and_fresh_passkey_checks_fail_closed(): void
    {
        $this->travelTo(Carbon::parse('2026-12-29 12:00:00', 'Asia/Kolkata'));
        $owner = $this->person(true);
        $staff = $this->member($owner);
        $outsider = $this->person();
        $payload = ['staff_user_id' => $staff->id, 'period' => '2026-11', 'gross_minor' => 400000, 'deduction_minor' => 0];
        $this->getJson('/staff/payslips')->assertUnauthorized();
        $this->signIn($outsider);
        $this->getJson('/staff/payslips')->assertForbidden();
        $this->signIn($this->person(true, false));
        $this->postJson('/operator/payroll/statements', $payload)->assertForbidden();
        $this->signIn($owner);
        $this->postJson('/operator/payroll/statements', array_replace($payload, ['period' => '2027-01']))->assertUnprocessable();
        $this->postJson('/operator/payroll/statements', array_replace($payload, ['deduction_minor' => 500000]))->assertUnprocessable();
        $this->postJson('/operator/payroll/statements', array_replace($payload, ['staff_user_id' => $outsider->id]))->assertForbidden();
        $id = (int) $this->postJson('/operator/payroll/statements', $payload)->assertCreated()->json('id');
        $this->postJson('/operator/payroll/statements/'.$id.'/publish', ['revision' => 1])->assertOk();
        $this->signIn($staff);
        $this->getJson('/staff/payslips/'.$id)->assertOk();

        DB::table('passkeys')->where('user_id', $staff->id)->delete();
        $this->get('/staff/payslips/'.$id.'/download')->assertForbidden();
        app(StaffDirectory::class)->change($owner, (int) $staff->id, 2, 'revoke');
        $this->getJson('/staff/payslips')->assertForbidden();
        $this->getJson('/staff/payslips/'.$id)->assertForbidden();
        $this->assertDatabaseCount('platform_staff_pay_statements', 1);
    }
}
