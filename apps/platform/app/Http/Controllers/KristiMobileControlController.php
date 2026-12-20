<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Kristi\KristiCapabilityRegistry;
use App\Services\Kristi\KristiPolicyGate;
use App\Services\PlatformOwnerAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class KristiMobileControlController
{
    public function bootstrap(
        Request $request,
        PlatformOwnerAccess $access,
        KristiCapabilityRegistry $registry,
    ): JsonResponse {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $access->require($user);

        return response()
            ->json([
                'schema' => 'kmj.kristi.mobile.v1',
                'owner' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'passkey_enrolled' => $user->passkeys()->exists(),
                ],
                'policy' => [
                    'adr' => 'ADR-005/ADR-009',
                    'paid_fallback' => false,
                    'no_free_route_status' => 'NO_FREE_ROUTE_AVAILABLE',
                ],
                'capabilities' => $registry->mobileCatalog(),
                'pwa' => [
                    'manifest' => '/manifest.webmanifest',
                    'service_worker' => '/kristi-mobile-sw.js',
                ],
            ])
            ->header('Cache-Control', 'private, no-store');
    }

    public function evaluate(
        Request $request,
        PlatformOwnerAccess $access,
        KristiPolicyGate $gate,
    ): JsonResponse {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $access->require($user);

        /** @var array{
         *     capability_id: string,
         *     free_ai_route_verified: bool,
         *     target_sha?: string|null,
         *     approval_token?: array{
         *         passkey_verified?: bool,
         *         capability_id?: string,
         *         target_sha?: string|null,
         *         expires_at_unix?: int
         *     }|null
         * } $validated
         */
        $validated = $request->validate([
            'capability_id' => ['required', 'string', 'max:120'],
            'free_ai_route_verified' => ['required', 'boolean'],
            'target_sha' => ['nullable', 'string', 'regex:/^[a-f0-9]{40}$/'],
            'approval_token' => ['nullable', 'array'],
            'approval_token.passkey_verified' => ['nullable', 'boolean'],
            'approval_token.capability_id' => ['nullable', 'string', 'max:120'],
            'approval_token.target_sha' => ['nullable', 'string', 'regex:/^[a-f0-9]{40}$/'],
            'approval_token.expires_at_unix' => ['nullable', 'integer'],
        ]);

        $decision = $gate->evaluate(
            capabilityId: $validated['capability_id'],
            isOwner: true,
            freeAiRouteVerified: (bool) $validated['free_ai_route_verified'],
            targetSha: $validated['target_sha'] ?? null,
            approvalToken: $validated['approval_token'] ?? null,
        );

        return response()
            ->json([
                'schema' => 'kmj.kristi.mobile.decision.v1',
                'decision' => $decision->toArray(),
            ])
            ->header('Cache-Control', 'private, no-store');
    }
}
