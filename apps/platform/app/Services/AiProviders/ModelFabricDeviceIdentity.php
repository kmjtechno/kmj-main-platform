<?php

declare(strict_types=1);

namespace App\Services\AiProviders;

use Illuminate\Support\Facades\DB;

/**
 * Read-only prerequisite for automatic ModelFabric device provisioning.
 * Pairing/execute permission is not private-source consent. This service
 * deliberately cannot issue, rotate or revoke any inference credential.
 */
final class ModelFabricDeviceIdentity
{
    public function matches(string $credential, string $tenant, string $device, string $project): bool
    {
        if (config('codebridge.enabled', false) !== true
            || strlen($credential) < 32 || strlen($credential) > 4096
            || $tenant === '' || strlen($tenant) > 64
            || preg_match('/\A[A-Za-z0-9_-]{1,64}\z/D', $device) !== 1
            || preg_match('/\A[A-Za-z0-9_-]{1,64}\z/D', $project) !== 1) {
            return false;
        }

        $rows = DB::table('codebridge_device_credentials as c')
            ->join('kslp_licenses as l', 'l.id', '=', 'c.license_id')
            ->join('codebridge_device_pairings as p', 'p.activation_id', '=', 'c.activation_id')
            ->where('c.token_hash', hash('sha256', $credential))
            ->where('c.tenant_id', $tenant)
            ->where('c.device_id', $device)
            ->whereNull('c.revoked_at')
            ->where('c.expires_at_epoch', '>', time())
            ->where('l.customer_id', $tenant)
            ->where('l.product', 'KMJ_CODEBRIDGE')
            ->where('l.status', 'active')
            ->whereNull('l.revoked_at')
            ->where('l.starts_at', '<=', now())
            ->where('l.expires_at', '>', now())
            ->where('p.tenant_id', $tenant)
            ->where('p.device_id', $device)
            ->where('p.project_id', $project)
            ->whereColumn('p.license_id', 'c.license_id')
            ->where('p.status', 'consumed')
            ->whereNotNull('p.consumed_at')
            ->whereNull('p.credential_ciphertext')
            ->limit(2)
            ->get(['p.requested_permissions']);

        if ($rows->count() !== 1 || ! is_string($rows[0]->requested_permissions)) {
            return false;
        }

        try {
            $permissions = json_decode($rows[0]->requested_permissions, true, 8, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return false;
        }

        if (! is_array($permissions) || ! array_is_list($permissions)) {
            return false;
        }

        sort($permissions);

        return $permissions === ['execute', 'read', 'write'];
    }
}
