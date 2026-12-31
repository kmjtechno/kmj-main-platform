<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\PlatformOwnerAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Throwable;

final class OperatorKristiBridgeController extends Controller
{
    public function state(Request $request, PlatformOwnerAccess $access): JsonResponse
    {
        $this->authorizeOwner($request, $access);

        return $this->proxyGet('/api/state');
    }

    public function chat(Request $request, PlatformOwnerAccess $access): JsonResponse
    {
        $this->authorizeOwner($request, $access);

        $validated = $request->validate([
            'text' => ['required', 'string', 'max:2000'],
            'history' => ['nullable', 'array', 'max:6'],
            'fromVoice' => ['nullable', 'boolean'],
        ]);

        return $this->proxyPost('/api/chat', [
            'text' => trim((string) $validated['text']),
            'history' => $validated['history'] ?? [],
            'fromVoice' => (bool) ($validated['fromVoice'] ?? false),
        ], 45);
    }

    public function approve(Request $request, PlatformOwnerAccess $access): JsonResponse
    {
        $this->authorizeOwner($request, $access);

        $validated = $request->validate([
            'id' => ['required', 'string', 'max:128'],
            'decision' => ['required', 'string', 'in:approve,reject'],
            'token' => ['nullable', 'string', 'max:256'],
        ]);

        return $this->proxyPost('/api/approve', [
            'id' => (string) $validated['id'],
            'decision' => (string) $validated['decision'],
            ...isset($validated['token']) ? ['token' => (string) $validated['token']] : [],
        ], 25);
    }

    public function action(Request $request, PlatformOwnerAccess $access): JsonResponse
    {
        $this->authorizeOwner($request, $access);

        $validated = $request->validate([
            'action' => ['required', 'string', 'in:mission.add,mute,growth.audit,dream,ecosystem.scan'],
            'payload' => ['nullable', 'array'],
        ]);

        $payload = is_array($validated['payload'] ?? null) ? $validated['payload'] : [];

        return match ((string) $validated['action']) {
            'mission.add' => $this->proxyPost('/api/mission/add', [
                'input' => mb_substr(trim((string) ($payload['input'] ?? '')), 0, 500),
            ], 20),
            'mute' => $this->proxyPost('/api/mute', [
                'minutes' => max(0, min(1440, (int) ($payload['minutes'] ?? 60))),
            ], 15),
            'growth.audit' => $this->proxyPost('/api/growth/audit', [
                'url' => 'https://kmjtechno.com',
            ], 30),
            'dream' => $this->proxyPost('/api/dream', [], 30),
            'ecosystem.scan' => $this->proxyGet('/api/ecosystem'),
            default => response()->json(['ok' => false, 'error' => 'UNSUPPORTED_ACTION'], 422),
        };
    }

    private function authorizeOwner(Request $request, PlatformOwnerAccess $access): void
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $access->require($user);
    }

    /**
     * @return array{ok: bool, url?: string, token?: string, error?: string}
     */
    private function resolveDaemonConfig(): array
    {
        $url = rtrim((string) config('services.kristi_daemon.url', ''), '/');
        $token = trim((string) config('services.kristi_daemon.token', ''));

        if ($url === '' || $token === '') {
            return ['ok' => false, 'error' => 'KRISTI_DAEMON_NOT_CONFIGURED'];
        }

        $parsed = parse_url($url);
        $scheme = strtolower((string) ($parsed['scheme'] ?? ''));
        $host = strtolower((string) ($parsed['host'] ?? ''));

        if ($scheme !== 'http' || ! in_array($host, ['127.0.0.1', 'localhost'], true)) {
            return ['ok' => false, 'error' => 'KRISTI_DAEMON_HOST_NOT_LOOPBACK'];
        }

        return ['ok' => true, 'url' => $url, 'token' => $token];
    }

    private function proxyGet(string $path, int $timeout = 15): JsonResponse
    {
        $cfg = $this->resolveDaemonConfig();
        if (! $cfg['ok']) {
            return response()->json([
                'ok' => false,
                'configured' => false,
                'error' => $cfg['error'],
            ], 503)->header('Cache-Control', 'no-store, private');
        }

        try {
            $res = Http::timeout($timeout)
                ->withToken((string) $cfg['token'])
                ->acceptJson()
                ->get(((string) $cfg['url']).$path);

            $body = $res->json();
            if (! is_array($body)) {
                $body = ['ok' => $res->successful()];
            }

            return response()->json($body, $res->status())
                ->header('Cache-Control', 'no-store, private');
        } catch (Throwable) {
            return response()->json([
                'ok' => false,
                'configured' => true,
                'error' => 'KRISTI_DAEMON_UNREACHABLE',
            ], 502)->header('Cache-Control', 'no-store, private');
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function proxyPost(string $path, array $payload, int $timeout = 25): JsonResponse
    {
        $cfg = $this->resolveDaemonConfig();
        if (! $cfg['ok']) {
            return response()->json([
                'ok' => false,
                'configured' => false,
                'error' => $cfg['error'],
            ], 503)->header('Cache-Control', 'no-store, private');
        }

        try {
            $res = Http::timeout($timeout)
                ->withToken((string) $cfg['token'])
                ->acceptJson()
                ->post(((string) $cfg['url']).$path, $payload);

            $body = $res->json();
            if (! is_array($body)) {
                $body = ['ok' => $res->successful()];
            }

            return response()->json($body, $res->status())
                ->header('Cache-Control', 'no-store, private');
        } catch (Throwable) {
            return response()->json([
                'ok' => false,
                'configured' => true,
                'error' => 'KRISTI_DAEMON_UNREACHABLE',
            ], 502)->header('Cache-Control', 'no-store, private');
        }
    }
}
