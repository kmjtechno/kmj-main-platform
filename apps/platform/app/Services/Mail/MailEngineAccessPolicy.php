<?php

declare(strict_types=1);

namespace App\Services\Mail;

use App\Models\User;
use App\Services\PlatformOwnerAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Server-side, default-deny boundary for KMJ internal mail privileges.
 *
 * Customer sessions and customer profiles must never become mail identities.
 * This policy is for authenticated platform principals, NOT untrusted JWT
 * claims from a client. Mail Core credentials remain server-side.
 */
final class MailEngineAccessPolicy
{
    private const STAFF_ABILITIES = ['mailbox.read', 'mailbox.send'];

    private const OWNER_ABILITIES = [
        'mailbox.read',
        'mailbox.send',
        'mailbox.manage',
        'mail.admin',
        'mail.recover',
    ];

    public function __construct(
        private readonly PlatformOwnerAccess $ownerAccess,
    ) {}

    public function allows(User $user, string $ability): bool
    {
        if (! in_array($ability, self::OWNER_ABILITIES, true)) {
            return false;
        }

        // Verified email and registered passkey are required for both roles.
        // A customer profile is an explicit hard deny, even if someone adds
        // an erroneous row to the existing workforce mail grants table.
        if (! $user->hasVerifiedEmail()
            || ! $user->passkeys()->exists()
            || $user->customerProfile()->exists()) {
            return false;
        }

        $configuredOwner = config('kmj-super-admin.owner_email');

        if ($this->ownerAccess->allows($user)
            && is_string($configuredOwner)
            && trim($configuredOwner) !== ''
            && hash_equals(
                strtolower(trim($configuredOwner)),
                strtolower(trim((string) $user->email)),
            )) {
            return true;
        }

        // An incorrectly flagged owner must not fall back into staff access.
        if ((bool) $user->getAttribute('is_platform_owner')
            || ! in_array($ability, self::STAFF_ABILITIES, true)) {
            return false;
        }

        // Reuse the existing audited workforce-mail grant authority; never
        // create a second source of truth for internal mail privileges.
        if (! Schema::hasTable('kmj_mail_staff')) {
            return false;
        }

        return DB::table('kmj_mail_staff')
            ->where('user_id', $user->getKey())
            ->whereNull('revoked_at')
            ->exists();
    }

    public function require(User $user, string $ability): void
    {
        abort_unless($this->allows($user, $ability), 403);
    }
}
