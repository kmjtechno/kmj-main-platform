<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Mail\JmapRichMessage;
use App\Services\Mail\JmapSafeHtmlSanitizer;
use PHPUnit\Framework\TestCase;

final class JmapRichMessageTest extends TestCase
{
    public function test_sanitizer_strips_scripts_trackers_and_javascript_urls(): void
    {
        $dirty = '<div onclick="evil()"><script>alert(1)</script><img src="https://tracker.invalid/px.gif"><a href="javascript:alert(2)">Bad</a><a href="https://kmjtechno.com">KMJ</a><p style="position:fixed">Hello</p></div>';
        $clean = (new JmapSafeHtmlSanitizer)->sanitize($dirty);
        self::assertNotNull($clean);
        self::assertStringNotContainsString('<script', $clean);
        self::assertStringNotContainsString('<img', $clean);
        self::assertStringNotContainsString('onclick', $clean);
        self::assertStringNotContainsString('javascript:', $clean);
        self::assertStringNotContainsString('style=', $clean);
        self::assertStringContainsString('href="https://kmjtechno.com"', $clean);
        self::assertStringContainsString('rel="noopener noreferrer"', $clean);
        self::assertStringContainsString('<p>Hello</p>', $clean);
    }

    public function test_rich_message_parses_text_and_sanitized_html(): void
    {
        $mail = 'urn:ietf:params:jmap:mail';
        $session = [
            'apiUrl' => 'https://mail.kmjtechno.com/jmap/',
            'capabilities' => ['urn:ietf:params:jmap:core' => [], $mail => []],
            'primaryAccounts' => [$mail => 'a1'],
            'accounts' => ['a1' => ['isPersonal' => true, 'accountCapabilities' => [$mail => []]]],
        ];
        $response = ['methodResponses' => [
            ['Email/get', ['accountId' => 'a1', 'state' => 's1', 'notFound' => [], 'list' => [
                [
                    'id' => 'e1',
                    'mailboxIds' => ['inbox1' => true],
                    'keywords' => [],
                    'textBody' => [['partId' => '1', 'type' => 'text/plain']],
                    'htmlBody' => [['partId' => '2', 'type' => 'text/html']],
                    'bodyValues' => [
                        '1' => ['value' => 'Plain copy', 'isTruncated' => false, 'isEncodingProblem' => false],
                        '2' => ['value' => '<h2>Welcome</h2><script>bad()</script><p>Rich body</p>', 'isTruncated' => false, 'isEncodingProblem' => false],
                    ],
                ],
            ]], 'plain-preview'],
        ]];

        $result = (new JmapRichMessage)->parse($session, 'e1', 'inbox1', $response);
        self::assertSame('e1', $result['id']);
        self::assertSame('Plain copy', $result['text']);
        self::assertNotNull($result['html']);
        self::assertStringContainsString('<h2>Welcome</h2>', $result['html']);
        self::assertStringNotContainsString('<script', $result['html']);
        self::assertFalse($result['truncated']);
    }

    public function test_sanitizer_allows_safe_https_images_when_enabled(): void
    {
        $dirty = '<div><img src="https://cdn.kmjtechno.com/banner.png" alt="Banner" width="600" onclick="evil()"><img src="http://insecure.invalid/a.png"><img src="javascript:alert(1)"><script>bad()</script></div>';
        $clean = (new JmapSafeHtmlSanitizer)->sanitize($dirty, true);
        self::assertNotNull($clean);
        self::assertStringContainsString('src="https://cdn.kmjtechno.com/banner.png"', $clean);
        self::assertStringContainsString('referrerpolicy="no-referrer"', $clean);
        self::assertStringContainsString('loading="lazy"', $clean);
        self::assertStringNotContainsString('insecure.invalid', $clean);
        self::assertStringNotContainsString('javascript:', $clean);
        self::assertStringNotContainsString('onclick', $clean);
        self::assertStringNotContainsString('<script', $clean);
    }
}
