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
    private const DEFAULT_SETTINGS = ['relay_enabled' => false, 'relay_url' => null, 'relay_lite_mode' => false];

    public function show(Request $request, PlatformOwnerAccess $access): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $access->require($user);
        $available = Schema::hasTable('omnidesk_settings');

        return Inertia::render('operator-omnidesk', [
            'storageReady' => $available,
            'settings' => $available ? $this->settings() : self::DEFAULT_SETTINGS,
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
            'relay_lite_mode' => ['sometimes', 'required', 'boolean'],
            'relay_url' => [
                'nullable', 'required_if_accepted:relay_enabled', 'string', 'max:255',
                'regex:~\Awss://(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}/[a-z0-9/_-]+\z~i',
            ],
        ]);
        $url = $input['relay_url'] ?? null;
        $changes = [
            'relay_enabled' => $request->boolean('relay_enabled'),
            'relay_url' => $url === null ? null : 'wss://'.substr($url, 6),
        ];
        if (array_key_exists('relay_lite_mode', $input)) {
            $changes['relay_lite_mode'] = $request->boolean('relay_lite_mode');
        }

        DB::transaction(function () use ($user, $changes): void {
            DB::table('omnidesk_settings')->upsert([
                ['id' => 1, ...$changes],
            ], ['id'], array_keys($changes));
            OperatorActionAudit::create([
                'actor_user_id' => $user->getKey(),
                'action' => 'omnidesk.relay.settings.updated',
                'outcome' => 'success',
                'metadata' => $this->settings(),
            ]);
        });

        return to_route('super-admin.omnidesk.show');
    }

    public function client(): JsonResponse
    {
        $settings = Schema::hasTable('omnidesk_settings')
            ? $this->settings()
            : self::DEFAULT_SETTINGS;
        $enabled = $settings['relay_enabled'] && $settings['relay_url'] !== null;

        return response()->json([
            'version' => 1,
            'relay_enabled' => $enabled,
            'relay_url' => $enabled ? $settings['relay_url'] : null,
            'relay_lite_mode' => $enabled && $settings['relay_lite_mode'],
        ])->header('Cache-Control', 'no-store');
    }

    /** @return array{relay_enabled: bool, relay_url: ?string, relay_lite_mode: bool} */
    private function settings(): array
    {
        $row = DB::table('omnidesk_settings')->where('id', 1)->first();

        return [
            'relay_enabled' => (bool) ($row->relay_enabled ?? false),
            'relay_url' => $row?->relay_url,
            'relay_lite_mode' => (bool) ($row->relay_lite_mode ?? false),
        ];
    }
}
