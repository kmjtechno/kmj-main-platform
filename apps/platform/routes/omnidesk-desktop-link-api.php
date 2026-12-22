<?php

declare(strict_types=1);

use App\Services\Licensing\OmniDesk\OmniDeskDesktopLinkGrantStore;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

$desktopLinkError = static function (Throwable $error) {
    [$code, $status] = $error instanceof DomainException ? match ($error->getMessage()) {
        'INVALID_REQUEST' => ['INVALID_REQUEST', 422],
        'OMNIDESK_FORBIDDEN', 'OMNIDESK_UNAUTHENTICATED', 'OMNIDESK_ACTIVATION_PROOF_INVALID' => ['FORBIDDEN', 403],
        'OMNIDESK_REPLAY_DETECTED', 'OMNIDESK_ACTIVATION_CONFLICT' => ['ACTIVATION_CONFLICT', 409],
        default => ['SERVER_UNAVAILABLE', 503],
    } : ['SERVER_UNAVAILABLE', 503];

    return response()->json(['error' => $code], $status)->header('Cache-Control', 'no-store, private');
};

Route::prefix('v1/licensing/omnidesk/desktop-link')->middleware('throttle:12,1')->group(function () use ($desktopLinkError): void {
    Route::post('prepare', function (Request $request, OmniDeskDesktopLinkGrantStore $grants) use ($desktopLinkError) {
        if (config('omnidesk-desktop-link.enabled') !== true) {
            return response()->json(['error' => 'SERVER_UNAVAILABLE'], 503)->header('Cache-Control', 'no-store, private');
        }
        if (! $request->isJson() || strlen($request->getContent()) > 2048 || $request->query() !== []) {
            return response()->json(['error' => 'INVALID_REQUEST'], 422)->header('Cache-Control', 'no-store, private');
        }

        try {
            return response()->json($grants->prepare($request->json()->all()))->header('Cache-Control', 'no-store, private');
        } catch (Throwable $error) {
            return $desktopLinkError($error);
        }
    });

    Route::post('redeem', function (Request $request, OmniDeskDesktopLinkGrantStore $grants) use ($desktopLinkError) {
        if (config('omnidesk-desktop-link.enabled') !== true) {
            return response()->json(['error' => 'SERVER_UNAVAILABLE'], 503)->header('Cache-Control', 'no-store, private');
        }
        if (! $request->isJson() || strlen($request->getContent()) > 4096 || $request->query() !== []) {
            return response()->json(['error' => 'INVALID_REQUEST'], 422)->header('Cache-Control', 'no-store, private');
        }

        try {
            $input = $request->json()->all();
            $activation = $input['activation_request'] ?? null;
            $key = $request->header('Idempotency-Key');
            if (! is_array($activation) || ! is_string($key)) {
                throw new DomainException('INVALID_REQUEST');
            }
            unset($input['activation_request']);
            $result = $grants->redeem($input, $activation, $key);

            return response()->json($result)->header('Cache-Control', 'no-store, private');
        } catch (Throwable $error) {
            return $desktopLinkError($error);
        }
    });
});
