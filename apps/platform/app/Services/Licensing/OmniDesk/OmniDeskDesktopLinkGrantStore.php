<?php

declare(strict_types=1);

namespace App\Services\Licensing\OmniDesk;

use App\Models\User;
use App\Services\Licensing\Kslp\KslpManagedKeyService;
use App\Services\Licensing\OmniDeskLicenseContract;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * One-time browser-consented native authorization. The callback carries ONLY
 * a short-lived code and state; the protected lease issuer still requires its
 * original device signature and tenant-scoped, server-resolved license.
 */
final class OmniDeskDesktopLinkGrantStore
{
    public function __construct(
        private readonly VerifiedMemberOmniDeskAuthorizer $authorizer,
        private readonly OmniDeskProtectedLeaseService $leases,
        private readonly KslpManagedKeyService $keys,
    ) {}

    /** @param array<string, mixed> $input
     * @return array<string, string>
     */
    public function validateStart(array $input): array
    {
        $this->requireFields($input, [
            'callback', 'state', 'code_challenge', 'code_challenge_method',
            'device_fingerprint', 'installation_id', 'device_public_key',
        ]);

        if ($input['code_challenge_method'] !== 'S256'
            || ! $this->isRandom32($input['state'])
            || ! $this->isRandom32($input['code_challenge'])
            || preg_match('~\Ahttp://127\.0\.0\.1:([1-9][0-9]{3,4})/callback\z~D', $input['callback'], $matches) !== 1
            || (int) $matches[1] < 1024 || (int) $matches[1] > 65535) {
            throw new DomainException('INVALID_REQUEST');
        }
        $this->requireDevice($input);

        return $input;
    }

    /**
     * Issue only after a verified browser session explicitly consents.
     * No license ID, tenant, role or signing material is accepted from the app.
     *
     * @param  array<string, mixed>  $input
     */
    public function issue(array $input, Request $browser): string
    {
        $input = $this->validateStart($input);
        $principal = $this->authorizer->authorize($browser);
        $this->requireManager($principal);
        $reference = $this->eligibleLicense($principal->organizationId);
        $code = $this->base64Url(random_bytes(32));
        $now = now();
        $inserted = DB::table('omnidesk_desktop_link_grants')->insertOrIgnore([
            'code_sha256' => hash('sha256', $code),
            'state_sha256' => hash('sha256', $input['state']),
            'user_id' => (int) $principal->actorId,
            'organization_id' => $principal->organizationId,
            'license_id' => $reference,
            'code_challenge' => $input['code_challenge'],
            'device_public_key' => $input['device_public_key'],
            'device_fingerprint' => $input['device_fingerprint'],
            'installation_id' => $input['installation_id'],
            'expires_at' => $now->copy()->addMinutes(3),
            'consumed_at' => null,
            'created_at' => $now,
        ]);
        if ($inserted !== 1) {
            throw new DomainException('OMNIDESK_REPLAY_DETECTED');
        }

        return $input['callback'].'?'.http_build_query(['code' => $code, 'state' => $input['state']], '', '&', PHP_QUERY_RFC3986);
    }

    /** @param array<string, mixed> $input
     * @return array{license_or_entitlement_reference:string}
     */
    public function prepare(array $input): array
    {
        $grant = $this->grant($input, false);
        $this->principal($grant);

        return ['license_or_entitlement_reference' => (string) $grant['license_id']];
    }

