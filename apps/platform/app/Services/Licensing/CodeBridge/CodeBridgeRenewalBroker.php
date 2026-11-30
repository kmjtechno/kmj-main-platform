<?php

declare(strict_types=1);

namespace App\Services\Licensing\CodeBridge;

use DomainException;
use RuntimeException;
use Throwable;

final class CodeBridgeRenewalBroker
{
    public const SOCKET = 'unix:///run/kmj-codebridge-license.sock';

    /**
     * Only the authenticated renewal operation crosses the private socket.
     * No raw signing message, key selector, executable or database query is accepted.
     *
     * @param  array<string, mixed>  $request
     */
    public function renew(string $credential, array $request): string
    {
        $frame = json_encode(['credential' => $credential, 'request' => $request], JSON_THROW_ON_ERROR)."\n";
        if (strlen($frame) > 8192) {
            throw new DomainException('CODEBRIDGE_ACCESS_DENIED');
        }
        $socket = @stream_socket_client(self::SOCKET, $errno, $error, 2.0);
        if ($socket === false) {
            throw new RuntimeException('CODEBRIDGE_BROKER_UNAVAILABLE');
        }
        try {
            stream_set_timeout($socket, 8);
            self::writeFrame($socket, $frame);
            $reply = fgets($socket, 16449);
            if (! is_string($reply) || ! str_ends_with($reply, "\n") || strlen($reply) > 16448) {
                throw new RuntimeException('CODEBRIDGE_BROKER_UNAVAILABLE');
            }
            $data = json_decode($reply, true, 8, JSON_THROW_ON_ERROR);
            if ($data === ['status' => 'denied']) {
                throw new DomainException('CODEBRIDGE_RENEWAL_DENIED');
            }
            if (! is_array($data) || array_keys($data) !== ['status', 'token'] || $data['status'] !== 'ok'
                || ! is_string($data['token']) || strlen($data['token']) > 16384
                || ! preg_match('/\A[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\z/D', $data['token'])) {
                throw new RuntimeException('CODEBRIDGE_BROKER_UNAVAILABLE');
            }

            return $data['token'];
        } finally {
            fclose($socket);
        }
    }

    /** @param  callable(string, array<string, mixed>): string  $renew */
    public static function handle(string $frame, callable $renew): string
    {
        try {
            if (strlen($frame) > 8192 || ! str_ends_with($frame, "\n")) {
                throw new DomainException('CODEBRIDGE_ACCESS_DENIED');
            }
            $data = json_decode($frame, true, 8, JSON_THROW_ON_ERROR);
            if (! is_array($data) || array_keys($data) !== ['credential', 'request']
                || ! is_string($data['credential']) || strlen($data['credential']) < 32
                || strlen($data['credential']) > 4096 || ! is_array($data['request'])) {
                throw new DomainException('CODEBRIDGE_ACCESS_DENIED');
            }
            $request = $data['request'];
            if (count($request) !== 4 || ($request['product'] ?? null) !== 'KMJ_CODEBRIDGE'
                || ! is_int($request['sequence'] ?? null) || $request['sequence'] < -1) {
                throw new DomainException('CODEBRIDGE_ACCESS_DENIED');
            }
            foreach (['tenant', 'device'] as $field) {
                if (! is_string($request[$field] ?? null) || ! preg_match('/\A[A-Za-z0-9_-]{1,64}\z/D', $request[$field])) {
                    throw new DomainException('CODEBRIDGE_ACCESS_DENIED');
                }
            }
            $token = $renew($data['credential'], $request);
            if (strlen($token) > 16384 || ! preg_match('/\A[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\z/D', $token)) {
                throw new RuntimeException('CODEBRIDGE_BROKER_UNAVAILABLE');
            }

            return json_encode(['status' => 'ok', 'token' => $token], JSON_THROW_ON_ERROR)."\n";
        } catch (DomainException) {
            return "{\"status\":\"denied\"}\n";
        } catch (Throwable) {
            return "{\"status\":\"unavailable\"}\n";
        }
    }

    /** @param  resource  $stream */
    public static function writeFrame($stream, string $frame): void
    {
        $offset = 0;
        while ($offset < strlen($frame)) {
            $written = @fwrite($stream, substr($frame, $offset));
            if ($written === false || $written === 0) {
                throw new RuntimeException('CODEBRIDGE_BROKER_UNAVAILABLE');
            }
            $offset += $written;
        }
    }
}
