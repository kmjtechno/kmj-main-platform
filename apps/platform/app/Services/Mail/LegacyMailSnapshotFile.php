<?php

declare(strict_types=1);

namespace App\Services\Mail;

use RuntimeException;

/**
 * Publish only to a caller-preopened private regular descriptor. Production
 * command fixes the required file owner to root. Never open a user path or
 * send snapshot bytes to stdout, logs, HTTP, or a caller-selected destination.
 */
final class LegacyMailSnapshotFile
{
    private const MAX_BYTES = 96 * 1024 * 1024;

    /**
     * @param  callable(): array<string, mixed>  $capture
     * @return array{bytes: int, sha256: string}
     */
    public function publish(mixed $stream, int $ownerUid, callable $capture): array
    {
        if (! is_resource($stream) || get_resource_type($stream) !== 'stream') {
            throw new RuntimeException('LEGACY_SNAPSHOT_SINK_REFUSED');
        }
        $meta = stream_get_meta_data($stream);
        $initial = fstat($stream);
        if ($meta['stream_type'] !== 'STDIO' || ! is_array($initial)
            || ($initial['mode'] & 0177777) !== 0100600
            || $initial['uid'] !== $ownerUid || $initial['nlink'] !== 1
            || $initial['size'] !== 0 || ! $meta['seekable']
            || ! flock($stream, LOCK_EX | LOCK_NB)) {
            throw new RuntimeException('LEGACY_SNAPSHOT_SINK_REFUSED');
        }

        try {
            $locked = fstat($stream);
            if (! is_array($locked) || $locked !== $initial || fseek($stream, 0) !== 0) {
                throw new RuntimeException('LEGACY_SNAPSHOT_SINK_REFUSED');
            }
            $raw = json_encode($capture(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n";
            $length = strlen($raw);
            if ($length > self::MAX_BYTES) {
                throw new RuntimeException('LEGACY_SNAPSHOT_EXPORT_BOUND');
            }

            $offset = 0;
            while ($offset < $length) {
                $count = fwrite($stream, substr($raw, $offset, 65536));
                if ($count === false || $count === 0) {
                    throw new RuntimeException('LEGACY_SNAPSHOT_WRITE_FAILED');
                }
                $offset += $count;
            }
            if (! fflush($stream) || ! fsync($stream)) {
                throw new RuntimeException('LEGACY_SNAPSHOT_WRITE_FAILED');
            }

            $final = fstat($stream);
            if (! is_array($final) || $final['size'] !== $length
                || $final['dev'] !== $initial['dev'] || $final['ino'] !== $initial['ino']
                || $final['mode'] !== $initial['mode'] || $final['uid'] !== $initial['uid']
                || $final['gid'] !== $initial['gid'] || $final['nlink'] !== 1) {
                throw new RuntimeException('LEGACY_SNAPSHOT_WRITE_FAILED');
            }

            return ['bytes' => $length, 'sha256' => hash('sha256', $raw)];
        } finally {
            flock($stream, LOCK_UN);
        }
    }
}
