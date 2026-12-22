<?php

declare(strict_types=1);

use App\Services\Licensing\OmniDesk\OmniDeskDesktopLinkGrantStore;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'password.confirm', 'throttle:12,1'])->group(function (): void {
    Route::get('/omnidesk/desktop-link', function (Request $request, OmniDeskDesktopLinkGrantStore $grants) {
        abort_unless(config('omnidesk-desktop-link.enabled') === true, 503);
        try {
            $input = $grants->validateStart($request->query());
        } catch (DomainException) {
            abort(422);
        }

        $consent = bin2hex(random_bytes(32));
        $request->session()->put('omnidesk_desktop_link_consent', [
            'input' => $input,
            'consent' => $consent,
            'expires' => time() + 180,
            'user_id' => (string) $request->user()->getKey(),
        ]);

        return response()->view('omnidesk-desktop-link', ['consent' => $consent])
            ->header('Cache-Control', 'no-store, private')
            ->header('Referrer-Policy', 'no-referrer');
    })->name('omnidesk.desktop-link');

    Route::post('/omnidesk/desktop-link', function (Request $request, OmniDeskDesktopLinkGrantStore $grants) {
        abort_unless(config('omnidesk-desktop-link.enabled') === true, 503);
        $pending = $request->session()->get('omnidesk_desktop_link_consent');
        $consent = $request->input('consent');
        abort_unless(is_array($pending) && is_string($consent)
            && hash_equals($pending['consent'], $consent)
            && $pending['expires'] > time()
            && hash_equals($pending['user_id'], (string) $request->user()->getKey()), 403);
        $request->session()->forget('omnidesk_desktop_link_consent');

        try {
            $callback = $grants->issue($pending['input'], $request);
        } catch (DomainException) {
            abort(403, 'No eligible OmniDesk license or authorized organization was found.');
        }

        return redirect()->away($callback, 303)
            ->header('Cache-Control', 'no-store, private')
            ->header('Referrer-Policy', 'no-referrer');
    })->name('omnidesk.desktop-link.approve');
});
