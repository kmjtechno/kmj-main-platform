<?php

declare(strict_types=1);

use App\Models\User;
use App\Services\OmniDesk\OmniDeskRelaySettings;
use App\Services\PlatformOwnerAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

Route::middleware(['auth', 'verified', 'password.confirm'])
    ->prefix('operator/omnidesk')
    ->name('operator.omnidesk.')
    ->group(function (): void {
        Route::get('relay', function (
            Request $request,
            PlatformOwnerAccess $access,
            OmniDeskRelaySettings $settings,
        ) {
            $actor = $request->user();
            abort_unless($actor instanceof User, 401);
            $access->require($actor);

            return Inertia::render('operator-omnidesk-relay', [
                'relay' => $settings->ownerSnapshot(),
            ]);
        })->name('relay.index');

        Route::put('relay', function (
            Request $request,
            PlatformOwnerAccess $access,
            OmniDeskRelaySettings $settings,
        ) {
            $actor = $request->user();
            abort_unless($actor instanceof User, 401);
            $access->require($actor);

            $input = $request->validate([
                'relay_url' => ['nullable', 'string', 'max:255'],
                'relay_enabled' => ['required', 'boolean'],
                'relay_lite_mode' => ['required', 'boolean'],
            ]);
            $url = $input['relay_url'] ?? null;
            if ($url !== null && $url !== '' && ! OmniDeskRelaySettings::isApprovedRelayUrl($url)) {
                throw ValidationException::withMessages([
                    'relay_url' => 'Enter a KMJ-controlled wss:// URL ending with /relay (no port, query, or credentials).',
                ]);
            }
            if ($input['relay_enabled'] && ($url === null || $url === '')) {
                throw ValidationException::withMessages([
                    'relay_url' => 'Relay URL is required when enabling the managed relay.',
                ]);
            }
            if (! $settings->ownerSnapshot()['storage_ready']) {
                abort(503, 'Relay storage migration has not yet been applied.');
            }

            $settings->save($actor, [
                'relay_url' => $url,
                'relay_enabled' => (bool) $input['relay_enabled'],
                'relay_lite_mode' => (bool) $input['relay_lite_mode'],
            ]);

            return redirect()->route('operator.omnidesk.relay.index')
                ->with('status', 'OmniDesk relay configuration saved. Connectivity remains unverified until independent pilot QA.');
        })->middleware('throttle:10,1')->name('relay.update');
    });
