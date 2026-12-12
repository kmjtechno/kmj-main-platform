<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Mail\LegacyMailSnapshotFile;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class LegacyMailSnapshotFileTest extends TestCase
{
    public function test_exact_payload_is_written_only_to_empty_private_regular_file(): void
    {
        $stream = tmpfile();
        self::assertIsResource($stream);
        try {
            $metadata = fstat($stream);
            self::assertIsArray($metadata);
            $snapshot = ['schema' => 'KMJ_LEGACY_OWNER_SNAPSHOT_V1', 'private_fixture' => "MIME\r\n"];
            $expected = "{\"schema\":\"KMJ_LEGACY_OWNER_SNAPSHOT_V1\",\"private_fixture\":\"MIME\\r\\n\"}\n";
            self::assertTrue(class_exists(LegacyMailSnapshotFile::class), 'Snapshot descriptor publisher is missing');
            $receipt = (new LegacyMailSnapshotFile)->publish($stream, $metadata['uid'], static fn (): array => $snapshot);
            self::assertSame(['bytes' => strlen($expected), 'sha256' => hash('sha256', $expected)], $receipt);
            rewind($stream);
            self::assertSame($expected, stream_get_contents($stream));
        } finally {
            fclose($stream);
        }
    }

    public function test_foreign_or_nonempty_sink_never_invokes_capture(): void
    {
        $stream = tmpfile();
        self::assertIsResource($stream);
        try {
            $metadata = fstat($stream);
            self::assertIsArray($metadata);
            self::assertTrue(class_exists(LegacyMailSnapshotFile::class), 'Snapshot descriptor publisher is missing');
            $publisher = new LegacyMailSnapshotFile;
            $capture = static function (): array {
                self::fail('Sensitive capture must not run for an invalid descriptor');
            };
            try {
                $publisher->publish($stream, $metadata['uid'] + 1, $capture);
                self::fail('Foreign owner descriptor was accepted');
            } catch (RuntimeException $error) {
                self::assertSame('LEGACY_SNAPSHOT_SINK_REFUSED', $error->getMessage());
            }
            fwrite($stream, 'original');
            fflush($stream);
            try {
                $publisher->publish($stream, $metadata['uid'], $capture);
                self::fail('Nonempty descriptor was accepted');
            } catch (RuntimeException $error) {
                self::assertSame('LEGACY_SNAPSHOT_SINK_REFUSED', $error->getMessage());
            }
            rewind($stream);
            self::assertSame('original', stream_get_contents($stream));
        } finally {
            fclose($stream);
        }
    }

    public function test_memory_stream_is_not_an_admitted_private_file(): void
    {
        $stream = fopen('php://memory', 'w+b');
        self::assertIsResource($stream);
        try {
            self::assertTrue(class_exists(LegacyMailSnapshotFile::class), 'Snapshot descriptor publisher is missing');
            $this->expectExceptionMessage('LEGACY_SNAPSHOT_SINK_REFUSED');
            (new LegacyMailSnapshotFile)->publish($stream, 0, static function (): array {
                self::fail('Memory descriptor must never capture live data');
            });
        } finally {
            fclose($stream);
        }
    }
}
