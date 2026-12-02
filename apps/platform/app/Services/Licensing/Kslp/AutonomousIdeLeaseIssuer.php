<?php

declare(strict_types=1);

namespace App\Services\Licensing\Kslp;

use App\Services\Licensing\AutonomousIdeLicenseContract;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use KMJ\MainPlatform\Catalog\Models\Plan;
use KMJ\MainPlatform\Catalog\Models\Product;

/**
 * KSLP-native, first-party IDE lease encoder, NOT a new license issuer.
 *
 * No purchase, product activation, device provisioning or signer private key
 * is created here. Every prerequisite comes from existing Main Platform rows,
 * an explicitly active IDE plan and a product-scoped signing key.
 */
final class AutonomousIdeLeaseIssuer
{
    private const MAX_LEASE_SECONDS = 300;

    public function __construct(
        private readonly KslpKeyRegistry $keys,
    ) {}

    public function lease(
        string $licenseId,
        string $activationId,
        KslpSigner $signer,
        ?CarbonInterface $now = null,
    ): string {
        $now ??= now();
        $timestamp = $now->getTimestamp();
        $license = DB::table('kslp_licenses')->where('id', $licenseId)->first();
        if ($license === null || $license->product !== AutonomousIdeLicenseContract::PRODUCT_ID) {
            throw new DomainException('IDE_KSLP_WRONG_PRODUCT');
        }
        // Delegated issuers may not impersonate an official KMJ product,
        // even if they register a similarly spelled application.
        if ($license->issuer_organization_id !== null) {
            throw new DomainException('IDE_KSLP_NOT_FIRST_PARTY');
        }
        if ($license->status !== 'active' || $license->revoked_at !== null
            || ! in_array($license->plan, KslpLicenseControlPlane::PLANS, true)
            || (int) $license->sequence < 1
            || $timestamp < Carbon::parse($license->starts_at)->getTimestamp()
            || $timestamp >= Carbon::parse($license->expires_at)->getTimestamp()
        ) {
            throw new DomainException('IDE_KSLP_LICENSE_INACTIVE');
        }

        $product = Product::query()
            ->where('slug', AutonomousIdeLicenseContract::PRODUCT_SLUG)
            ->where('status', 'active')
            ->first();
        if ($product === null) {
            throw new DomainException('IDE_KSLP_PRODUCT_NOT_ACTIVATED');
        }
        $plan = Plan::query()
            ->where('product_id', $product->getKey())
            ->where('code', 'ide.'.$license->plan)
            ->where('status', 'active')
            ->first();
        if ($plan === null) {
            throw new DomainException('IDE_KSLP_PLAN_NOT_AUTHORIZED');
        }

        $features = $this->decodedArray($plan->getAttribute('features'));
        $limits = $this->decodedArray($plan->getAttribute('limits'));
        if (($features[AutonomousIdeLicenseContract::CAPABILITY] ?? null) !== true) {
            throw new DomainException('IDE_KSLP_ENTITLEMENT_DENIED');
        }

        $activation = DB::table('kslp_activations')
            ->where('id', $activationId)
            ->where('license_id', $licenseId)
            ->whereNull('deactivated_at')
            ->first();
        if ($activation === null || ! $this->validServerIdentity((string) $activation->server_identity)) {
            throw new DomainException('IDE_KSLP_DEVICE_NOT_ACTIVE');
        }

        $kid = $signer->kid();
        // KslpKeyRegistry rejects generic, CloudOS and other-product keys.
        $public = $this->keys->publicKey($kid, 'license', AutonomousIdeLicenseContract::PRODUCT_ID);
        if ($public === '') {
            throw new DomainException('IDE_KSLP_KEY_NOT_ACTIVE');
        }
        $keyRow = DB::table('kslp_signing_keys')
            ->where('kid', $kid)
            ->where('purpose', 'license')
            ->where('product_id', AutonomousIdeLicenseContract::PRODUCT_ID)
            ->where('status', 'active') // retiring is verification-only
            ->whereNull('revoked_at')
            ->first(['not_after']);
        if ($keyRow === null || $keyRow->not_after === null) {
            throw new DomainException('IDE_KSLP_KEY_NOT_ACTIVE');
        }

        $expiresAt = min(
            $timestamp + self::MAX_LEASE_SECONDS,
            Carbon::parse($license->expires_at)->getTimestamp(),
            Carbon::parse($keyRow->not_after)->getTimestamp(),
        );
        if ($expiresAt <= $timestamp) {
            throw new DomainException('IDE_KSLP_LEASE_NOT_AVAILABLE');
        }
        $claims = [
            'protocol_version' => AutonomousIdeLicenseContract::PROTOCOL_VERSION,
            'contract_version' => AutonomousIdeLicenseContract::CONTRACT_VERSION,
            'license_id' => (string) $license->id,
            'customer_id' => (string) $license->customer_id,
            'product' => AutonomousIdeLicenseContract::PRODUCT_ID,
            'plan' => (string) $license->plan,
            'server_identity' => (string) $activation->server_identity,
            'activation_id' => (string) $activation->id,
            'features' => $features,
            'limits' => $limits,
            'iat' => $timestamp,
            'nbf' => $timestamp - 5,
            'exp' => $expiresAt,
            'sequence' => (int) $license->sequence,
            'nonce' => Str::random(32),
            'kid' => $kid,
            'jti' => (string) Str::uuid(),
            'aud' => AutonomousIdeLicenseContract::PRODUCT_SLUG,
            'grace_until' => $license->grace_until === null
                ? null : Carbon::parse($license->grace_until)->getTimestamp(),
        ];

        return KslpCodec::encode($claims, $kid, static function (string $message) use ($signer, $public): string {
            $signature = $signer->sign($message);
            if (strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES
                || ! sodium_crypto_sign_verify_detached($signature, $message, $public)) {
                throw new DomainException('IDE_KSLP_SIGNER_KEY_MISMATCH');
            }

            return $signature;
        });
    }

    /** @return array<array-key, mixed> */
    private function decodedArray(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }
        if (! is_string($value)) {
            return [];
        }
        $parsed = json_decode($value, true);

        return is_array($parsed) ? $parsed : [];
    }

    private function validServerIdentity(string $identity): bool
    {
        if (! str_starts_with($identity, 'ed25519:')) {
            return false;
        }
        $encoded = substr($identity, strlen('ed25519:'));
        if (preg_match('/\A[A-Za-z0-9_-]{43}\z/', $encoded) !== 1) {
            return false;
        }
        $raw = base64_decode(strtr($encoded, '-_', '+/').'=', true);

        return $raw !== false
            && strlen($raw) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES
            && hash_equals($encoded, rtrim(strtr(base64_encode($raw), '+/', '-_'), '='));
    }
}
