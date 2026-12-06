<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\AiProviders\ModelFabricDeviceNativeDispatch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

final class ModelFabricDeviceNativeDispatchController extends Controller
{
    public function complete(Request $request, ModelFabricDeviceNativeDispatch $dispatch): JsonResponse
    {
        if (config('codebridge.modelfabric_native_device_pilot_enabled') !== true
            || config('codebridge.modelfabric_device_credential_enabled') !== true
            || config('codebridge.enabled') !== true) {
            return $this->denied(503);
        }
        if ($request->getSchemeAndHttpHost() !== 'https://kmjtechno.com'
            || $request->getQueryString() !== null || $request->headers->has('Origin')
            || ! $request->isJson()) {
            return $this->denied(400);
        }
        $credential = $request->bearerToken();
        $scoped = $request->header('X-ModelFabric-Scoped-Token');
        if (! is_string($credential) || strlen($credential) < 32 || strlen($credential) > 4096
            || ! is_string($scoped) || preg_match('/\Akmjmd_[A-Za-z0-9]{48}\z/D', $scoped) !== 1) {
            return $this->denied(401);
        }

        try {
            $result = $dispatch->complete($credential, $scoped, $request->getContent());
        } catch (Throwable) {
            // No raw exception, headers, source or credentials in responses.
            return $this->denied(503);
        }

        if ($result['status'] !== 'COMPLETED') {
            return $this->denied($result['status'] === 'DENIED' ? 403 : 503);
        }

        return response()->json([
            'id' => 'chatcmpl-mf-device-'.Str::lower(Str::random(24)),
            'object' => 'chat.completion',
            'created' => time(),
            'model' => $result['model'],
            'choices' => [[
                'index' => 0,
                'message' => ['role' => 'assistant', 'content' => $result['content']],
                'finish_reason' => 'stop',
            ]],
            'modelfabric' => [
                'policy' => 'strict-free-cloud',
                'device_bound' => true,
                'exact_body_scope' => true,
                'billing_verified' => false,
            ],
        ])->header('Cache-Control', 'no-store, private');
    }

    private function denied(int $status): JsonResponse
    {
        return response()->json(['error' => 'MODELFABRIC_NATIVE_DEVICE_PILOT_UNAVAILABLE'], $status)
            ->header('Cache-Control', 'no-store, private');
    }
}
