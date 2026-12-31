<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\AiModelToken;
use App\Models\AiProvider;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Unified ModelFabric OpenAI-compatible audio transcription endpoint.
 * Clients authenticate with a single MODELFABRIC_API_KEY; ModelFabric routes to
 * an active free-tier speech provider (e.g. Groq whisper-large-v3-turbo) without
 * ever exposing upstream provider credentials to client applications.
 */
final class ModelFabricAudioController extends Controller
{
    private const GROQ_AUDIO_ENDPOINT = 'https://api.groq.com/openai/v1/audio/transcriptions';

    private const GROQ_WHISPER_MODEL = 'whisper-large-v3-turbo';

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

        $provider = AiProvider::query()
            ->where('organization_id', $token->organization_id)
            ->where('preset', 'groq')
            ->where('enabled', true)
            ->orderBy('priority')
            ->first();

        if (! $provider instanceof AiProvider || trim((string) $provider->api_key) === '') {
            return $this->error(503, 'NO_FREE_AUDIO_ROUTE_AVAILABLE', 'No enabled zero-cost speech provider is configured in ModelFabric.');
        }

        $payload = [
            'model' => self::GROQ_WHISPER_MODEL,
            'response_format' => 'json',
            'temperature' => '0',
        ];
        if (! empty($data['prompt'])) {
            $payload['prompt'] = (string) $data['prompt'];
        }
        if (! empty($data['language'])) {
            $payload['language'] = (string) $data['language'];
        }

        $contents = $file->get();
        if (! is_string($contents) || $contents === '') {
            return $this->error(400, 'invalid_audio_file', 'Uploaded audio file could not be read.');
        }

        $filename = $file->getClientOriginalName() ?: 'voice.webm';

        try {
            $response = Http::timeout(15)
                ->withToken((string) $provider->api_key)
                ->attach('file', $contents, $filename)
                ->post(self::GROQ_AUDIO_ENDPOINT, $payload);
        } catch (Throwable) {
            return $this->error(502, 'upstream_audio_unreachable', 'Upstream speech provider could not be reached.');
        }

        if ($response->status() === 429) {
            $out = $this->error(429, 'rate_limited', 'Free speech provider is temporarily rate limited.');
            $retryAfter = $response->header('Retry-After');
            if (is_numeric($retryAfter) && (int) $retryAfter > 0) {
                $out->headers->set('Retry-After', (string) (int) $retryAfter);
            }

            return $out;
        }

        if (! $response->successful()) {
            return $this->error(502, 'upstream_audio_failed', 'Speech transcription failed on upstream provider.');
        }

        $text = trim((string) $response->json('text', ''));

        return response()->json([
            'text' => $text,
            'modelfabric' => [
                'provider' => 'groq',
                'model' => self::GROQ_WHISPER_MODEL,
                'policy' => 'default',
            ],
        ]);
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
