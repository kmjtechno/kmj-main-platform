<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\AiProviders\ModelFabricDeviceCredential;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * Machine-to-machine credential-only exchange. No source upload, model call,
 * generic inference credential or caller-selected tenant/project is accepted.
 */
final class ModelFabricDeviceCredentialController extends Controller
{
    public function exchange(Request $request, ModelFabricDeviceCredential $issuer): JsonResponse
    {
        if (config('codebridge.modelfabric_device_exchange_enabled') !== true
            || config('codebridge.modelfabric_device_credential_enabled') !== true
            || config('codebridge.enabled') !== true) {
            return $this->denied(503);
        }

        // Only the audited first-party HTTPS origin. Never trust a
        // caller-provided forwarding header or accept credentials in URLs.
        if ($request->getSchemeAndHttpHost() !== 'https://kmjtechno.com'
            || $request->getQueryString() !== null || $request->getContent() !== ''
            || $request->headers->has('Origin')) {
            return $this->denied(400);
        }
        $credential = $request->bearerToken();
        $digest = $request->header('X-ModelFabric-Scope-Digest');
        if (! is_string($credential) || strlen($credential) < 32 || strlen($credential) > 4096
            || ! is_string($digest) || preg_match('/\A[a-f0-9]{64}\z/D', $digest) !== 1) {
            return $this->denied(401);
        }

        try {
            $issued = $issuer->issue($credential, $digest);
        } catch (Throwable) {
            // Do not echo a database exception, request headers or arguments.
            // The client must reconcile expiry rather than blindly retry.
            return $this->denied(503);
        }
        if ($issued === null) {
            return $this->denied(401);
        }

        return response()->json([
            'scope' => 'device-bound-provisioning',
            'token' => $issued['token'],
            'expires_at_epoch' => $issued['expires_at_epoch'],
            'scope_digest' => $issued['scope_digest'],
            'inference_authorized' => false,
        ], 201)->header('Cache-Control', 'no-store, private');
    }

    private function denied(int $status): JsonResponse
    {
        return response()->json(['error' => 'MODELFABRIC_DEVICE_EXCHANGE_UNAVAILABLE'], $status)
            ->header('Cache-Control', 'no-store, private');
    }
}
