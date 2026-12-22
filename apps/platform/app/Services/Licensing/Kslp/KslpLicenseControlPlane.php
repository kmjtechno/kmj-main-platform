<?php

namespace App\Services\Licensing\Kslp;

use App\Models\User;
use App\Services\Commerce\CloudOSPaidOrderAccess;
use App\Services\Commerce\CloudOSPaidOrderTermPreparation;
use App\Services\Commerce\CloudOSProductCatalog;
use App\Services\Commerce\CommercialFulfillmentPolicy;
use App\Services\Licensing\AutonomousIdeLicenseContract;
use App\Services\Licensing\OmniDeskLicenseContract;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use KMJ\MainPlatform\Commerce\Models\CommercialOrder;
use KMJ\MainPlatform\Entitlements\Models\Entitlement;
use KMJ\MainPlatform\Entitlements\Services\EntitlementIssuer;

final class KslpLicenseControlPlane
{
    public const PLANS = ['trial', 'professional', 'business', 'enterprise', 'custom_oem'];

    /** Product identities reserved to KMJ owner; never issuable by a developer. */
    public const FIRST_PARTY_PRODUCT_IDS = [
        'KMJ_CLOUDOS',
        'KMJ_CODEBRIDGE',
        OmniDeskLicenseContract::PRODUCT_ID,
        'KMJ_CINECORE',
        'KMJ_CALIBRATION_PRO',
        AutonomousIdeLicenseContract::PRODUCT_ID,
    ];

    /**
     * Reserve the entire KMJ_ namespace against delegated vendor ownership,
     * including product IDs not released yet. The explicit list records
     * current contracts; this guard does not authorize new KMJ products.
     */
    public static function isReservedFirstPartyCode(string $product): bool
    {
        // Historical delegated rows can predate today's uppercase-only product
        // registration policy. Refuse ASCII case variants of the entire owner
        // namespace before issuance, activation, or bootstrap key validation.
        // This does not authorize any new first-party product identity.
        $canonical = strtoupper($product);

        return str_starts_with($canonical, 'KMJ_')
            || in_array($canonical, self::FIRST_PARTY_PRODUCT_IDS, true);
    }

    /**
     * @return array<array-key, mixed>
     */
    public function issue(string $customer, string $plan, string $actor, string $reason = '', string $product = 'KMJ_CLOUDOS'): array
    {
        if (! in_array($plan, self::PLANS, true)) {
            throw new DomainException('KSLP_INVALID_PLAN');
        }

        if ($product === OmniDeskLicenseContract::PRODUCT_ID) {
            return $this->issueOmniDeskForEntitlement($customer, $plan, $actor, $reason);
        }
        if ($product !== 'KMJ_CLOUDOS') {
            throw new DomainException('KSLP_UNSUPPORTED_OWNER_PRODUCT');
        }

        return DB::transaction(function () use ($customer, $plan, $actor, $reason) {
            $now = now();
            $trial = $plan === 'trial' ? hash('sha256', $customer.'|KMJ_CLOUDOS') : null;
            if ($trial && DB::table('kslp_licenses')->where('trial_subject_hash', $trial)->exists()) {
                throw new DomainException('KSLP_TRIAL_ALREADY_USED');
            }
            $id = (string) Str::uuid();
            $exp = $plan === 'trial' ? $now->copy()->addDays(30) : $now->copy()->addYear();
            DB::table('kslp_licenses')->insert(['id' => $id, 'customer_id' => $customer, 'product' => 'KMJ_CLOUDOS', 'plan' => $plan, 'status' => 'active', 'trial_subject_hash' => $trial, 'sequence' => 1, 'starts_at' => $now, 'expires_at' => $exp, 'grace_until' => $exp->copy()->addDays(7), 'created_at' => $now, 'updated_at' => $now]);
            $this->event($id, $actor, 'issued', $reason, ['plan' => $plan]);

            return $this->license($id);
        }, 3);
    }

