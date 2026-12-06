<?php

declare(strict_types=1);

namespace App\Services\Mail;

use JsonException;

/**
 * Local, root-published, redacted native candidate health. No shell execution,
 * credentials, endpoint overrides or write access from the web application.
 * This is a timestamped process/listener observation, never delivery proof.
 */
final class PrivateMailHealthReceipt
{
    private const DIRECTORY = '/run/kmj-mail-engine-health';

    private const FILE = self::DIRECTORY.'/private-health.json';

    private const SOURCE = '052c22c7e25eb66057a0c99593dc7804e4aadf2a';

    private const BINARY = 'dba2b19755befab74ac06ff40c9930f1bde2b30bc3a2e4f0958c45cab8c82b33';

    private const MAX_BYTES = 4096;

    private const MAX_AGE_SECONDS = 120;

    /** @return array{status: string, age_seconds: ?int, candidate_pid: ?int} */
    public function snapshot(): array
    {
        clearstatcache(true);
        foreach (['/run', self::DIRECTORY] as $directory) {
            $metadata = @lstat($directory);
            if (! is_array($metadata) || $metadata['uid'] !== 0 || $metadata['gid'] !== 0
                || ($metadata['mode'] & 0177777) !== 0040755) {
                return $this->unavailable();
            }
        }

        $metadata = @lstat(self::FILE);
        if (! is_array($metadata) || ! $this->trustedFile($metadata)) {
            return $this->unavailable();
        }
        $stream = @fopen(self::FILE, 'rb');
        if ($stream === false) {
            return $this->unavailable();
        }

        try {
            $opened = fstat($stream);
            if (! is_array($opened) || ! $this->trustedFile($opened) || ! $this->sameFile($metadata, $opened)) {
                return $this->unavailable();
            }
            $raw = stream_get_contents($stream, self::MAX_BYTES + 1);
            clearstatcache(true, self::FILE);
            $current = @lstat(self::FILE);
            if (! is_string($raw) || strlen($raw) !== $opened['size']
                || ! is_array($current) || ! $this->trustedFile($current) || ! $this->sameFile($opened, $current)) {
                return $this->unavailable();
            }
        } finally {
            fclose($stream);
        }

        return $this->parse($raw, time());
    }

    /**
     * Pure decoder for the exact local publisher contract. A receipt cannot
     * widen the native runtime identity or assert production readiness.
     *
     * @return array{status: string, age_seconds: ?int, candidate_pid: ?int}
     */
    public function parse(string $raw, int $now): array
    {
        if ($raw === '' || strlen($raw) > self::MAX_BYTES) {
            return $this->unavailable();
        }

        try {
            $data = json_decode($raw, true, 8, JSON_THROW_ON_ERROR);
            if (! is_array($data)) {
                return $this->unavailable();
            }
            ksort($data, SORT_STRING);
            // The root publisher emits canonical sorted compact ASCII JSON.
            // Reject duplicate members, ambiguous representations and additions.
            if (json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)."\n" !== $raw) {
                return $this->unavailable();
            }
        } catch (JsonException) {
            return $this->unavailable();
        }

        if (array_keys($data) !== [
            'binary_sha256', 'candidate_pid', 'database_tcp_port',
            'observed_at_epoch', 'private_tcp_ports', 'production_ready',
            'schema', 'source_sha', 'status',
        ] || $data['schema'] !== 'KMJ_PRIVATE_MAIL_HEALTH_RECEIPT_V1'
            || $data['source_sha'] !== self::SOURCE || $data['binary_sha256'] !== self::BINARY
            || $data['production_ready'] !== false
            || ! is_int($data['observed_at_epoch']) || $data['observed_at_epoch'] <= 0
            || $data['observed_at_epoch'] > $now
            || $now - $data['observed_at_epoch'] > self::MAX_AGE_SECONDS) {
            return $this->unavailable();
        }

        $age = $now - $data['observed_at_epoch'];
        if ($data['status'] === 'verified'
            && is_int($data['candidate_pid']) && $data['candidate_pid'] > 1
            && $data['candidate_pid'] <= 4194304
            && $data['private_tcp_ports'] === [3527, 3993, 38443]
            && $data['database_tcp_port'] === 55433) {
            return ['status' => 'verified', 'age_seconds' => $age, 'candidate_pid' => $data['candidate_pid']];
        }

        if ($data['status'] === 'blocked' && $data['candidate_pid'] === null
            && $data['private_tcp_ports'] === [] && $data['database_tcp_port'] === null) {
            return ['status' => 'blocked', 'age_seconds' => $age, 'candidate_pid' => null];
        }

        return $this->unavailable();
    }

    /** @param array<int|string, int> $metadata */
    private function trustedFile(array $metadata): bool
    {
        return $metadata['uid'] === 0 && $metadata['gid'] === 0
            && ($metadata['mode'] & 0177777) === 0100644 && $metadata['nlink'] === 1
            && $metadata['size'] > 0 && $metadata['size'] <= self::MAX_BYTES;
    }

    /**
     * @param  array<int|string, int>  $left
     * @param  array<int|string, int>  $right
     */
    private function sameFile(array $left, array $right): bool
    {
        return $left['dev'] === $right['dev'] && $left['ino'] === $right['ino']
            && $left['size'] === $right['size'];
    }

    /** @return array{status: string, age_seconds: ?int, candidate_pid: ?int} */
    private function unavailable(): array
    {
        return ['status' => 'unavailable', 'age_seconds' => null, 'candidate_pid' => null];
    }
}
