<?php

declare(strict_types=1);

use App\Services\OmniDesk\OmniDeskRelaySettings;
use Illuminate\Support\Facades\Route;

// Mounted under the API middleware's /api prefix, intentionally anonymous:
// Windows clients read only the owner-published nonsecret relay endpoint.
// Main Platform never forwards peer traffic or stores session passwords.
Route::get('v1/omnidesk/settings', function (OmniDeskRelaySettings $settings) {
    return response()
        ->json($settings->publicSnapshot())
        ->header('Cache-Control', 'no-store')
        ->header('X-Content-Type-Options', 'nosniff');
})->name('api.omnidesk.settings');