    /**
     * Owner-console issuance is only a license record for already authorized
     * commercial access. It never creates an entitlement or confirms payment.
     *
     * @return array<array-key, mixed>
     */
    private function issueOmniDeskForEntitlement(string $customer, string $plan, string $actor, string $reason): array
    {
        $this->requireReason($reason);
        if (! Str::isUuid($customer)) {
            throw new DomainException('OMNIDESK_ORGANIZATION_REQUIRED');
        }

        return DB::transaction(function () use ($customer, $plan, $actor, $reason): array {
            $now = now();
            if (DB::table('organizations')->where('id', $customer)->lockForUpdate()->first(['id']) === null) {
                throw new DomainException('OMNIDESK_ORGANIZATION_REQUIRED');
            }
            $product = DB::table('products')->where('slug', OmniDeskLicenseContract::PRODUCT_SLUG)
                ->where('status', 'active')->whereIn('lifecycle', ['available', 'public-beta'])
                ->where('licensing_enabled', true)->first(['id']);
            if ($product === null) {
                throw new DomainException('OMNIDESK_PRODUCT_NOT_READY');
            }
            // One active owner-issued license per organization, as required by
            // the existing unambiguous native activation contract.
            $existing = DB::table('kslp_licenses')->where('customer_id', $customer)
                ->where('product', OmniDeskLicenseContract::PRODUCT_ID)
                ->where('status', 'active')->whereNull('revoked_at')
                ->where('expires_at', '>', $now)->lockForUpdate()->first(['id']);
            if ($existing !== null) {
                throw new DomainException('OMNIDESK_EXISTING_LICENSE_REVIEW_REQUIRED');
            }

            $entitlements = DB::table('entitlements')->where('organization_id', $customer)
                ->where('product_id', $product->id)->where('capability', OmniDeskLicenseContract::CAPABILITY)
                ->where('status', 'active')->where('starts_at', '<=', $now)
                ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', $now))
                ->limit(2)->lockForUpdate()->get(['id', 'ends_at']);
            if ($entitlements->count() !== 1) {
                throw new DomainException('OMNIDESK_ENTITLEMENT_INACTIVE');
            }
            $entitlement = $entitlements->first();
            $trial = $plan === 'trial' ? hash('sha256', $customer.'|'.OmniDeskLicenseContract::PRODUCT_ID) : null;
            if ($trial !== null && DB::table('kslp_licenses')->where('trial_subject_hash', $trial)->exists()) {
                throw new DomainException('KSLP_TRIAL_ALREADY_USED');
            }

            $expiry = $plan === 'trial' ? $now->copy()->addDays(30) : $now->copy()->addYear();
            if ($entitlement->ends_at !== null) {
                $entitlementExpiry = Carbon::parse($entitlement->ends_at);
                if ($entitlementExpiry->lt($expiry)) {
                    $expiry = $entitlementExpiry;
                }
            }
            $id = (string) Str::uuid();
            DB::table('kslp_licenses')->insert([
                'id' => $id,
                'customer_id' => $customer,
                'product' => OmniDeskLicenseContract::PRODUCT_ID,
                'plan' => $plan,
                'status' => 'active',
                'trial_subject_hash' => $trial,
                'sequence' => 1,
                'starts_at' => $now,
                'expires_at' => $expiry,
                'grace_until' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $this->event($id, $actor, 'omnidesk_owner_issued', trim($reason), [
                'plan' => $plan,
                'entitlement_id' => (string) $entitlement->id,
            ]);

            return $this->license($id);
        }, 3);
    }

    /**
     * Internal initial paid-order issuance. No HTTP route exposes this operation.
     * Native activation and lease signing for these records remain blocked until
     * the refund/renewal and signed activation contract is completed.
     *
     * @return array<array-key, mixed>
     */
    public function issuePreparedPaidOrder(int $actorUserId, string $orderId, string $reason): array
    {
        return DB::transaction(function () use ($actorUserId, $orderId, $reason): array {
            $order = CommercialOrder::query()->whereKey($orderId)->lockForUpdate()->first();
            $prepared = DB::table('cloudos_paid_order_terms')->where('order_id', $orderId)->first();
            if ($order === null || $prepared === null) {
                throw new DomainException('CLOUDOS_PAID_TERM_PREPARATION_REQUIRED');
            }

            $term = (array) app(CloudOSPaidOrderTermPreparation::class)->prepare($actorUserId, $orderId, $reason, $prepared->previous_order_id, $prepared->transition);
            $organizationId = (string) $term['organization_id'];
            $productId = (string) $term['product_id'];
            $start = CarbonImmutable::parse($term['starts_at'], 'UTC')->utc();
            $end = CarbonImmutable::parse($term['expires_at'], 'UTC')->utc();
            if ($start->gt(now())) {
                throw new DomainException('CLOUDOS_PAID_TERM_NOT_STARTED');
            }
            $policy = app(CommercialFulfillmentPolicy::class)->forProduct($productId);
            if ($policy === null || $policy->getAttribute('capability') !== CloudOSProductCatalog::CAPABILITY) {
                throw new DomainException('CLOUDOS_PAID_PRODUCT_POLICY_REQUIRED');
            }

            $key = 'commercial-order:'.$orderId;
            $existing = DB::table('kslp_licenses')->where('commercial_order_id', $orderId)->lockForUpdate()->first();
            if ($existing !== null || $term['entitlement_id'] !== null) {
                $entitlement = Entitlement::query()->whereKey($term['entitlement_id'])->first();
                if ($existing === null || $entitlement === null
                    || $existing->customer_id !== $organizationId
                    || $existing->product !== 'KMJ_CLOUDOS'
                    || $existing->issuer_organization_id !== null
                    || $existing->plan !== $term['plan']
                    || $existing->status !== 'active'
                    || $existing->revoked_at !== null
                    || $existing->grace_until !== null
                    || CarbonImmutable::parse($existing->starts_at, 'UTC')->getTimestamp() !== $start->getTimestamp()
                    || CarbonImmutable::parse($existing->expires_at, 'UTC')->getTimestamp() !== $end->getTimestamp()
                    || $entitlement->getAttribute('organization_id') !== $organizationId
                    || $entitlement->getAttribute('product_id') !== $productId
                    || $entitlement->getAttribute('policy_id') !== $policy->getKey()
                    || $entitlement->getAttribute('capability') !== CloudOSProductCatalog::CAPABILITY
                    || $entitlement->getAttribute('idempotency_key') !== $key
                    || $entitlement->getAttribute('status') !== 'active'
                    || $entitlement->getAttribute('starts_at')?->getTimestamp() !== $start->getTimestamp()
                    || $entitlement->getAttribute('ends_at')?->getTimestamp() !== $end->getTimestamp()) {
                    throw new DomainException('CLOUDOS_PAID_GRANT_LINK_CONFLICT');
                }

                app(CloudOSPaidOrderAccess::class)->assertEligible($orderId, $organizationId, (string) $existing->id);

                return (array) $existing;
            }

            // First-term issuance never converts existing trials, licenses or
            // unrelated access. Those require an explicit upgrade/renewal flow.
            if (Entitlement::query()->where('idempotency_key', $key)->exists()
                || Entitlement::query()->where('organization_id', $organizationId)
                    ->where('product_id', $productId)->where('status', 'active')
                    ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))
                    ->exists()
                || DB::table('kslp_licenses')->where('product', 'KMJ_CLOUDOS')
                    ->whereNull('issuer_organization_id')
                    ->whereIn('customer_id', [$organizationId, (string) $order->getAttribute('requester_user_id')])
                    ->where('status', 'active')->whereNull('revoked_at')
                    ->where('expires_at', '>', now())->exists()) {
                throw new DomainException('CLOUDOS_PAID_EXISTING_ACCESS_REVIEW_REQUIRED');
            }

            $entitlement = app(EntitlementIssuer::class)->issueForTerm($organizationId, $policy, $key, $start, $end);
            $id = (string) Str::uuid();
            $now = now();
            DB::table('kslp_licenses')->insert([
                'id' => $id,
                'customer_id' => $organizationId,
                'product' => 'KMJ_CLOUDOS',
                'plan' => $term['plan'],
                'status' => 'active',
                'commercial_order_id' => $orderId,
                'sequence' => 1,
                'starts_at' => $start->format('Y-m-d H:i:s'),
                'expires_at' => $end->format('Y-m-d H:i:s'),
                'grace_until' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            DB::table('cloudos_paid_order_terms')->where('order_id', $orderId)->update([
                'entitlement_id' => $entitlement->getKey(),
            ]);
            $this->event($id, (string) $actorUserId, 'paid_order_issued', trim($reason), [
                'previous_order_id' => $term['previous_order_id'],
                'transition' => $term['transition'],
                'order_id' => $orderId,
                'entitlement_id' => $entitlement->getKey(),
                'plan' => $term['plan'],
                'period' => $term['period'],
            ]);

            app(CloudOSPaidOrderAccess::class)->assertEligible($orderId, $organizationId, $id);

            return $this->license($id);
        }, 3);
    }

    /**
     * @return array<array-key, mixed>
     */
    public function issueDelegated(string $issuerOrganizationId, string $customer, string $product, string $plan, string $actor, string $reason = ''): array
    {
        // Historical delegated product rows must never mint official KMJ
        // product identities, even if they predate registration policy.
        if (self::isReservedFirstPartyCode($product)) {
            throw new DomainException('KSLP_RESERVED_PRODUCT_CODE');
        }
        if (! in_array($plan, self::PLANS, true)) {
            throw new DomainException('KSLP_INVALID_PLAN');
        }
        $authority = app(KslpIssuerSubscriptionAuthority::class);
        $authority->authorizeIssue($issuerOrganizationId, $product);

        return DB::transaction(function () use ($issuerOrganizationId, $customer, $product, $plan, $actor, $reason) {
            $sub = DB::table('kslp_issuer_subscriptions')
                ->where('organization_id', $issuerOrganizationId)
                ->lockForUpdate()
                ->first();
            if ($sub === null || $sub->status !== 'active') {
                throw new DomainException('KSLP_ISSUER_SUBSCRIPTION_REQUIRED');
            }
            if ($sub->current_period_end !== null && now()->gte($sub->current_period_end)) {
                throw new DomainException('KSLP_ISSUER_SUBSCRIPTION_EXPIRED');
            }
            // Recheck product authority *after* locking issuer subscription.
            // A previous authorizeIssue() lookup is not a transaction lock.
            $approvedProduct = DB::table('kslp_licensed_products')
                ->where('organization_id', $issuerOrganizationId)
                ->where('product_code', $product)
                ->where('status', 'active')
                ->exists();
            if (! $approvedProduct) {
                throw new DomainException('KSLP_ISSUER_PRODUCT_NOT_AUTHORIZED');
            }

            $used = DB::table('kslp_licenses')
                ->where('issuer_organization_id', $issuerOrganizationId)
                ->where('created_at', '>=', now()->startOfMonth())
                ->count();
            if ($used >= (int) $sub->monthly_issue_limit) {
                throw new DomainException('KSLP_ISSUER_MONTHLY_LIMIT');
            }

            $now = now();
            $trial = $plan === 'trial' ? hash('sha256', $issuerOrganizationId.'|'.$customer.'|'.$product) : null;
            if ($trial && DB::table('kslp_licenses')->where('trial_subject_hash', $trial)->exists()) {
                throw new DomainException('KSLP_TRIAL_ALREADY_USED');
            }$id = (string) Str::uuid();
            $exp = $plan === 'trial' ? $now->copy()->addDays(30) : $now->copy()->addYear();
            DB::table('kslp_licenses')->insert(['id' => $id, 'customer_id' => $customer, 'issuer_organization_id' => $issuerOrganizationId, 'product' => $product, 'plan' => $plan, 'status' => 'active', 'trial_subject_hash' => $trial, 'sequence' => 1, 'starts_at' => $now, 'expires_at' => $exp, 'grace_until' => $exp->copy()->addDays(7), 'created_at' => $now, 'updated_at' => $now]);
            $this->event($id, $actor, 'delegated_issued', $reason, ['issuer_organization_id' => $issuerOrganizationId, 'product' => $product]);

            return $this->license($id);
        }, 3);
    }

    /**
     * Internal authenticated paid-order device binding. No public route or
     * lease signer is enabled here. Every retry requires fresh possession
     * proof, and the order lock remains held until the binding commits.
     *
     * @return array<array-key, mixed>
     */
    public function activatePreparedPaidOrder(
        User $actor,
        string $orderId,
        string $organizationId,
        string $licenseId,
        string $serverIdentity,
        string $machineHash,
        string $idempotencyKey,
        string $challengeId,
        string $nonce,
        string $proof,
    ): array {
        if (! Str::isUuid($orderId) || ! Str::isUuid($organizationId)
            || ! Str::isUuid($licenseId) || ! Str::isUuid($challengeId)
            || preg_match('/\\A[a-f0-9]{64}\\z/D', $machineHash) !== 1
            || preg_match('/\\A[A-Za-z0-9._:-]{8,128}\\z/D', $idempotencyKey) !== 1) {
            throw new DomainException('KSLP_PAID_ORDER_ACTIVATION_DENIED');
        }

        return DB::transaction(function () use ($actor, $orderId, $organizationId, $licenseId, $serverIdentity, $machineHash, $idempotencyKey, $challengeId, $nonce, $proof): array {
            $order = CommercialOrder::query()->whereKey($orderId)->where('organization_id', $organizationId)
                ->lockForUpdate()->first();
            if ($order === null) {
                throw new DomainException('KSLP_PAID_ORDER_ACTIVATION_DENIED');
            }
            $member = DB::table('organization_memberships')->where('organization_id', $organizationId)
                ->where('user_id', $actor->getKey())->lockForUpdate()->first();
            $currentActor = User::query()->find($actor->getKey());
            if (! $currentActor instanceof User || ! $currentActor->hasVerifiedEmail()
                || $member === null || ! in_array($member->role, ['owner', 'admin'], true)) {
                throw new DomainException('KSLP_PAID_ORDER_ACTIVATION_DENIED');
            }

            app(CloudOSPaidOrderAccess::class)->assertEligible($orderId, $organizationId, $licenseId);
            $existing = DB::table('kslp_activations')->where('idempotency_key', $idempotencyKey)->first();
            if ($existing !== null) {
                KslpActivationReplayGuard::requireMatch((array) $existing, $licenseId, $serverIdentity, $machineHash);
            }
            $active = DB::table('kslp_activations')->where('license_id', $licenseId)
                ->whereNull('deactivated_at')->limit(2)->get();
            if ($active->count() > 1) {
                throw new DomainException('KSLP_ACTIVATION_CONFLICT');
            }
            $binding = $active->first();
            if ($binding !== null) {
                KslpActivationReplayGuard::requireMatch((array) $binding, $licenseId, $serverIdentity, $machineHash);
            }

            app(KslpActivationProof::class)->consume($challengeId, $licenseId, $serverIdentity, $nonce, $proof);
            if ($existing !== null || $binding !== null) {
                return (array) ($existing ?? $binding);
            }

            $id = (string) Str::uuid();
            $now = now();
            DB::table('kslp_activations')->insert([
                'id' => $id,
                'license_id' => $licenseId,
                'server_identity' => $serverIdentity,
                'machine_identity_hash' => $machineHash,
                'idempotency_key' => $idempotencyKey,
                'activated_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $this->event($licenseId, 'customer:'.$currentActor->getKey(), 'paid_order_device_bound', null, [
                'order_id' => $orderId,
                'activation_id' => $id,
            ]);

            return (array) DB::table('kslp_activations')->where('id', $id)->firstOrFail();
        }, 3);
    }

    /**
     * @return array<array-key, mixed>
     */
    public function activate(string $licenseId, string $serverIdentity, string $machineHash, string $idempotencyKey, string $actor, string $challengeId, string $nonce, string $proof): array
    {
        $existing = DB::table('kslp_activations')->where('idempotency_key', $idempotencyKey)->first();
        if ($existing) {
            return $this->matchingActivation($existing, $licenseId, $serverIdentity, $machineHash);
        }

        // Proof consumption and activation must commit atomically: failed
        // ownership/seat checks should not burn a valid pairing challenge.
        return DB::transaction(function () use ($licenseId, $serverIdentity, $machineHash, $idempotencyKey, $actor, $challengeId, $nonce, $proof) {
            $existing = DB::table('kslp_activations')->where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                return $this->matchingActivation($existing, $licenseId, $serverIdentity, $machineHash);
            }
            $lic = DB::table('kslp_licenses')->where('id', $licenseId)->lockForUpdate()->first();
            if (! $lic) {
                throw new DomainException('KSLP_LICENSE_NOT_FOUND');
            }
            if ($lic->revoked_at !== null) {
                throw new DomainException('KSLP_REVOKED');
            }
            if ($lic->status !== 'active') {
                throw new DomainException('KSLP_ACTIVATION_CONFLICT');
            }
            if (now()->lt($lic->starts_at) || now()->gte($lic->expires_at)) {
                throw new DomainException('KSLP_EXPIRED');
            }

            // A known license ID and valid device proof cannot bypass an
            // issuer application's emergency pause or expired subscription.
            // Locking the issuer serializes this with product pause/resume.
            $this->assertDelegatedProductActive($lic, true);
            app(KslpActivationProof::class)->consume($challengeId, $licenseId, $serverIdentity, $nonce, $proof);

            $active = DB::table('kslp_activations')->where('license_id', $licenseId)->whereNull('deactivated_at')->first();
            if ($active) {
                KslpActivationReplayGuard::requireMatch((array) $active, $licenseId, $serverIdentity, $machineHash);

                return (array) $active;
            }$id = (string) Str::uuid();
            $now = now();
            DB::table('kslp_activations')->insert(['id' => $id, 'license_id' => $licenseId, 'server_identity' => $serverIdentity, 'machine_identity_hash' => $machineHash, 'idempotency_key' => $idempotencyKey, 'activated_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
            $this->event($licenseId, $actor, 'activated', null, ['activation_id' => $id]);

            return (array) DB::table('kslp_activations')->where('id', $id)->first();
        }, 3);
    }

    /**
     * Match idempotency retries to the original license and device, and deny
     * replay after transfer or revocation.
     *
     * @return array<array-key, mixed>
     */
    private function matchingActivation(object $activation, string $licenseId, string $serverIdentity, string $machineHash): array
    {
        $record = (array) $activation;
        KslpActivationReplayGuard::requireMatch($record, $licenseId, $serverIdentity, $machineHash);

        $license = DB::table('kslp_licenses')
            ->where('id', $licenseId)
            ->first(['revoked_at', 'status', 'starts_at', 'expires_at', 'issuer_organization_id', 'product', 'commercial_order_id']);
        if ($license === null) {
            throw new DomainException('KSLP_LICENSE_NOT_FOUND');
        }
        if ($license->revoked_at !== null) {
            throw new DomainException('KSLP_REVOKED');
        }
        if ($license->status !== 'active') {
            throw new DomainException('KSLP_ACTIVATION_CONFLICT');
        }
        if (now()->lt($license->starts_at) || now()->gte($license->expires_at)) {
            throw new DomainException('KSLP_EXPIRED');
        }

        // Idempotent activation replay must obey current issuer/product
        // policy even when the previous device binding was once valid.
        $this->assertDelegatedProductActive($license, false);

        return (array) $activation;
    }

    /**
     * @return array<array-key, mixed>
     */
    public function changePlan(string $id, string $plan, string $actor, string $reason): array
    {
        if (! in_array($plan, self::PLANS, true) || $plan === 'trial') {
            throw new DomainException('KSLP_INVALID_PLAN');
        }

        return $this->mutate($id, $actor, 'plan_changed', $reason, function ($q) use ($plan) {
            $q->update(['plan' => $plan, 'sequence' => DB::raw('sequence+1'), 'updated_at' => now()]);
        });
    }

    /**
     * @return array<array-key, mixed>
     */
    public function renew(string $id, Carbon $expires, string $actor, string $reason): array
    {
        return $this->mutate($id, $actor, 'renewed', $reason, function ($q) use ($expires) {
            $q->update(['expires_at' => $expires, 'grace_until' => $expires->copy()->addDays(7), 'status' => 'active', 'sequence' => DB::raw('sequence+1'), 'updated_at' => now()]);
        });
    }

    /**
     * @return array<array-key, mixed>
     */
    public function revoke(string $id, string $actor, string $reason): array
    {
        return $this->mutate($id, $actor, 'revoked', $reason, fn ($q) => $q->update(['status' => 'revoked', 'revoked_at' => now(), 'sequence' => DB::raw('sequence+1'), 'updated_at' => now()]));
    }

    /**
     * @return array<array-key, mixed>
     */
    public function reactivate(string $id, string $actor, string $reason): array
    {
        return $this->mutate($id, $actor, 'reactivated', $reason, fn ($q) => $q->update(['status' => 'active', 'revoked_at' => null, 'sequence' => DB::raw('sequence+1'), 'updated_at' => now()]));
    }

    /**
     * @return array<array-key, mixed>
     */
    public function transfer(string $id, string $server, string $machine, string $key, string $actor, string $reason, string $challengeId, string $nonce, string $proof): array
    {
        $this->requireReason($reason);

        return DB::transaction(function () use ($id, $server, $machine, $key, $actor, $reason, $challengeId, $nonce, $proof) {
            // Serialize transfers against ordinary activations of this license.
            $license = DB::table('kslp_licenses')->where('id', $id)->lockForUpdate()->first();
            if ($license === null) {
                throw new DomainException('KSLP_LICENSE_NOT_FOUND');
            }
            if ($license->revoked_at !== null) {
                throw new DomainException('KSLP_REVOKED');
            }

            // An exact retry is successful without disabling the newly
            // activated device or recording a second transfer event.
            $existing = DB::table('kslp_activations')->where('idempotency_key', $key)->first();
            if ($existing !== null) {
                return $this->matchingActivation($existing, $id, $server, $machine);
            }

            DB::table('kslp_activations')->where('license_id', $id)->whereNull('deactivated_at')->update(['deactivated_at' => now(), 'updated_at' => now()]);
            // Persist only a digest, never the raw idempotency token. A customer
            // retry must prove it belongs to this transfer, not to an ordinary
            // activation with the same request key.
            $this->event($id, $actor, 'transferred', $reason, [
                'transfer_request_sha256' => hash('sha256', $key),
            ]);

            return $this->activate($id, $server, $machine, $key, $actor, $challengeId, $nonce, $proof);
        }, 3);
    }

    public function state(string $id, ?CarbonInterface $at = null): string
    {
        $l = $this->license($id);
        $at ??= now();
        if ($l['revoked_at']) {
            return 'REVOKED';
        }if ($at->lte(Carbon::parse($l['expires_at']))) {
            return $at->gte(Carbon::parse($l['expires_at'])->subDays(7)) ? 'RENEWAL_DUE' : 'ACTIVE';
        }if ($l['grace_until'] && $at->lte(Carbon::parse($l['grace_until']))) {
            return 'GRACE';
        }

        return 'RESTRICTED';
    }

    /**
     * Internal paid lease operation for an authenticated tenant and an already
     * bound device. Fresh possession proof is required on every issuance.
     * No route or production signer provisioning is provided by this method.
     */
    public function leasePreparedPaidOrder(
        User $actor,
        string $orderId,
        string $organizationId,
        string $licenseId,
        string $activationId,
        string $challengeId,
        string $nonce,
        string $proof,
        KslpSigner $signer,
    ): string {
        if (! Str::isUuid($orderId) || ! Str::isUuid($organizationId)
            || ! Str::isUuid($licenseId) || ! Str::isUuid($activationId) || ! Str::isUuid($challengeId)) {
            throw new DomainException('KSLP_PAID_ORDER_ACTIVATION_DENIED');
        }

        return DB::transaction(function () use ($actor, $orderId, $organizationId, $licenseId, $activationId, $challengeId, $nonce, $proof, $signer): string {
            $order = CommercialOrder::query()->whereKey($orderId)->where('organization_id', $organizationId)
                ->lockForUpdate()->first();
            if ($order === null) {
                throw new DomainException('KSLP_PAID_ORDER_ACTIVATION_DENIED');
            }
            $member = DB::table('organization_memberships')->where('organization_id', $organizationId)
                ->where('user_id', $actor->getKey())->lockForUpdate()->first();
            $currentActor = User::query()->find($actor->getKey());
            if (! $currentActor instanceof User || ! $currentActor->hasVerifiedEmail()
                || $member === null || ! in_array($member->role, ['owner', 'admin'], true)) {
                throw new DomainException('KSLP_PAID_ORDER_ACTIVATION_DENIED');
            }

            app(CloudOSPaidOrderAccess::class)->assertEligible($orderId, $organizationId, $licenseId);
            $license = DB::table('kslp_licenses')->where('id', $licenseId)->firstOrFail();
            $active = DB::table('kslp_activations')->where('license_id', $licenseId)
                ->whereNull('deactivated_at')->lockForUpdate()->limit(2)->get();
            $activation = $active->first();
            if ($active->count() !== 1 || $activation === null || $activation->id !== $activationId
                || (int) $license->sequence < 1) {
                throw new DomainException('KSLP_ACTIVATION_CONFLICT');
            }
            app(KslpActivationProof::class)->consume($challengeId, $licenseId, (string) $activation->server_identity, $nonce, $proof);

            // Existing CloudOS discovery uses unscoped license-purpose keys.
            // Retiring keys remain verification-only; hold the key lock while
            // signing so a concurrent key revocation cannot race issuance.
            $kid = $signer->kid();
            $key = DB::table('kslp_signing_keys')->where('kid', $kid)
                ->where('purpose', 'license')->whereNull('product_id')
                ->where('status', 'active')->whereNull('revoked_at')
                ->where('not_before', '<=', now())
                ->where(fn ($q) => $q->whereNull('not_after')->orWhere('not_after', '>', now()))
                ->lockForUpdate()->first();
            if ($key === null) {
                throw new DomainException('KSLP_PAID_SIGNING_KEY_NOT_ACTIVE');
            }
            $public = app(KslpKeyRegistry::class)->publicKey($kid, 'license');
            if ($public === '') {
                throw new DomainException('KSLP_PAID_SIGNING_KEY_NOT_ACTIVE');
            }
            [$features, $limits] = app(KslpEntitlementResolver::class)->resolve((array) $license);
            $issuedAt = now()->getTimestamp();
            // Short provisional offline ceiling; no commercial grace. A
            // cached token cannot be remotely erased, so do not claim instant
            // offline revocation. Neither term nor key expiry may be exceeded.
            $expiresAt = min($issuedAt + 300, CarbonImmutable::parse($license->expires_at, 'UTC')->getTimestamp());
            if ($key->not_after !== null) {
                $expiresAt = min($expiresAt, CarbonImmutable::parse($key->not_after, 'UTC')->getTimestamp());
            }
            if ($expiresAt <= $issuedAt) {
                throw new DomainException('KSLP_LICENSE_NOT_LEASABLE');
            }
            $claims = [
                'protocol_version' => 'KSLP-v1',
                'license_id' => $licenseId,
                'customer_id' => $organizationId,
                'product' => 'KMJ_CLOUDOS',
                'plan' => $license->plan,
                'server_identity' => $activation->server_identity,
                'activation_id' => $activationId,
                'features' => $features,
                'limits' => $limits,
                'iat' => $issuedAt,
                'nbf' => $issuedAt - 5,
                'exp' => $expiresAt,
                'sequence' => (int) $license->sequence,
                'nonce' => Str::random(32),
                'kid' => $kid,
                'jti' => (string) Str::uuid(),
                'aud' => 'kmj-cloudos',
                'grace_until' => null,
            ];

            return KslpCodec::encode($claims, $kid, static function (string $message) use ($signer, $public): string {
                $signature = $signer->sign($message);
                if (strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES
                    || ! sodium_crypto_sign_verify_detached($signature, $message, $public)) {
                    throw new DomainException('KSLP_PAID_SIGNER_KEY_MISMATCH');
                }

                return $signature;
            });
        });
    }

    public function lease(string $id, string $activationId, KslpSigner $signer, ?CarbonInterface $now = null): string
    {
        $now ??= now();
        $l = $this->license($id);
        // This issuer deliberately signs CloudOS-audience leases only.
        // Other products (including OmniDesk) require their own versioned
        // signer and audience; never sign them with this CloudOS envelope.
        if (($l['product'] ?? null) !== 'KMJ_CLOUDOS') {
            throw new DomainException('KSLP_WRONG_PRODUCT');
        }
        $this->assertDelegatedProductActive((object) $l, false);
        // Calendar state does not include license status or its start boundary.
        if ($l['status'] !== 'active' || $now->lt(Carbon::parse($l['starts_at']))) {
            throw new DomainException('KSLP_LICENSE_NOT_LEASABLE');
        }
        $state = $this->state($id, $now);
        if (in_array($state, ['REVOKED', 'RESTRICTED'], true)) {
            throw new DomainException('KSLP_LICENSE_NOT_LEASABLE');
        }$a = (array) DB::table('kslp_activations')->where('id', $activationId)->where('license_id', $id)->whereNull('deactivated_at')->first();
        if (! $a) {
            throw new DomainException('KSLP_ACTIVATION_CONFLICT');
        }[$features,$limits] = app(KslpEntitlementResolver::class)->resolve($l);
        $claims = ['protocol_version' => 'KSLP-v1', 'license_id' => $id, 'customer_id' => $l['customer_id'], 'product' => $l['product'], 'plan' => $l['plan'], 'server_identity' => $a['server_identity'], 'activation_id' => $activationId, 'features' => $features, 'limits' => $limits, 'iat' => $now->getTimestamp(), 'nbf' => $now->getTimestamp() - 5, 'exp' => min($now->copy()->addHours(24)->getTimestamp(), Carbon::parse($l['grace_until'] ?? $l['expires_at'])->timestamp), 'sequence' => (int) $l['sequence'], 'nonce' => Str::random(32), 'kid' => $signer->kid(), 'jti' => (string) Str::uuid(), 'aud' => 'kmj-cloudos', 'grace_until' => $l['grace_until'] ? Carbon::parse($l['grace_until'])->timestamp : null];

        return KslpCodec::encode($claims, $signer->kid(), fn ($m) => $signer->sign($m));
    }

    /**
     * A delegated license carries an immutable issuer and product binding.
     * CloudOS first-party licenses have no issuer_organization_id and retain
     * their existing commercial policy. This is a server-side authorization
     * check, never a client-declared flag.
     */
    private function assertDelegatedProductActive(object $license, bool $lockIssuer): void
    {
        // Order-linked native leases must not be issued through the
        // historical calendar-only path before their lifecycle is complete.
        if (($license->commercial_order_id ?? null) !== null) {
            throw new DomainException('KSLP_PAID_ORDER_ACTIVATION_NOT_ENABLED');
        }

        $issuerOrganizationId = $license->issuer_organization_id ?? null;
        if ($issuerOrganizationId === null) {
            return;
        }
        // A historical vendor row cannot convert a KMJ-owned product into
        // a developer entitlement, signed CloudOS lease or activation.
        if (self::isReservedFirstPartyCode((string) ($license->product ?? ''))) {
            throw new DomainException('KSLP_RESERVED_PRODUCT_CODE');
        }

        $query = DB::table('kslp_issuer_subscriptions')
            ->where('organization_id', $issuerOrganizationId);
        if ($lockIssuer) {
            $query->lockForUpdate();
        }
        $issuer = $query->first();

        if ($issuer === null
            || $issuer->status !== 'active'
            || ($issuer->current_period_end !== null
                && now()->gte($issuer->current_period_end))) {
            throw new DomainException('KSLP_ISSUER_PRODUCT_NOT_AUTHORIZED');
        }

        $licenseData = (array) $license;
        $product = $licenseData['product'] ?? null;
        if (! is_string($product) || $product === '') {
            throw new DomainException('KSLP_ISSUER_PRODUCT_NOT_AUTHORIZED');
        }

        $active = DB::table('kslp_licensed_products')
            ->where('organization_id', $issuerOrganizationId)
            ->where('product_code', $product)
            ->where('status', 'active')
            ->exists();

        if (! $active) {
            throw new DomainException('KSLP_ISSUER_PRODUCT_NOT_AUTHORIZED');
        }
    }

    /**
     * @return array<array-key, mixed>
     */
    private function mutate(string $id, string $actor, string $action, string $reason, callable $fn): array
    {
        $this->requireReason($reason);

        return DB::transaction(function () use ($id, $actor, $action, $reason, $fn) {
            $q = DB::table('kslp_licenses')->where('id', $id);
            $license = $q->lockForUpdate()->first();
            if ($license === null) {
                throw new DomainException('KSLP_LICENSE_NOT_FOUND');
            }
            if (($license->commercial_order_id ?? null) !== null && $action !== 'revoked') {
                throw new DomainException('KSLP_PAID_ORDER_LIFECYCLE_NOT_ENABLED');
            }
            $fn($q);
            $this->event($id, $actor, $action, $reason);

            return $this->license($id);
        }, 3);
    }

    private function requireReason(string $reason): void
    {
        if (strlen(trim($reason)) < 3) {
            throw new DomainException('KSLP_REASON_REQUIRED');
        }
    }

    /**
     * @return array<array-key, mixed>
     */
    private function license(string $id): array
    {
        $x = DB::table('kslp_licenses')->where('id', $id)->first();
        if (! $x) {
            throw new DomainException('KSLP_LICENSE_NOT_FOUND');
        }

        return (array) $x;
    }

    /**
     * @param  array<array-key, mixed>  $meta
     */
    private function event(string $id, string $actor, string $action, ?string $reason, array $meta = []): void
    {
        DB::table('kslp_license_events')->insert(['license_id' => $id, 'actor_id' => $actor, 'action' => $action, 'reason' => $reason, 'correlation_id' => (string) Str::uuid(), 'metadata' => $meta ? json_encode($meta) : null, 'created_at' => now()]);
    }
}
