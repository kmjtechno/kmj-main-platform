<?php

declare(strict_types=1);

namespace App\Services\AiProviders;

use App\Models\User;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use KMJ\MainPlatform\Organizations\Services\OrganizationDirectory;

/**
 * Internal durable owner consent only. Not an inference authorization endpoint.
 * The digest represents an independently reviewed exact source policy; a future
 * issuer and dispatcher must enforce that policy rather than trust a client claim.
 */
final class ModelFabricDeviceConsent
{
    public function __construct(
        private readonly ModelFabricDeviceIdentity $identity,
        private readonly OrganizationDirectory $organizations,
    ) {}

    public function approve(User $owner, string $tenant, string $device, string $project, string $scopeDigest, int $days, bool $confirmed): string
    {
        if (! $confirmed || ! $owner->hasVerifiedEmail() || ! $this->organizations->userCanManage((int) $owner->id, $tenant)
            || ! $this->validDigest($scopeDigest) || $days < 1 || $days > 90) {
            throw new DomainException('MODELFABRIC_CONSENT_DENIED');
        }

        return DB::transaction(function () use ($owner, $tenant, $device, $project, $scopeDigest, $days): string {
            $activation = $this->identity->activation($tenant, $device, $project);
            if ($activation === null || ! DB::table('kslp_activations')->where('id', $activation)->lockForUpdate()->first()
                || $activation !== $this->identity->activation($tenant, $device, $project)) {
                throw new DomainException('MODELFABRIC_DEVICE_NOT_VERIFIED');
            }

            if (DB::table('ai_model_device_consents')->where('activation_id', $activation)
                ->whereNull('revoked_at')->where('expires_at', '>', now())->exists()) {
                throw new DomainException('MODELFABRIC_CONSENT_ALREADY_ACTIVE');
            }

            $id = (string) Str::uuid();
            DB::table('ai_model_device_consents')->insert([
                'id' => $id,
                'tenant_id' => $tenant,
                'activation_id' => $activation,
                'device_id' => $device,
                'project_id' => $project,
                'source_scope_sha256' => $scopeDigest,
                'approved_by' => (int) $owner->id,
                'expires_at' => now()->addDays($days),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $id;
        }, 3);
    }

    public function matches(string $credential, string $tenant, string $device, string $project, string $scopeDigest): bool
    {
        return $this->binding($credential, $tenant, $device, $project, $scopeDigest) !== null;
    }

    /**
     * Internal credential-bound identity, not an inference authorization.
     *
     * @return array{consent_id: string, activation_id: string, approved_by: int, expires_at_epoch: int}|null
     */
    public function binding(string $credential, string $tenant, string $device, string $project, string $scopeDigest): ?array
    {
        if (! $this->validDigest($scopeDigest)) {
            return null;
        }
        $activation = $this->identity->activation($tenant, $device, $project, $credential);
        if ($activation === null) {
            return null;
        }

        $rows = DB::table('ai_model_device_consents')
            ->where('activation_id', $activation)
            ->where('tenant_id', $tenant)
            ->where('device_id', $device)
            ->where('project_id', $project)
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->limit(2)
            ->get(['id', 'source_scope_sha256', 'approved_by', 'expires_at']);

        if ($rows->count() !== 1 || ! hash_equals((string) $rows[0]->source_scope_sha256, $scopeDigest)) {
            return null;
        }

        // A persisted consent is not a perpetual authorization after the
        // approver is deleted, loses verified email or loses tenant authority.
        $row = $rows[0];
        $approver = User::query()->find((int) $row->approved_by);
        if ($approver === null || ! $approver->hasVerifiedEmail()
            || ! $this->organizations->userCanManage((int) $approver->id, $tenant)
            || $activation !== $this->identity->activation($tenant, $device, $project, $credential)) {
            return null;
        }

        $expires = Carbon::parse($row->expires_at)->getTimestamp();
        if ($expires <= time()) {
            return null;
        }

        return [
            'consent_id' => (string) $row->id,
            'activation_id' => $activation,
            'approved_by' => (int) $row->approved_by,
            'expires_at_epoch' => $expires,
        ];
    }

    public function revoke(User $owner, string $tenant, string $id): void
    {
        if (! $owner->hasVerifiedEmail() || ! $this->organizations->userCanManage((int) $owner->id, $tenant)) {
            throw new DomainException('MODELFABRIC_CONSENT_DENIED');
        }

        DB::table('ai_model_device_consents')->where('tenant_id', $tenant)->where('id', $id)
            ->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);
    }

    private function validDigest(string $digest): bool
    {
        return preg_match('/\A[a-f0-9]{64}\z/D', $digest) === 1;
    }
}
