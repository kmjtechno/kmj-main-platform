<?php

namespace App\Services\Licensing\Kslp;

use App\Services\Commerce\CloudOSProductCatalog;
use DomainException;
use Illuminate\Support\Facades\DB;

final class KslpEntitlementResolver
{
    /**
     * @param  array<array-key, mixed>  $license
     * @return array<array-key, mixed>
     */
    public function resolve(array $license): array
    {
        if ($license['product'] === 'KMJ_CLOUDOS') {
            // Plan codes alone do not prove ownership of a product profile.
            // Never sign another product's features under the CloudOS audience.
            if (($license['issuer_organization_id'] ?? null) !== null
                || ! in_array($license['plan'] ?? null, KslpLicenseControlPlane::PLANS, true)) {
                throw new DomainException('KSLP_ENTITLEMENT_POLICY_NOT_CONFIGURED');
            }
            $p = DB::table('plans')
                ->join('products', 'products.id', '=', 'plans.product_id')
                ->where('products.slug', CloudOSProductCatalog::SLUG)
                ->where('products.status', 'active')
                ->where('plans.code', 'cloudos.'.$license['plan'])
                ->where('plans.status', 'active')
                ->first(['plans.features', 'plans.limits']);
            if (! $p) {
                throw new DomainException('KSLP_ENTITLEMENT_POLICY_NOT_CONFIGURED');
            }
            $features = json_decode((string) ($p->features ?? '[]'), true) ?: [];
            $limits = json_decode((string) ($p->limits ?? '[]'), true) ?: [];
        } else {
            $p = DB::table('kslp_licensed_products')->where('product_code', $license['product'])->where('organization_id', $license['issuer_organization_id'] ?? null)->where('status', 'active')->first();
            if (! $p) {
                throw new DomainException('KSLP_ENTITLEMENT_POLICY_NOT_CONFIGURED');
            }$features = json_decode((string) ($p->default_features ?? '[]'), true) ?: [];
            $limits = json_decode((string) ($p->default_limits ?? '[]'), true) ?: [];
        }
        if ($features === [] && $limits === []) {
            throw new DomainException('KSLP_ENTITLEMENT_POLICY_NOT_CONFIGURED');
        }

        return [$features, $limits];
    }
}
