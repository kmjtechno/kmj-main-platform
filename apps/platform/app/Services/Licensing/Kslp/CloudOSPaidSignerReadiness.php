<?php

declare(strict_types=1);

namespace App\Services\Licensing\Kslp;

use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A read-only, redacted readiness inventory. Public registry and plan checks
 * never imply access to a protected private signer or native acceptance.
 */
final class CloudOSPaidSignerReadiness
{
    public function __construct(
        private readonly KslpKeyRegistry $keys,
        private readonly KslpEntitlementResolver $profiles,
    ) {}

    /** @return array<string, mixed> */
    public function snapshot(): array
    {
        $result = [
            'schema_ready' => false,
            'active_valid_public_keys' => 0,
            'active_invalid_public_keys' => 0,
            'active_finite_public_keys' => 0,
            'professional_profile_configured' => false,
            'business_profile_configured' => false,
            'signer_container_binding_present' => app()->bound(KslpSigner::class),
            'protected_signer_verified' => false,
            'native_device_verified' => false,
            'production_issuance_authorized' => false,
        ];

        foreach (['kslp_signing_keys', 'products', 'plans', 'cloudos_paid_order_terms', 'kslp_licenses', 'kslp_activations'] as $table) {
            if (! Schema::hasTable($table)) {
                return $result;
            }
        }
        if (! Schema::hasColumn('kslp_signing_keys', 'product_id')
            || ! Schema::hasColumn('kslp_licenses', 'commercial_order_id')) {
            return $result;
        }
        $result['schema_ready'] = true;
        $active = DB::table('kslp_signing_keys')->where('purpose', 'license')
            ->whereNull('product_id')->where('status', 'active')->whereNull('revoked_at')
            ->where('not_before', '<=', now())
            ->where(fn ($query) => $query->whereNull('not_after')->orWhere('not_after', '>', now()))
            ->orderBy('kid')->limit(101)->get(['kid', 'not_after']);
        if ($active->count() > 100) {
            // Unexpected registry size is review-required. Do not report a
            // partial scan as an exact readiness result.
            $result['schema_ready'] = false;

            return $result;
        }

        foreach ($active as $key) {
            try {
                $public = $this->keys->publicKey((string) $key->kid, 'license');
                if (strlen($public) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
                    throw new DomainException('KSLP_INVALID_PUBLIC_KEY');
                }
                $result['active_valid_public_keys']++;
                if ($key->not_after !== null) {
                    $result['active_finite_public_keys']++;
                }
            } catch (DomainException) {
                $result['active_invalid_public_keys']++;
            }
        }

        foreach (['professional', 'business'] as $plan) {
            try {
                [$features, $limits] = $this->profiles->resolve([
                    'product' => 'KMJ_CLOUDOS',
                    'plan' => $plan,
                    'issuer_organization_id' => null,
                ]);
                $result[$plan.'_profile_configured'] = is_array($features) && is_array($limits)
                    && ($features !== [] || $limits !== []);
            } catch (DomainException) {
                // Missing/inactive/mismatched native profiles remain blocked.
            }
        }

        return $result;
    }
}
