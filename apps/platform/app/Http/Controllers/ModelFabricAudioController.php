<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\AiModelRequest;
use App\Models\AiModelToken;
use App\Models\AiProvider;
use App\Services\AiProviders\ModelFabricGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Unified ModelFabric OpenAI-compatible audio transcription endpoint.
 * Clients authenticate with a single MODELFABRIC_API_KEY; ModelFabric routes to
 * an active free-tier speech provider (e.g. Groq whisper-large-v3-turbo with
 * automatic failover to whisper-large-v3) without exposing upstream credentials.
 */
final class ModelFabricAudioController extends Controller
{
    private const GROQ_AUDIO_ENDPOINT = 'https://api.groq.com/openai/v1/audio/transcriptions';

    /** @var list<string> */
    private const GROQ_WHISPER_MODELS = [
        'whisper-large-v3-turbo',
        'whisper-large-v3',
    ];

    private const DEFAULT_COOLDOWN_SECONDS = 60;

    public function transcribe(Request $request): JsonResponse
    {
        $token = $this->resolveModelToken($request);
        if ($token->private_source) {
            return $this->error(403, 'audio_requires_general_chat_token', 'Audio transcription requires a general-chat ModelFabric token.');
        }

        $data = $request->validate([
            'file' => ['required', 'file', 'max:4096'],
            'model' => ['sometimes', 'nullable', 'string', 'max:128'],
            'prompt' => ['sometimes', 'nullable', 'string', 'max:500'],
            'language' => ['sometimes', 'nullable', 'string', Rule::in(['hi', 'en'])],
            'response_format' => ['sometimes', 'nullable', 'string', Rule::in(['json', 'text'])],
        ]);

        $file = $data['file'];
        if (! $file instanceof UploadedFile || ! $file->isValid()) {
            return $this->error(400, 'invalid_audio_file', 'Uploaded audio file is invalid.');
        }

        $providers = AiProvider::query()
            ->where('organization_id', $token->organization_id)
            ->where('preset', 'groq')
            ->where('enabled', true)
            ->orderBy('priority')
            ->get()
            ->filter(static fn (AiProvider $provider): bool => trim((string) $provider->api_key) !== ''
                && ModelFabricGateway::coolingUntil($provider->id) === null)
            ->values();

        if ($providers->isEmpty()) {
            return $this->error(503, 'NO_FREE_AUDIO_ROUTE_AVAILABLE', 'No enabled zero-cost speech provider is configured or healthy in ModelFabric.');
        }

        $contents = $file->get();
        if (! is_string($contents) || $contents === '') {
            return $this->error(400, 'invalid_audio_file', 'Uploaded audio file could not be read.');
        }

        $filename = $file->getClientOriginalName() ?: 'voice.webm';
        $lastRetryAfter = null;
        $sawRateLimit = false;
        $sawUnreachable = false;

        foreach ($providers as $provider) {
            foreach (self::GROQ_WHISPER_MODELS as $whisperModel) {
                $modelCooldownKey = 'modelfabric:model-cooldown:'.hash('sha256', $provider->id.'|'.$whisperModel);
                $coolingUntil = Cache::get($modelCooldownKey);
                if (is_int($coolingUntil) && $coolingUntil > time()) {
                    $sawRateLimit = true;

                    continue;
                }

                $payload = [
                    'model' => $whisperModel,
                    'response_format' => 'json',
                    'temperature' => '0',
                ];
                if (! empty($data['prompt'])) {
                    $payload['prompt'] = (string) $data['prompt'];
                }
                if (! empty($data['language'])) {
                    $payload['language'] = (string) $data['language'];
                }

                $startedAt = microtime(true);

                try {
                    $response = Http::timeout(15)
                        ->withToken((string) $provider->api_key)
                        ->attach('file', $contents, $filename)
                        ->post(self::GROQ_AUDIO_ENDPOINT, $payload);
                } catch (Throwable) {
                    $sawUnreachable = true;
                    $this->recordAttempt($token->organization_id, $provider->id, $whisperModel, 'failed', 'upstream_audio_unreachable', $startedAt);

                    continue;
                }

                if ($response->status() === 429) {
                    $sawRateLimit = true;
                    $retryAfter = $response->header('Retry-After');
                    $seconds = is_numeric($retryAfter) && (int) $retryAfter > 0
                        ? max(5, (int) $retryAfter)
                        : self::DEFAULT_COOLDOWN_SECONDS;
                    $lastRetryAfter = $seconds;
                    Cache::put($modelCooldownKey, time() + $seconds, $seconds);
                    $this->recordAttempt($token->organization_id, $provider->id, $whisperModel, 'failed', 'rate_limited', $startedAt);

                    continue;
                }

                if (! $response->successful()) {
                    $this->recordAttempt($token->organization_id, $provider->id, $whisperModel, 'failed', 'upstream_audio_failed', $startedAt);

                    continue;
                }

                $text = trim((string) $response->json('text', ''));
                $this->recordAttempt($token->organization_id, $provider->id, $whisperModel, 'ok', null, $startedAt);

                return response()->json([
                    'text' => $text,
                    'modelfabric' => [
                        'provider' => 'groq',
                        'model' => $whisperModel,
                        'policy' => 'default',
                    ],
                ]);
            }
        }

        if ($sawRateLimit) {
            $out = $this->error(429, 'rate_limited', 'Free speech provider is temporarily rate limited.');
            if ($lastRetryAfter !== null && $lastRetryAfter > 0) {
                $out->headers->set('Retry-After', (string) $lastRetryAfter);
            }

            return $out;
        }

        if ($sawUnreachable) {
            return $this->error(502, 'upstream_audio_unreachable', 'Upstream speech provider could not be reached.');
        }

        return $this->error(502, 'upstream_audio_failed', 'Speech transcription failed on upstream provider.');
    }

    private function recordAttempt(
        string $organizationId,
        string $providerId,
        string $modelId,
        string $outcome,
        ?string $errorCode,
        float $startedAt,
    ): void {
        try {
            AiModelRequest::query()->create([
                'organization_id' => $organizationId,
                'ai_provider_id' => $providerId,
                'model_id' => $modelId,
                'outcome' => $outcome,
                'error_code' => $errorCode,
                'latency_ms' => max(0, (int) round((microtime(true) - $startedAt) * 1000)),
            ]);
        } catch (Throwable) {
            // Activity telemetry must never break speech transcription.
        }
    }

    private function resolveModelToken(Request $request): AiModelToken
    {
        foreach ($request->attributes->all() as $value) {
            if ($value instanceof AiModelToken) {
                return $value;
            }
        }

        abort(401, 'Unauthorized ModelFabric token.');
    }

    private function error(int $status, string $code, string $message): JsonResponse
    {
        return response()->json([
            'error' => [
                'message' => $message,
                'type' => 'modelfabric_error',
                'code' => $code,
            ],
        ], $status);
    }
}
