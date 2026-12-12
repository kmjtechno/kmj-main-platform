<?php

declare(strict_types=1);

namespace App\Services\Licensing\Kslp;

use App\Models\User;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use KMJ\MainPlatform\Organizations\Services\OrganizationCapabilityContext;
use KMJ\MainPlatform\Organizations\Services\OrganizationDirectory;

/**
 * Gated KSLP-v1 CloudOS device-seat recovery with real new-device Ed25519
 * possession proof; never a browser-only "reset HWID" permission.
 *
 * Disabled in all environments until independent signed client proof,
 * issuer policy, offline-lease time/sequence and acceptance gates are attested.
 */
final class KslpCustomerDeviceTransfer
{
    public const COOLDOWN_HOURS = 24;

    public function __construct(
        private readonly OrganizationDirectory $organizations,
        private readonly OrganizationCapabilityContext $capabilities,
        private readonly KslpActivationProof $proof,
        private readonly KslpLicenseControlPlane $control,
    ) {}

    /** @return array<string, mixed> */
    public function challenge(User $actor, string $licenseId, string $newServerIdentity): array
    {
        return DB::transaction(function () use ($actor, $licenseId, $newServerIdentity): array {
            $this->eligible($actor, $licenseId, true);
            $this->requireTransferWindow($licenseId);

            // The KSLP proof service parses Ed25519 public keys and generates
            // an expiring, single-use, server-bound random challenge.
            $challenge = $this->proof->challenge($licenseId, $newServerIdentity);

            return [
                ...$challenge,
                'license_id' => $licenseId,
                'signature_domain' => 'KSLP-ACTIVATE-v1',
                'status' => 'proof_required',
            ];
        }, 3);
    }

    /**
     * @return array{activation_id: string, signed_lease_issued: bool, status: string}
     */
    public function transfer(
        User $actor,
        string $licenseId,
        string $newServerIdentity,
        string $newMachineHash,
        string $idempotencyKey,
        string $challengeId,
        string $nonce,
        string $signature,
        string $deviceSignature,
        string $reason,
    ): array {
        if (mb_strlen(trim($reason)) < 8 || mb_strlen(trim($reason)) > 240) {
            throw new DomainException('KSLP_TRANSFER_REASON_REQUIRED');
        }

        return DB::transaction(function () use (
            $actor, $licenseId, $newServerIdentity, $newMachineHash,
            $idempotencyKey, $challengeId, $nonce, $signature, $deviceSignature, $reason,
        ): array {
            $this->eligible($actor, $licenseId, true);
            $this->verifyDeviceBindingProof(
                $licenseId, $newServerIdentity, $newMachineHash,
                $idempotencyKey, $challengeId, $nonce, $signature, $deviceSignature,
            );

            // An exact successful retry is safe even within a cooldown. The
            // control plane validates license, active binding and device pair.
            $existing = DB::table('kslp_activations')
                ->where('idempotency_key', $idempotencyKey)
                ->first();
            if ($existing !== null) {
                // A normal activation also owns an idempotency key. Never
                // acknowledge it as a customer transfer unless the LATEST
                // committed transfer audit event proves this exact request
                // and this customer initiated an actual seat replacement.
                $event = DB::table('kslp_license_events')
                    ->where('license_id', $licenseId)
                    ->where('action', 'transferred')
                    ->orderByDesc('id')
                    ->first(['actor_id', 'metadata']);
                $metadata = is_string($event?->metadata)
                    ? json_decode($event->metadata, true)
                    : null;
                if ($event === null
                    || ! hash_equals('customer:'.$actor->getKey(), (string) $event->actor_id)
                    || ! is_array($metadata)
                    || ! is_string($metadata['transfer_request_sha256'] ?? null)
                    || ! hash_equals(hash('sha256', $idempotencyKey), $metadata['transfer_request_sha256'])) {
                    throw new DomainException('KSLP_TRANSFER_RETRY_UNPROVEN');
                }
            } else {
                $this->requireTransferWindow($licenseId, $newServerIdentity, $newMachineHash);
            }

            // This nested KSLP transaction serializes the current license,
            // consumes the one-time proof atomically and rolls back the old
            // deactivation if new device verification fails.
            $next = $this->control->transfer(
                $licenseId, $newServerIdentity, $newMachineHash,
                $idempotencyKey, 'customer:'.$actor->getKey(), $reason,
                $challengeId, $nonce, $signature,
            );

            if ($existing === null) {
                // Signed online renewals now require a newer monotonic
                // sequence. Previously cached offline leases may remain
                // valid until their independently capped 24h expiry.
                DB::table('kslp_licenses')->where('id', $licenseId)->update([
                    'sequence' => DB::raw('sequence+1'),
                    'updated_at' => now(),
                ]);
            }

            return [
                'activation_id' => (string) $next['id'],
                'signed_lease_issued' => false,
                'status' => 'device_transfer_recorded_pending_signed_lease',
            ];
        }, 3);
    }

