<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Services\Mail\MailEngineAccessPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class MailEngineAccessPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_ungranted_staff_and_unknown_abilities_fail_closed(): void
    {
        $staff = $this->principal();

        self::assertFalse($this->policy()->allows($staff, 'mailbox.read'));
        self::assertFalse($this->policy()->allows($staff, 'mail.admin'));
        self::assertFalse($this->policy()->allows($staff, 'smtp.raw'));
    }

    public function test_verified_passkey_staff_with_explicit_grant_get_only_basic_mailbox_access(): void
    {
        $staff = $this->principal();
        $owner = $this->principal();
        $this->grant($staff, $owner);

        self::assertTrue($this->policy()->allows($staff, 'mailbox.read'));
        self::assertTrue($this->policy()->allows($staff, 'mailbox.send'));
        self::assertFalse($this->policy()->allows($staff, 'mailbox.manage'));
        self::assertFalse($this->policy()->allows($staff, 'mail.admin'));
        self::assertFalse($this->policy()->allows($staff, 'mail.recover'));
    }

    public function test_expired_revoked_or_unverified_grants_are_denied(): void
    {
        $staff = $this->principal();
        $owner = $this->principal();
        $this->grant($staff, $owner, now()->subSecond());

        self::assertFalse($this->policy()->allows($staff, 'mailbox.read'));

        DB::table('mail_staff_grants')->where('user_id', $staff->getKey())->update([
            'expires_at' => now()->addHour(),
            'revoked_at' => now(),
        ]);
        self::assertFalse($this->policy()->allows($staff, 'mailbox.read'));

        DB::table('mail_staff_grants')->where('user_id', $staff->getKey())->update([
            'revoked_at' => null,
        ]);
        $staff->forceFill(['email_verified_at' => null])->save();
        self::assertFalse($this->policy()->allows($staff, 'mailbox.read'));
    }

    public function test_customer_is_denied_even_if_staff_grant_is_inserted(): void
    {
        $customer = $this->principal();
        $owner = $this->principal();
        $customer->customerProfile()->create(['account_type' => 'individual', 'phone' => '9999990000', 'country' => 'IN']);
        $this->grant($customer, $owner);

        self::assertFalse($this->policy()->allows($customer, 'mailbox.read'));
        self::assertFalse($this->policy()->allows($customer, 'mailbox.send'));
    }

    public function test_registered_passkey_is_mandatory_even_with_staff_grant(): void
    {
        $staff = $this->principal(false);
        $owner = $this->principal();
        $this->grant($staff, $owner);

        self::assertFalse($this->policy()->allows($staff, 'mailbox.read'));
    }

    public function test_only_exact_configured_platform_owner_gets_admin_and_recovery_actions(): void
    {
        $owner = $this->principal();
        $owner->forceFill(['is_platform_owner' => true])->save();
        config()->set('kmj-super-admin.owner_email', strtoupper((string) $owner->email));

        self::assertTrue($this->policy()->allows($owner, 'mail.admin'));
        self::assertTrue($this->policy()->allows($owner, 'mail.recover'));

        config()->set('kmj-super-admin.owner_email', 'other-owner@example.invalid');

        self::assertFalse($this->policy()->allows($owner, 'mail.admin'));
        self::assertFalse($this->policy()->allows($owner, 'mailbox.read'));
    }

    private function policy(): MailEngineAccessPolicy
    {
        return app(MailEngineAccessPolicy::class);
    }

    private function principal(bool $withPasskey = true): User
    {
        $user = User::factory()->create(['email_verified_at' => now()]);

        if ($withPasskey) {
            DB::table('passkeys')->insert([
                'user_id' => $user->getKey(),
                'name' => 'Internal mail test passkey',
                'credential_id' => 'kmj-mail-'.Str::uuid(),
                'credential' => '{}',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $user;
    }

    private function grant(User $staff, User $owner, mixed $expiresAt = null): void
    {
        DB::table('mail_staff_grants')->insert([
            'user_id' => $staff->getKey(),
            'role' => 'staff',
            'granted_by' => $owner->getKey(),
            'expires_at' => $expiresAt,
            'revoked_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
