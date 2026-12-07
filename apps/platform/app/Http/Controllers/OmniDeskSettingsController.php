<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\OperatorActionAudit;
use App\Models\User;
use App\Services\PlatformOwnerAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

final class OmniDeskSettingsController
{
    public function show(Request $request, PlatformOwnerAccess $access): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $access->require($user);
        $available = Schema::hasTable('omnidesk_settings');

        return Inertia::render('operator-omnidesk', [
            'storageReady' => $available,
            'settings' => $available ? $this->settings() : ['relay_enabled' => false, 'relay_url' => null],
        ]);
    }

    public function update(Request $request, PlatformOwnerAccess $access): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $access->require($user);
        abort_unless(Schema::hasTable('omnidesk_settings'), 503);

        $input = $request->validate([
            'relay_enabled' => ['required', 'boolean'],
            'relay_url' => [
                'nullable', 'required_if_accepted:relay_enabled', 'string', 'max:255',
                'regex:~\Awss://(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}/[a-z0-9/_-]+\z~i',
            ],
        ]);
        $enabled = $request->boolean('relay_enabled');
        $url = $input['relay_url'] ?? null;

        DB::transaction(static function () use ($user, $enabled, $url): void {
            DB::table('omnidesk_settings')->upsert([
                ['id' => 1, 'relay_enabled' => $enabled, 'relay_url' => $url],
            ], ['id'], ['relay_enabled', 'relay_url']);
            OperatorActionAudit::create([
                'actor_user_id' => $user->getKey(),
                'action' => 'omnidesk.relay.settings.updated',
                'outcome' => 'success',
                'metadata' => ['relay_enabled' => $enabled, 'relay_url' => $url],
            ]);
        });

        return to_route('super-admin.omnidesk.show');
    }

    public function client(): JsonResponse
    {
        $settings = Schema::hasTable('omnidesk_settings')
            ? $this->settings()
            : ['relay_enabled' => false, 'relay_url' => null];
        $enabled = $settings['relay_enabled'] && $settings['relay_url'] !== null;

        return response()->json([
            'version' => 1,
            'relay_enabled' => $enabled,
            'relay_url' => $enabled ? $settings['relay_url'] : null,
        ])->header('Cache-Control', 'no-store');
    }

    /** @return array{relay_enabled: bool, relay_url: ?string} */
    private function settings(): array
    {
        $row = DB::table('omnidesk_settings')->where('id', 1)->first();

        return [
            'relay_enabled' => (bool) ($row?->relay_enabled ?? false),
            'relay_url' => $row?->relay_url,
        ];
    }
}
