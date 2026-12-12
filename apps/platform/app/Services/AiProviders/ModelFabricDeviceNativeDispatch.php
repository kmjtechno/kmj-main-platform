<?php

declare(strict_types=1);

namespace App\Services\AiProviders;

use App\Models\AiModelToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use JsonException;

/**
 * One exact, owner-reviewed pilot, not a general device chat service.
 * The request body hash is approved before any source leaves the platform.
 * A durable consent fence consumes the attempt even if the outcome is uncertain.
 */
final class ModelFabricDeviceNativeDispatch
{
    public const ENDPOINT = 'https://kmjtechno.com/api/modelfabric/v1/device-chat/completions';

    public function __construct(
        private readonly ModelFabricDeviceCredential $credentials,
        private readonly NativeCodingAdmissionTicket $admission,
        private readonly ModelFabricGateway $gateway,
    ) {}

    /**
     * @return array{messages: list<array{role: string, content: string}>, max_tokens: int, scope: string}|null
     */
    private function approvedBody(#[\SensitiveParameter] string $raw): ?array
    {
        if (config('codebridge.enabled') !== true
            || config('codebridge.modelfabric_device_credential_enabled') !== true
            || config('codebridge.modelfabric_native_device_pilot_enabled') !== true
            || strlen($raw) > 262144 || $raw === '') {
            return null;
        }

        $tenant = config('codebridge.modelfabric_device_credential_tenant');
        $device = config('codebridge.modelfabric_device_credential_device');
        $project = config('codebridge.modelfabric_device_credential_project');
        $head = config('codebridge.modelfabric_native_device_pilot_head');
        $bodyHash = config('codebridge.modelfabric_native_device_pilot_body_sha256');
        $scope = config('codebridge.modelfabric_device_credential_scope_sha256');
        if (! is_string($tenant) || ! Str::isUuid($tenant)
            || ! is_string($device) || preg_match('/\A[A-Za-z0-9_-]{1,64}\z/D', $device) !== 1
            || ! is_string($project) || preg_match('/\A[A-Za-z0-9_-]{1,64}\z/D', $project) !== 1
            || ! is_string($head) || preg_match('/\A[a-f0-9]{40}\z/D', $head) !== 1
            || ! is_string($bodyHash) || preg_match('/\A[a-f0-9]{64}\z/D', $bodyHash) !== 1
            || ! is_string($scope) || ! hash_equals($bodyHash, hash('sha256', $raw))
            || ! hash_equals($scope, hash('sha256', implode("\n", ['kmj-native-device-pilot-v1', $tenant, $device, $project, $head, $bodyHash])))) {
            return null;
        }

        try {
            $body = json_decode($raw, true, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }
        if (! is_array($body) || array_keys($body) !== ['model', 'messages', 'max_tokens', 'stream']
            || $body['model'] !== 'modelfabric-auto' || $body['stream'] !== false
            || ! is_int($body['max_tokens']) || $body['max_tokens'] < 1 || $body['max_tokens'] > 4096
            || ! is_array($body['messages']) || array_keys($body['messages']) !== [0]) {
            return null;
        }
        $message = $body['messages'][0];
        if (! is_array($message) || array_keys($message) !== ['role', 'content']
            || $message['role'] !== 'user' || ! is_string($message['content'])
            || trim($message['content']) === '' || strlen($message['content']) > 200000
            || str_contains($message['content'], "\0")) {
            return null;
        }

        return ['messages' => [['role' => 'user', 'content' => $message['content']]], 'max_tokens' => $body['max_tokens'], 'scope' => $scope];
    }

    /**
     * Every call must re-read live authorization; provider I/O can revoke it.
     *
     * @param  \Closure(): bool  $guard
     *
     * @phpstan-impure
     */
    private function recheck(\Closure $guard): bool
    {
        return $guard();
    }

    /** @return array{status: 'COMPLETED', content: string, model: string}|array{status: 'DENIED'|'NOT_ADMITTED'|'NOT_COMPLETED'} */
    public function complete(
        #[\SensitiveParameter] string $credential,
        #[\SensitiveParameter] string $plain,
        #[\SensitiveParameter] string $raw,
    ): array {
        $approved = $this->approvedBody($raw);
        if ($approved === null) {
            return ['status' => 'DENIED'];
        }
        $token = $this->credentials->verify($credential, $plain);
        if ($token === null) {
            return ['status' => 'DENIED'];
        }
        $stored = DB::table('ai_model_device_token_bindings')->where('token_id', $token->id)->first();
        if ($stored === null || ! is_string($stored->consent_id)
            || ! hash_equals($approved['scope'], (string) $stored->scope_sha256)) {
            return ['status' => 'DENIED'];
        }
        $consent = $stored->consent_id;
        $valid = function () use ($credential, $plain, $raw, $token, $approved, $consent): bool {
            $current = $this->approvedBody($raw);
            $fresh = $this->credentials->verify($credential, $plain);

            return $current === $approved && $fresh instanceof AiModelToken && $fresh->id === $token->id
                && DB::table('ai_model_device_token_bindings')->where('token_id', $token->id)
                    ->where('consent_id', $consent)->where('scope_sha256', $approved['scope'])->exists()
                && DB::table('ai_model_device_consents')->where('id', $consent)
                    ->where('source_scope_sha256', $approved['scope'])->whereNull('revoked_at')
                    ->where('expires_at', '>', now())->whereNotNull('native_dispatch_started_at')->exists();
        };

        // A competing worker, renewed credential or lost response cannot
        // rearm this one-shot consent. No provider calls occur before the fence.
        if (DB::table('ai_model_device_consents')->where('id', $consent)
            ->where('source_scope_sha256', $approved['scope'])->whereNull('revoked_at')
            ->where('expires_at', '>', now())->whereNull('native_dispatch_started_at')
            ->update(['native_dispatch_started_at' => now(), 'updated_at' => now()]) !== 1 || ! $this->recheck($valid)) {
            return ['status' => 'DENIED'];
        }

        $digest = hash('sha256', self::ENDPOINT."\n".$plain."\n".$raw);
        $proof = $this->admission->issue($token, $digest);
        if ($proof === null || ! is_string($proof['ticket'] ?? null) || ! $this->recheck($valid)) {
            return ['status' => 'NOT_ADMITTED'];
        }
        $route = $this->admission->consume($token, $proof['ticket'], $digest);
        if ($route === null || ! $this->recheck($valid)) {
            return ['status' => 'NOT_ADMITTED'];
        }
        $result = $this->gateway->complete(
            $token->organization_id, $approved['messages'], 'code', true,
            strictFreeCloud: true, maxCodingTokens: $approved['max_tokens'], nativeRoute: $route,
            dispatchAllowed: $valid,
        );
        if (! $result['ok'] || ! is_string($result['content']) || ! is_string($result['model']) || ! $this->recheck($valid)) {
            return ['status' => 'NOT_COMPLETED'];
        }

        return ['status' => 'COMPLETED', 'content' => $result['content'], 'model' => $result['model']];
    }
}
