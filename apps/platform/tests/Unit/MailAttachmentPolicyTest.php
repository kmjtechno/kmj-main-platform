<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Mail\MailAttachmentPolicy;
use App\Services\Mail\MailAttachmentScanner;
use PHPUnit\Framework\TestCase;

final class MailAttachmentPolicyTest extends TestCase
{
    public function test_actual_mime_size_and_digest_are_bound_to_bytes(): void
    {
        $body = "Synthetic plain text attachment.\n";
        $policy = new MailAttachmentPolicy;
        self::assertSame([
            'name' => 'KMJ report.txt',
            'mime' => 'text/plain',
            'bytes' => strlen($body),
            'sha256' => hash('sha256', $body),
        ], $policy->inspect('KMJ report.txt', $body));
        self::assertNotNull($policy->inspect('रिपोर्ट.txt', $body));
        self::assertNull($policy->inspect('report.pdf', $body));
        self::assertNull($policy->inspect('report.txt', ''));
        self::assertNull($policy->inspect('report.txt', str_repeat('x', MailAttachmentScanner::MAX_BYTES + 1)));
    }

    public function test_paths_control_characters_and_unqualified_formats_are_rejected(): void
    {
        $policy = new MailAttachmentPolicy;
        foreach ([
            '../secret.txt', '/tmp/report.txt', 'folder\\report.txt',
            "report\r\n.txt", ' report.txt', '.report.txt', 'report.txt.',
            'report.svg', 'report.html', 'report.exe', 'report.zip', 'report.docx',
        ] as $name) {
            self::assertNull($policy->inspect($name, 'Synthetic plain text only.'));
        }
        self::assertTrue($policy->permitsBatch(3, MailAttachmentPolicy::MAX_TOTAL_BYTES));
        self::assertFalse($policy->permitsBatch(4, 1000));
        self::assertFalse($policy->permitsBatch(1, MailAttachmentPolicy::MAX_TOTAL_BYTES + 1));
        self::assertFalse($policy->permitsBatch(0, 0));
    }
}
