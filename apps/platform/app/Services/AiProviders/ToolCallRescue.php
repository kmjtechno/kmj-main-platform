<?php

declare(strict_types=1);

namespace App\Services\AiProviders;

use Illuminate\Support\Str;

/**
 * Pure, schema-gated inline tool-call dialect rescuer for multi-model failover.
 *
 * Design adopted from the MIT-licensed FreeLLMAPI project (server/src/lib/tool-call-rescue.ts):
 * when failover switches between free models mid-task, models sometimes emit tool calls as
 * plain text in their training dialect instead of structured OpenAI tool_calls.
 *
 * Supported dialects:
 * 1. Qwen/Hermes XML: <tool_call>{"name": "...", "arguments": {...}}</tool_call>
 * 2. Llama/Groq tags: <function=NAME>{...}</function> or <function=NAME{...}</function>
 * 3. Kimi/DeepSeek tokens: <|tool_calls_section_begin|>...<|tool_call_begin|>functions.NAME:0<|tool_call_argument_begin|>{...}<|tool_call_end|>
 * 4. Bare or ```json-fenced single object {"name": KNOWN, "arguments": {...}} (strictly schema-gated)
 */
final class ToolCallRescue
{
    /**
     * @param  list<string>  $allowedToolNames
     * @return array{
     *     status: 'none'|'rescued'|'dead_turn',
     *     dialect: ?string,
     *     tool_calls: list<array{id: string, type: 'function', function: array{name: string, arguments: string}}>
     * }
     */
    public static function rescue(string $content, array $allowedToolNames): array
    {
        $trimmed = trim($content);
        if ($trimmed === '' || $allowedToolNames === []) {
            return ['status' => 'none', 'dialect' => null, 'tool_calls' => []];
        }

        $allowed = array_fill_keys($allowedToolNames, true);

        if (str_contains($trimmed, '<tool_call>')) {
            return self::parseXmlToolCalls($trimmed, $allowed);
        }

        if (str_contains($trimmed, '<function=')) {
            return self::parseFunctionTags($trimmed, $allowed);
        }

        if (str_contains($trimmed, '<|tool_call_begin|>')) {
            return self::parseKimiDeepSeekTokens($trimmed, $allowed);
        }

        return self::parseBareJsonObject($trimmed, $allowed);
    }

    /**
     * @param  array<string, true>  $allowed
     * @return array{status: 'none'|'rescued'|'dead_turn', dialect: ?string, tool_calls: list<array{id: string, type: 'function', function: array{name: string, arguments: string}}>}
     */
    private static function parseXmlToolCalls(string $content, array $allowed): array
    {
        if (preg_match_all('/<tool_call>\s*(.*?)\s*<\/tool_call>/s', $content, $matches) < 1) {
            return ['status' => 'dead_turn', 'dialect' => 'xml_tool_call', 'tool_calls' => []];
        }

        $calls = [];
        foreach ($matches[1] as $rawJson) {
            $decoded = json_decode(trim($rawJson), true);
            $built = self::buildFromDecodedObject($decoded, $allowed);
            if ($built === null) {
                return ['status' => 'dead_turn', 'dialect' => 'xml_tool_call', 'tool_calls' => []];
            }
            $calls[] = $built;
        }

        return ['status' => 'rescued', 'dialect' => 'xml_tool_call', 'tool_calls' => $calls];
    }

    /**
     * @param  array<string, true>  $allowed
     * @return array{status: 'none'|'rescued'|'dead_turn', dialect: ?string, tool_calls: list<array{id: string, type: 'function', function: array{name: string, arguments: string}}>}
     */
    private static function parseFunctionTags(string $content, array $allowed): array
    {
        if (preg_match_all('/<function=([A-Za-z0-9_.-]+)>?\s*(\{.*?\})\s*<\/function>/s', $content, $matches, PREG_SET_ORDER) < 1) {
            return ['status' => 'dead_turn', 'dialect' => 'llama_function_tag', 'tool_calls' => []];
        }

        $calls = [];
        foreach ($matches as $match) {
            $name = $match[1];
            $args = json_decode($match[2], true);
            if (! isset($allowed[$name]) || ! is_array($args)) {
                return ['status' => 'dead_turn', 'dialect' => 'llama_function_tag', 'tool_calls' => []];
            }
            $calls[] = self::formatCall($name, $args);
        }

        return ['status' => 'rescued', 'dialect' => 'llama_function_tag', 'tool_calls' => $calls];
    }

