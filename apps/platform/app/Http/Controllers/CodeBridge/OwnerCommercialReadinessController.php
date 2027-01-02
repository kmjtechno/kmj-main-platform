<?php

declare(strict_types=1);

namespace App\Http\Controllers\CodeBridge;

use App\Models\User;
use App\Services\Licensing\CodeBridge\CodeBridgeCommercialReadinessSnapshot;
use App\Services\PlatformOwnerAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class OwnerCommercialReadinessController
{
    public function __invoke(Request $request, PlatformOwnerAccess $access): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $access->require($user);

        return response()
            ->json(CodeBridgeCommercialReadinessSnapshot::build(time()))
            ->header('Cache-Control', 'no-store');
    }
}
