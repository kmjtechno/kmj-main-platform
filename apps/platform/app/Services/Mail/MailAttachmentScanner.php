<?php

declare(strict_types=1);

namespace App\Services\Mail;

/**
 * Fail-closed, bounded ClamAV INSTREAM client. No shell command, caller-supplied
 * socket, remote service or logging of attachment bytes / signature names.
 *
 * A clean verdict is not authorization to publish or send an attachment.
 */
final class MailAttachmentScanner implements AttachmentVirusScanner
{
    public const MAX_BYTES = 8 * 1024 * 1024;

    private const SOCKET = 'unix:///var/run/clamav/clamd.ctl';

    private const DEADLINE_SECONDS = 8;

    /** @return 'clean'|'infected'|'unavailable'|'invalid' */
    public function scan(string $bytes): string
    {
        if ($bytes === '' || strlen($bytes) > self::MAX_BYTES) {
            return 'invalid';
        }

        $socket = @stream_socket_client(self::SOCKET, $errno, $error, 1.0);
        if (! is_resource($socket)) {
            return 'unavailable';
        }

        try {
            return $this->exchange($socket, $bytes);
        } finally {
            fclose($socket);
        }
    }

    /**
     * Internal protocol boundary for deterministic local socket-pair tests.
     * Application code must use scan(), which connects only to the fixed socket.
     *
     * @internal
     *
     * @param  resource  $socket
     * @return 'clean'|'infected'|'unavailable'|'invalid'
     */
    public function exchange($socket, string $bytes): string
    {
        if ($bytes === '' || strlen($bytes) > self::MAX_BYTES) {
            return 'invalid';
        }
        $deadline = $this->monotonicSeconds() + self::DEADLINE_SECONDS;
        if (! stream_set_blocking($socket, true)
            || ! $this->write($socket, "zINSTREAM\0", $deadline)) {
            return 'unavailable';
        }
        $length = strlen($bytes);
        for ($offset = 0; $offset < $length; $offset += 65536) {
            $chunk = substr($bytes, $offset, 65536);
            if (! $this->write($socket, pack('N', strlen($chunk)).$chunk, $deadline)) {
                return 'unavailable';
            }
        }
        if (! $this->write($socket, pack('N', 0), $deadline)) {
            return 'unavailable';
        }

        $response = '';
        while (strlen($response) < 1024 && $this->setTimeout($socket, $deadline)) {
            $part = @fread($socket, 1024 - strlen($response));
            if ($part === false || $part === '') {
                return 'unavailable';
            }
            $response .= $part;
            if (str_contains($response, "\0")) {
                if ($response === "stream: OK\0") {
                    return 'clean';
                }
                if (preg_match('/\Astream: [^\x00-\x20\x7F]{1,250} FOUND\x00\z/D', $response) === 1) {
                    return 'infected';
                }

                return 'unavailable';
            }
        }

        return 'unavailable';
    }

    /** @param  resource  $socket */
    private function write($socket, string $bytes, float $deadline): bool
    {
        $offset = 0;
        $length = strlen($bytes);
        while ($offset < $length) {
            if (! $this->setTimeout($socket, $deadline)) {
                return false;
            }
            $count = @fwrite($socket, substr($bytes, $offset));
            if ($count === false || $count === 0) {
                return false;
            }
            $offset += $count;
        }

        return true;
    }

    private function monotonicSeconds(): float
    {
        return (float) hrtime(true) / 1000000000;
    }

    /** @param  resource  $socket */
    private function setTimeout($socket, float $deadline): bool
    {
        $remaining = $deadline - $this->monotonicSeconds();
        if ($remaining <= 0) {
            return false;
        }
        $seconds = (int) $remaining;
        $microseconds = (int) (($remaining - $seconds) * 1000000);

        return stream_set_timeout($socket, $seconds, max(1, $microseconds));
    }
}
