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
            'sig' => ['nullable', 'string', 'max:256'],
            'token' => ['nullable', 'string', 'max:256'],
        ]);

        if ((string) $validated['decision'] === 'reject') {
            return $this->proxyPost('/api/reject', [
                'id' => (string) $validated['id'],
            ], 25);
        }

        $sig = trim((string) ($validated['sig'] ?? $validated['token'] ?? ''));

        return $this->proxyPost('/api/approve', [
            'id' => (string) $validated['id'],
            ...($sig !== '' ? ['token' => $sig, 'sig' => $sig] : []),
        ], 25);
    }

    public function propose(Request $request, PlatformOwnerAccess $access): JsonResponse
    {
        $this->authorizeOwner($request, $access);

        $validated = $request->validate([
            'tier' => ['nullable', 'string', 'in:B,C'],
            'action' => [
                'required',
                'string',
                'in:dev.orchestrate,code.worktree_fix,pr.merge,factory.create_project,service.restart,prod.activate,mail.send_kristi,growth.audit,dream.consolidate,briefing.push',
            ],
            'target' => ['required', 'string', 'max:180'],
            'diffSummary' => ['nullable', 'string', 'max:500'],
            'payload' => ['nullable', 'array'],
        ]);

        $payload = is_array($validated['payload'] ?? null) ? $validated['payload'] : [];

        return $this->proxyPost('/api/propose', [
            'tier' => (string) ($validated['tier'] ?? 'C'),
            'action' => (string) $validated['action'],
            'target' => trim((string) $validated['target']),
            'diffSummary' => trim((string) ($validated['diffSummary'] ?? 'Super Admin governed action')),
            'payload' => $payload,
        ], 25);
    }

    public function action(Request $request, PlatformOwnerAccess $access): JsonResponse
    {
        $this->authorizeOwner($request, $access);

        $validated = $request->validate([
            'action' => [
                'required',
                'string',
                'in:mission.add,mission.resume,supreme.cycle,dev.plan,factory.propose,ecosystem.scan,growth.audit,growth.campaign,mail.queue,briefing.push,memory.save,memory.search,memory.delete,routine.add,routine.toggle,routine.remove,dream,mute',
            ],
            'payload' => ['nullable', 'array'],
        ]);

        $payload = is_array($validated['payload'] ?? null) ? $validated['payload'] : [];

        return match ((string) $validated['action']) {
            'mission.add' => $this->proxyPost('/api/mission/add', [
                'input' => mb_substr(trim((string) ($payload['input'] ?? '')), 0, 500),
            ], 20),
            'mission.resume' => $this->proxyPost('/api/mission/resume', [
                'id' => mb_substr(trim((string) ($payload['id'] ?? '')), 0, 128),
            ], 20),
            'supreme.cycle' => $this->proxyPost('/api/supreme/cycle', [], 45),
            'dev.plan' => $this->proxyPost('/api/dev/plan', [
                'repo' => mb_substr(trim((string) ($payload['repo'] ?? 'kmj-main-platform')), 0, 120),
                'goal' => mb_substr(trim((string) ($payload['goal'] ?? '')), 0, 500),
            ], 35),
            'factory.propose' => $this->proxyPost('/api/factory/propose', [
                'name' => mb_substr(trim((string) ($payload['name'] ?? '')), 0, 120),
                'blueprint' => mb_substr(trim((string) ($payload['blueprint'] ?? 'node24-zero-dep-service')), 0, 80),
                'description' => mb_substr(trim((string) ($payload['description'] ?? $payload['summary'] ?? '')), 0, 500),
            ], 30),
            'ecosystem.scan' => $this->proxyPost('/api/ecosystem/scan', [], 30),
            'growth.audit' => $this->proxyPost('/api/growth/audit', [
                'url' => 'https://kmjtechno.com',
            ], 30),
            'growth.campaign' => $this->proxyPost('/api/growth/campaign', [
                'topic' => mb_substr(trim((string) ($payload['topic'] ?? 'KMJ TECHNO ecosystem')), 0, 240),
                'channel' => mb_substr(trim((string) ($payload['channel'] ?? 'web')), 0, 60),
            ], 30),
            'mail.queue' => $this->proxyPost('/api/mail/queue', [
                'to' => mb_substr(trim((string) ($payload['to'] ?? '')), 0, 180),
                'subject' => mb_substr(trim((string) ($payload['subject'] ?? '')), 0, 200),
                'body' => mb_substr(trim((string) ($payload['body'] ?? '')), 0, 2000),
            ], 25),
            'briefing.push' => $this->proxyPost('/api/briefing/push', [], 25),
            'memory.save' => $this->proxyPost('/api/memory', [
                'title' => mb_substr(trim((string) ($payload['title'] ?? 'Owner note')), 0, 160),
                'body' => mb_substr(trim((string) ($payload['body'] ?? '')), 0, 1500),
            ], 20),
            'memory.search' => $this->proxyPost('/api/memory', [
                'query' => mb_substr(trim((string) ($payload['query'] ?? '')), 0, 240),
            ], 20),
            'memory.delete' => $this->proxyPost('/api/memory/delete', [
                'id' => mb_substr(trim((string) ($payload['id'] ?? '')), 0, 128),
            ], 20),
            'routine.add' => $this->proxyPost('/api/routines/add', [
                'name' => mb_substr(trim((string) ($payload['name'] ?? '')), 0, 160),
                'action' => mb_substr(trim((string) ($payload['action'] ?? $payload['command'] ?? 'ecosystem.scan')), 0, 120),
                'intervalMin' => max(5, min(1440, (int) ($payload['intervalMin'] ?? $payload['intervalMinutes'] ?? 60))),
                'notifyPush' => (bool) ($payload['notifyPush'] ?? false),
            ], 20),
            'routine.toggle' => $this->proxyPost('/api/routines/toggle', [
                'id' => mb_substr(trim((string) ($payload['id'] ?? '')), 0, 128),
                'enabled' => (bool) ($payload['enabled'] ?? false),
            ], 20),
            'routine.remove' => $this->proxyPost('/api/routines/remove', [
                'id' => mb_substr(trim((string) ($payload['id'] ?? '')), 0, 128),
            ], 20),
            'dream' => $this->proxyPost('/api/dream', [], 30),
            'mute' => $this->proxyPost('/api/mute', [
                'minutes' => max(0, min(1440, (int) ($payload['minutes'] ?? 60))),
            ], 15),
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
     * @return array{ok: true, url: string, token: string}|array{ok: false, error: string}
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
                ->withToken($cfg['token'])
                ->acceptJson()
                ->get($cfg['url'].$path);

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
                ->withToken($cfg['token'])
                ->acceptJson()
                ->post($cfg['url'].$path, $payload);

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
