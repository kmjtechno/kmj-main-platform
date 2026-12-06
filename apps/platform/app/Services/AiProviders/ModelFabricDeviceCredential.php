<?php

declare(strict_types=1);

namespace App\Services\AiProviders;

use App\Models\AiModelToken;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Internal provisioning boundary for one explicitly enrolled device/scope.
 *
 * The distinct prefix is intentionally rejected by the existing general
 * ModelFabric bearer middleware. A future reviewed device dispatcher must
 * use verify() with the original protected device credential on every call.
 * This class does not contact a provider or authorize inference.
 */
final class ModelFabricDeviceCredential
{
    public const PREFIX = 'kmjmd_';

    private const TTL_SECONDS = 120;

    public function __construct(private readonly ModelFabricDeviceConsent $consents) {}

    /**
     * Returns a plaintext credential once, only to the trusted internal caller.
     * Never log the result, put it in a URL or expose it in a dashboard.
     *
     * @return array{token: string, expires_at_epoch: int, scope_digest: string}|null
     */
    public function issue(#[\SensitiveParameter] string $credential, ?string $expectedScope = null): ?array
    {
        $scope = $this->scope();
        if ($scope === null || ($expectedScope !== null && ! hash_equals($scope['digest'], $expectedScope))) {
            return null;
        }
        $binding = $this->consent($scope, $credential);
        if ($binding === null) {
            return null;
        }

        return DB::transaction(function () use ($scope, $binding, $credential): ?array {
            $locked = DB::table('ai_model_device_consents')->where('id', $binding['consent_id'])->lockForUpdate()->first();
            if ($locked === null || $scope !== $this->scope() || $binding !== $this->consent($scope, $credential)) {
                return null;
            }

            // At most one usable issued credential per consent. Do not silently
            // revoke or rotate an existing session after an uncertain response.
            if (DB::table('ai_model_device_token_bindings as b')
                ->join('ai_model_tokens as t', 't.id', '=', 'b.token_id')
                ->where('b.consent_id', $binding['consent_id'])
                ->whereNull('t.revoked_at')
                ->where('t.expires_at', '>', now())->exists()) {
                return null;
            }
            $expires = min(time() + self::TTL_SECONDS, $binding['expires_at_epoch']);
            if ($expires <= time()) {
                return null;
            }
            $plain = self::PREFIX.Str::random(48);
            $row = AiModelToken::query()->create([
                'organization_id' => $scope['tenant'],
                'name' => 'CodeBridge scoped device credential',
                'token_hash' => AiModelToken::hash($plain),
                'token_prefix' => substr($plain, 0, 12),
                'private_source' => true,
                'created_by' => $binding['approved_by'],
                'expires_at' => Carbon::createFromTimestamp($expires, config('app.timezone')),
            ]);
            DB::table('ai_model_device_token_bindings')->insert([
                'token_id' => $row->id,
                'consent_id' => $binding['consent_id'],
                'activation_id' => $binding['activation_id'],
                'scope_sha256' => $scope['digest'],
                'credential_binding_sha256' => $this->credentialBinding($credential),
                'created_at' => now(),
            ]);

            return ['token' => $plain, 'expires_at_epoch' => $expires, 'scope_digest' => $scope['digest']];
        }, 3);
    }

    /**
     * Verify only the current credential binding; this is not a route or
     * quota admission. The device credential must still be valid and exact.
     */
    public function verify(#[\SensitiveParameter] string $credential, #[\SensitiveParameter] string $plain): ?AiModelToken
    {
        $scope = $this->scope();
        if ($scope === null || preg_match('/\Akmjmd_[A-Za-z0-9]{48}\z/D', $plain) !== 1) {
            return null;
        }
        $binding = $this->consent($scope, $credential);
        if ($binding === null) {
            return null;
        }
        $row = AiModelToken::query()->where('token_hash', AiModelToken::hash($plain))->first();
        if ($row === null || ! $row->isUsable() || ! $row->private_source
            || $row->organization_id !== $scope['tenant']
            || ! hash_equals(substr($plain, 0, 12), $row->token_prefix)
            || (int) $row->created_by !== $binding['approved_by']
            || $row->expires_at->getTimestamp() > $binding['expires_at_epoch']) {
            return null;
        }
        $stored = DB::table('ai_model_device_token_bindings')->where('token_id', $row->id)->first();
        if ($stored === null || $stored->consent_id !== $binding['consent_id']
            || $stored->activation_id !== $binding['activation_id']
            || ! hash_equals($scope['digest'], (string) $stored->scope_sha256)
            || ! hash_equals($this->credentialBinding($credential), (string) $stored->credential_binding_sha256)
            || $scope !== $this->scope() || $binding !== $this->consent($scope, $credential)) {
            return null;
        }

        $fresh = $row->fresh();

        return $fresh !== null && $fresh->isUsable() && $fresh->private_source
            && $fresh->organization_id === $scope['tenant']
            && hash_equals(AiModelToken::hash($plain), $fresh->token_hash)
            && $fresh->expires_at->getTimestamp() <= $binding['expires_at_epoch'] ? $fresh : null;
    }

    /** @return array{tenant: string, device: string, project: string, digest: string}|null */
    private function scope(): ?array
    {
        if (config('codebridge.enabled') !== true || config('codebridge.modelfabric_device_credential_enabled') !== true) {
            return null;
        }
        $tenant = config('codebridge.modelfabric_device_credential_tenant');
        $device = config('codebridge.modelfabric_device_credential_device');
        $project = config('codebridge.modelfabric_device_credential_project');
        $digest = config('codebridge.modelfabric_device_credential_scope_sha256');
        if (! is_string($tenant) || ! Str::isUuid($tenant)
            || ! is_string($device) || preg_match('/\A[A-Za-z0-9_-]{1,64}\z/D', $device) !== 1
            || ! is_string($project) || preg_match('/\A[A-Za-z0-9_-]{1,64}\z/D', $project) !== 1
            || ! is_string($digest) || preg_match('/\A[a-f0-9]{64}\z/D', $digest) !== 1) {
            return null;
        }

        return ['tenant' => $tenant, 'device' => $device, 'project' => $project, 'digest' => $digest];
    }

    /**
     * @param  array{tenant: string, device: string, project: string, digest: string}  $scope
     * @return array{consent_id: string, activation_id: string, approved_by: int, expires_at_epoch: int}|null
     */
    private function consent(array $scope, #[\SensitiveParameter] string $credential): ?array
    {
        return $this->consents->binding($credential, $scope['tenant'], $scope['device'], $scope['project'], $scope['digest']);
    }

    private function credentialBinding(#[\SensitiveParameter] string $credential): string
    {
        return hash('sha256', "kmj-modelfabric-device-credential-v1\n".$credential);
    }
}