    /**
     * Verify the original KMJ-OMNIDESK-ACTIVATE-v1 device proof and consume
     * the grant in the same transaction as activation and signing.
     *
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $activation
     * @return array<string, mixed>
     */
    public function redeem(array $input, array $activation, string $idempotencyKey): array
    {
        return DB::transaction(function () use ($input, $activation, $idempotencyKey): array {
            $grant = $this->grant($input, true);
            $principal = $this->principal($grant, true);
            foreach ([
                'license_or_entitlement_reference' => $grant['license_id'],
                'device_public_key' => $grant['device_public_key'],
                'device_public_key_fingerprint' => $grant['device_fingerprint'],
                'installation_id' => $grant['installation_id'],
            ] as $field => $expected) {
                if (! is_string($activation[$field] ?? null) || ! hash_equals((string) $expected, $activation[$field])) {
                    throw new DomainException('OMNIDESK_FORBIDDEN');
                }
            }
            $signer = app()->bound(OmniDeskSigner::class)
                ? app(OmniDeskSigner::class)
                : $this->keys->activeSignerForProduct(OmniDeskLicenseContract::PRODUCT_ID);
            if (! $signer instanceof OmniDeskSigner) {
                throw new DomainException('OMNIDESK_SIGNER_UNAVAILABLE');
            }
            // The issuer performs proof, signature, entitlement and device
            // limits checks. Its inner transaction rolls back with this grant.
            $result = $this->leases->activate($activation, $idempotencyKey, $principal, $signer);
            $updated = DB::table('omnidesk_desktop_link_grants')
                ->where('code_sha256', $grant['code_sha256'])
                ->whereNull('consumed_at')
                ->update(['consumed_at' => now()]);
            if ($updated !== 1) {
                throw new DomainException('OMNIDESK_REPLAY_DETECTED');
            }

            return $result;
        }, 3);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function grant(array $input, bool $lock): array
    {
        $this->requireFields($input, [
            'code', 'code_verifier', 'device_fingerprint', 'installation_id', 'device_public_key',
        ]);
        $this->requireDevice($input);
        if (! $this->isRandom32($input['code'])
            || preg_match('/\A[A-Za-z0-9._~-]{43,128}\z/D', $input['code_verifier']) !== 1) {
            throw new DomainException('INVALID_REQUEST');
        }
        $query = DB::table('omnidesk_desktop_link_grants')->where('code_sha256', hash('sha256', $input['code']));
        if ($lock) {
            $query->lockForUpdate();
        }
        $grant = $query->first();
        if ($grant === null || $grant->consumed_at !== null || now()->gte($grant->expires_at)
            || ! hash_equals((string) $grant->code_challenge, $this->base64Url(hash('sha256', $input['code_verifier'], true)))
            || ! hash_equals((string) $grant->device_public_key, $input['device_public_key'])
            || ! hash_equals((string) $grant->device_fingerprint, $input['device_fingerprint'])
            || ! hash_equals((string) $grant->installation_id, $input['installation_id'])) {
            throw new DomainException('OMNIDESK_FORBIDDEN');
        }

        return (array) $grant;
    }

    /** @param array<string, mixed> $grant */
    private function principal(array $grant, bool $lock = false): OmniDeskApiPrincipal
    {
        $user = User::query()->find((int) $grant['user_id']);
        $request = Request::create('/omnidesk/desktop-link', 'GET');
        $request->headers->set('X-KMJ-Organization-ID', (string) $grant['organization_id']);
        $request->setUserResolver(static fn (): ?User => $user);
        $principal = $this->authorizer->authorize($request);
        $this->requireManager($principal);
        if (! hash_equals((string) $grant['license_id'], $this->eligibleLicense($principal->organizationId, $lock))) {
            throw new DomainException('OMNIDESK_FORBIDDEN');
        }

        return $principal;
    }

    private function requireManager(OmniDeskApiPrincipal $principal): void
    {
        if (! $principal->canManage) {
            throw new DomainException('OMNIDESK_FORBIDDEN');
        }
    }

    private function eligibleLicense(string $organizationId, bool $lock = false): string
    {
        $now = now();
        $query = DB::table('products')->where('slug', OmniDeskLicenseContract::PRODUCT_SLUG)
            ->where('status', 'active')->whereIn('lifecycle', ['available', 'public-beta'])
            ->where('licensing_enabled', true);
        if ($lock) {
            $query->lockForUpdate();
        }
        $product = $query->first(['id']);
        if ($product === null) {
            throw new DomainException('OMNIDESK_FORBIDDEN');
        }
        $licenses = DB::table('kslp_licenses')->where('customer_id', $organizationId)
            ->where('product', OmniDeskLicenseContract::PRODUCT_ID)
            ->where('status', 'active')->whereNull('revoked_at')
            ->where('starts_at', '<=', $now)->where('expires_at', '>', $now)
            ->limit(2)->get(['id']);
        $entitlements = DB::table('entitlements')->where('organization_id', $organizationId)
            ->where('product_id', $product->id)->where('capability', OmniDeskLicenseContract::CAPABILITY)
            ->where('status', 'active')->where('starts_at', '<=', $now)
            ->where(static function ($query) use ($now): void {
                $query->whereNull('ends_at')->orWhere('ends_at', '>', $now);
            })->limit(2)->get(['id']);
        if ($licenses->count() !== 1 || $entitlements->count() !== 1) {
            throw new DomainException('OMNIDESK_FORBIDDEN');
        }

        return (string) $licenses->first()->id;
    }

    /** @param array<string, mixed> $input
     * @param  list<string>  $fields
     */
    private function requireFields(array $input, array $fields): void
    {
        $actual = array_keys($input);
        sort($actual);
        sort($fields);
        if ($actual !== $fields) {
            throw new DomainException('INVALID_REQUEST');
        }
        foreach ($input as $value) {
            if (! is_string($value) || $value === '' || strlen($value) > 512) {
                throw new DomainException('INVALID_REQUEST');
            }
        }
    }

    /** @param array<string, string> $input */
    private function requireDevice(array $input): void
    {
        if (! $this->isRandom32($input['device_public_key'])
            || preg_match('/\A[A-Za-z0-9_-]{1,128}\z/D', $input['installation_id']) !== 1) {
            throw new DomainException('INVALID_REQUEST');
        }
        $public = base64_decode(strtr($input['device_public_key'], '-_', '+/').'=', true);
        if ($public === false || ! hash_equals('sha256:'.hash('sha256', $public), $input['device_fingerprint'])) {
            throw new DomainException('INVALID_REQUEST');
        }
    }

    private function isRandom32(string $value): bool
    {
        if (preg_match('/\A[A-Za-z0-9_-]{43}\z/D', $value) !== 1) {
            return false;
        }
        $decoded = base64_decode(strtr($value, '-_', '+/').'=', true);

        return $decoded !== false && strlen($decoded) === 32 && hash_equals($this->base64Url($decoded), $value);
    }

    private function base64Url(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