    /**
     * @param  array<string, true>  $allowed
     * @return array{status: 'none'|'rescued'|'dead_turn', dialect: ?string, tool_calls: list<array{id: string, type: 'function', function: array{name: string, arguments: string}}>}
     */
    private static function parseKimiDeepSeekTokens(string $content, array $allowed): array
    {
        $pattern = '/<\|tool_call_begin\|>\s*(?:functions\.)?([A-Za-z0-9_.-]+)(?::\d+)?\s*<\|tool_call_argument_begin\|>\s*(.*?)\s*<\|tool_call_end\|>/s';
        if (preg_match_all($pattern, $content, $matches, PREG_SET_ORDER) < 1) {
            return ['status' => 'dead_turn', 'dialect' => 'kimi_deepseek_token', 'tool_calls' => []];
        }

        $calls = [];
        foreach ($matches as $match) {
            $name = $match[1];
            $args = json_decode(trim($match[2]), true);
            if (! isset($allowed[$name]) || ! is_array($args)) {
                return ['status' => 'dead_turn', 'dialect' => 'kimi_deepseek_token', 'tool_calls' => []];
            }
            $calls[] = self::formatCall($name, $args);
        }

        return ['status' => 'rescued', 'dialect' => 'kimi_deepseek_token', 'tool_calls' => $calls];
    }

    /**
     * @param  array<string, true>  $allowed
     * @return array{status: 'none'|'rescued'|'dead_turn', dialect: ?string, tool_calls: list<array{id: string, type: 'function', function: array{name: string, arguments: string}}>}
     */
    private static function parseBareJsonObject(string $content, array $allowed): array
    {
        $candidate = $content;
        if (preg_match('/\A```(?:json)?\s*(\{.*\})\s*```\z/s', $content, $fence) === 1) {
            $candidate = $fence[1];
        }

        if (! str_starts_with($candidate, '{') || ! str_ends_with($candidate, '}')) {
            return ['status' => 'none', 'dialect' => null, 'tool_calls' => []];
        }

        $decoded = json_decode($candidate, true);
        $built = self::buildFromDecodedObject($decoded, $allowed);
        if ($built === null) {
            return ['status' => 'none', 'dialect' => null, 'tool_calls' => []];
        }

        return ['status' => 'rescued', 'dialect' => 'bare_json', 'tool_calls' => [$built]];
    }

    /**
     * @param  array<string, true>  $allowed
     * @return array{id: string, type: 'function', function: array{name: string, arguments: string}}|null
     */
    private static function buildFromDecodedObject(mixed $decoded, array $allowed): ?array
    {
        if (! is_array($decoded)) {
            return null;
        }

        $name = $decoded['name'] ?? null;
        $arguments = $decoded['arguments'] ?? null;

        if (! is_string($name) || ! isset($allowed[$name])) {
            return null;
        }

        if (is_string($arguments)) {
            $parsedArgs = json_decode($arguments, true);
            if (! is_array($parsedArgs)) {
                return null;
            }
            $arguments = $parsedArgs;
        }

        if (! is_array($arguments)) {
            return null;
        }

        return self::formatCall($name, $arguments);
    }

    /**
     * @param  array<mixed>  $arguments
     * @return array{id: string, type: 'function', function: array{name: string, arguments: string}}
     */
    private static function formatCall(string $name, array $arguments): array
    {
        $encoded = json_encode($arguments === [] ? (object) [] : $arguments, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return [
            'id' => 'call_rescue_'.Str::lower(Str::random(16)),
            'type' => 'function',
            'function' => [
                'name' => $name,
                'arguments' => $encoded,
            ],
        ];
    }
}
