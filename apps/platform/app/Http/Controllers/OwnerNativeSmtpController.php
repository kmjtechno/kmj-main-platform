<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Mail\EnterpriseMailTheme;
use App\Services\Mail\MailEngineAccessPolicy;
use App\Services\Mail\OwnerNativeSmtpSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class OwnerNativeSmtpController
{
    public function __construct(private readonly MailEngineAccessPolicy $mailEnginePolicy) {}

    public function index(Request $request, OwnerNativeSmtpSettings $settings): Response
    {
        $snapshot = $settings->snapshot($this->actor($request));
        $previews = [];
        $artworkReady = [];
        foreach (EnterpriseMailTheme::catalog() as $id => $palette) {
            $artworkReady[$id] = EnterpriseMailTheme::artworkBase($palette) !== null;
            $previews[$id] = view('emails.kmj-native-outgoing', [
                'heading' => 'Your email subject',
                'body' => "Hello,\n\nYour message will appear here. This sample uses the same HTML template as outgoing KMJ business email.",
                'senderAddress' => 'info@kmjtechno.com',
                'previewTheme' => $palette,
            ])->render();
        }

        return Inertia::render('operator-mail-smtp', [
            'smtp' => $snapshot,
            'themePreviews' => $previews,
            'themeArtworkReady' => $artworkReady,
        ]);
    }

    public function credentials(Request $request, OwnerNativeSmtpSettings $settings): RedirectResponse
    {
        $actor = $this->actor($request);
        // Never use withInput or automatic credential validation flashes.
        try {
            $settings->saveBrevoCredentials($actor, $request->input('smtp_login'), $request->input('password'));
        } catch (\InvalidArgumentException) {
            return redirect()->to($request->routeIs('kmj-mail-engine.*') ? '/operator/mail-engine/smtp' : '/operator/mail/smtp')->withErrors([
                'profile' => 'Supply both valid credentials and pause or select local SMTP before rotation.',
            ]);
        }

        return redirect()->to($request->routeIs('kmj-mail-engine.*') ? '/operator/mail-engine/smtp' : '/operator/mail/smtp')->with('status', 'Credentials encrypted and saved. Test the provider before activating.');
    }

    public function theme(Request $request, OwnerNativeSmtpSettings $settings): RedirectResponse|JsonResponse
    {
        $actor = $this->actor($request);
        $values = $request->validate(['theme' => ['required', 'string', 'in:'.implode(',', array_keys(EnterpriseMailTheme::catalog()))]]);
        $settings->saveTheme($actor, (string) $values['theme']);

        if ($request->expectsJson()) {
            return response()->json([
                'theme' => (string) $values['theme'],
                'status' => 'Default KMJ email branding saved.',
            ]);
        }

        return redirect()->to($request->routeIs('kmj-mail-engine.*') ? '/operator/mail-engine/smtp' : '/operator/mail/smtp')->with('status', 'Default KMJ email branding saved. Existing SMTP transport is unchanged.');
    }

    public function test(Request $request, OwnerNativeSmtpSettings $settings): RedirectResponse
    {
        $actor = $this->actor($request);
        $profile = $request->validate(['profile' => ['required', 'in:loopback,brevo,native']]);
        $settings->test($actor, (string) $profile['profile']);

        return redirect()->to($request->routeIs('kmj-mail-engine.*') ? '/operator/mail-engine/smtp' : '/operator/mail/smtp')->with('status', 'Test submission accepted by SMTP. Check your verified inbox; delivery is not yet proven.');
    }

    public function activate(Request $request, OwnerNativeSmtpSettings $settings): RedirectResponse
    {
        $actor = $this->actor($request);
        $profile = $request->validate(['profile' => ['required', 'in:loopback,brevo,native']]);
        $settings->activate($actor, (string) $profile['profile']);

        return redirect()->to($request->routeIs('kmj-mail-engine.*') ? '/operator/mail-engine/smtp' : '/operator/mail/smtp')->with('status', 'Native mail SMTP profile selected. Transactional mail and inbound routing are unchanged.');
    }

    public function pause(Request $request, OwnerNativeSmtpSettings $settings): RedirectResponse
    {
        $settings->pause($this->actor($request));

        return redirect()->to($request->routeIs('kmj-mail-engine.*') ? '/operator/mail-engine/smtp' : '/operator/mail/smtp')->with('status', 'Native external sending paused. An already claimed submission may finish.');
    }

    private function actor(Request $request): User
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        // Refuse non-owner requests before validation or any credential work.
        $this->mailEnginePolicy->require($actor, 'mail.admin');

        return $actor;
    }
}