    /**
     * An activation challenge proves possession of a device Ed25519 key, but
     * its KSLP-ACTIVATE-v1 signature does not bind the submitted machine hash.
     * A second domain-separated signature binds the exact requested transfer
     * (license, key, hash, idempotency key and one-time challenge) before any
     * old seat can be deactivated. Native SDK hardware derivation is a
     * separate production acceptance requirement.
     */
    private function verifyDeviceBindingProof(
        string $licenseId,
        string $serverIdentity,
        string $machineHash,
        string $requestId,
        string $challengeId,
        string $nonce,
        string $activationSignature,
        string $deviceSignature,
    ): void {
        if (preg_match('/\A[a-f0-9]{64}\z/', $machineHash) !== 1
            || preg_match('/\Aed25519:[A-Za-z0-9_-]{43}\z/', $serverIdentity) !== 1
            || preg_match('/\A[A-Za-z0-9_-]{86}\z/', $deviceSignature) !== 1) {
            throw new DomainException('KSLP_TRANSFER_DEVICE_PROOF_INVALID');
        }

        $publicKey = base64_decode(strtr(substr($serverIdentity, 8), '-_', '+/'), true);
        $proof = base64_decode(strtr($deviceSignature, '-_', '+/'), true);
        if ($publicKey === false || strlen($publicKey) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES
            || $proof === false || strlen($proof) !== SODIUM_CRYPTO_SIGN_BYTES
            || ! hash_equals($serverIdentity, 'ed25519:'.rtrim(strtr(base64_encode($publicKey), '+/', '-_'), '='))) {
            throw new DomainException('KSLP_TRANSFER_DEVICE_PROOF_INVALID');
        }

        // PHP's Base64 decoder accepts non-zero unused pad bits. Rust/native
        // KSLP verification refuses those aliases: require one canonical
        // unpadded Base64URL byte representation for each signed field.
        $activation = base64_decode(strtr($activationSignature, '-_', '+/'), true);
        $nonceBytes = base64_decode(strtr($nonce, '-_', '+/'), true);
        $canonical = static fn (string $bytes): string => rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
        if ($activation === false || strlen($activation) !== SODIUM_CRYPTO_SIGN_BYTES
            || ! hash_equals($activationSignature, $canonical($activation))
            || $nonceBytes === false || strlen($nonceBytes) !== 32
            || ! hash_equals($nonce, $canonical($nonceBytes))
            || ! hash_equals($deviceSignature, $canonical($proof))) {
            throw new DomainException('KSLP_TRANSFER_DEVICE_PROOF_INVALID');
        }

        $message = implode('|', [
            'KSLP-DEVICE-TRANSFER-v1',
            $licenseId,
            $serverIdentity,
            $machineHash,
            $requestId,
            $challengeId,
            $nonce,
        ]);
        // A successful idempotent retry can return before challenge consume().
        // Verify BOTH domain-separated signatures here, so an otherwise valid
        // transfer proof never masks a forged activation proof on replay.
        $activationMessage = 'KSLP-ACTIVATE-v1|'.$licenseId.'|'.$nonce;
        if (! sodium_crypto_sign_verify_detached($activation, $activationMessage, $publicKey)
            || ! sodium_crypto_sign_verify_detached($proof, $message, $publicKey)) {
            throw new DomainException('KSLP_TRANSFER_DEVICE_PROOF_INVALID');
        }
    }

