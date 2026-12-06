<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Mail\MailAttachmentScanner;
use PHPUnit\Framework\TestCase;

final class MailAttachmentScannerTest extends TestCase
{
    public function test_exact_local_scan_response_and_framing(): void
    {
        $bytes = 'Synthetic attachment only';
        $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        self::assertIsArray($pair);
        [$scanner, $daemon] = $pair;

        try {
            fwrite($daemon, "stream: OK\0");
            stream_socket_shutdown($daemon, STREAM_SHUT_WR);
            self::assertSame('clean', (new MailAttachmentScanner)->exchange($scanner, $bytes));

            $expected = "zINSTREAM\0".pack('N', strlen($bytes)).$bytes.pack('N', 0);
            self::assertSame($expected, stream_get_contents($daemon, strlen($expected)));
        } finally {
            fclose($scanner);
            fclose($daemon);
        }
    }

    public function test_infected_and_ambiguous_responses_never_become_clean(): void
    {
        foreach ([
            ["stream: Synthetic.Test FOUND\0", 'infected'],
            ["stream: INSTREAM size limit exceeded. ERROR\0", 'unavailable'],
            ['stream: OK', 'unavailable'],
            ["stream: OK\0unexpected", 'unavailable'],
            ["OK\0", 'unavailable'],
            ['', 'unavailable'],
        ] as [$response, $verdict]) {
            $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
            self::assertIsArray($pair);
            [$scanner, $daemon] = $pair;

            try {
                if ($response !== '') {
                    fwrite($daemon, $response);
                }
                stream_socket_shutdown($daemon, STREAM_SHUT_WR);
                self::assertSame($verdict, (new MailAttachmentScanner)->exchange($scanner, 'Synthetic bytes'));
            } finally {
                fclose($scanner);
                fclose($daemon);
            }
        }
    }

    public function test_empty_or_oversized_attachment_is_rejected_before_connecting(): void
    {
        $scanner = new MailAttachmentScanner;
        self::assertSame('invalid', $scanner->scan(''));
        self::assertSame('invalid', $scanner->scan(str_repeat('x', MailAttachmentScanner::MAX_BYTES + 1)));
    }
}