    private function eligible(User $actor, string $licenseId, bool $lock): void
    {
        // PostgreSQL stores license IDs as uuid. Never interpolate a caller's
        // malformed path segment into that typed comparison (SQLSTATE 22P02).
        // Both challenge and completion fail closed with a uniform denial.
        if (! $actor->hasVerifiedEmail() || ! Str::isUuid($licenseId)) {
            throw new DomainException('KSLP_TRANSFER_DENIED');
        }

        $query = DB::table('kslp_licenses')->where('id', $licenseId);
        $license = ($lock ? $query->lockForUpdate() : $query)->first();
        if ($license === null) {
            throw new DomainException('KSLP_TRANSFER_DENIED');
        }

        $scope = (string) $license->customer_id;
        $owned = hash_equals((string) $actor->getKey(), $scope);
        if (! $owned && Str::isUuid($scope)) {
            // Organization IDs are PostgreSQL UUIDs, while first-party
            // customer IDs are numeric. Reject a foreign numeric customer
            // without ever binding it against organization_id::uuid.
            // Serialize with membership role changes/deletions while the
            // license lock is held. A proof made before revocation is not
            // a transferable authorization token.
            $membership = DB::table('organization_memberships')
                ->where('user_id', (int) $actor->getKey())
                ->where('organization_id', $scope)
                ->lockForUpdate()
                ->first(['role']);

            if ($membership !== null && in_array((string) $membership->role, ['owner', 'admin'], true)) {
                foreach ($this->organizations->forUser((int) $actor->getKey()) as $org) {
                    if ($org['id'] === $scope
                        && $this->capabilities->allows((int) $actor->getKey(), $scope, 'license.manage')) {
                        $owned = true;
                        break;
                    }
                }
            }
        }

        // A legacy vendor-issued CloudOS row is never an owner-issued seat.
        // A developer subscription cannot authorize first-party recovery.
        if (! $owned || ($license->issuer_organization_id ?? null) !== null
            || $license->product !== 'KMJ_CLOUDOS'
            || $license->plan === 'trial'
            || $license->status !== 'active'
            || $license->revoked_at !== null
            || Carbon::parse($license->starts_at)->gt(now())
            || Carbon::parse($license->expires_at)->lte(now())) {
            throw new DomainException('KSLP_TRANSFER_DENIED');
        }
    }

    private function requireTransferWindow(
        string $licenseId,
        ?string $newServerIdentity = null,
        ?string $newMachineHash = null,
    ): void {
        // No valid active seat, multiple live bindings, or a recently
        // activated seat -> never silently mint another concurrent device.
        $active = DB::table('kslp_activations')->where('license_id', $licenseId)
            ->whereNull('deactivated_at')
            ->limit(2)->get(['server_identity', 'machine_identity_hash', 'activated_at']);
        if ($active->count() !== 1) {
            throw new DomainException('KSLP_TRANSFER_SEAT_NOT_READY');
        }
        $current = $active->first();
        if (Carbon::parse($current->activated_at)->gt(now()->subHours(self::COOLDOWN_HOURS))) {
            throw new DomainException('KSLP_TRANSFER_COOLDOWN');
        }
        if ($newServerIdentity !== null && $newMachineHash !== null
            && hash_equals((string) $current->server_identity, $newServerIdentity)
            && hash_equals((string) $current->machine_identity_hash, $newMachineHash)) {
            throw new DomainException('KSLP_TRANSFER_SAME_DEVICE');
        }

        // Audited transfer events, not client timestamps, govern cooldown.
        if (DB::table('kslp_license_events')->where('license_id', $licenseId)
            ->where('action', 'transferred')
            ->where('created_at', '>', now()->subHours(self::COOLDOWN_HOURS))
            ->exists()) {
            throw new DomainException('KSLP_TRANSFER_COOLDOWN');
        }
    }
}
