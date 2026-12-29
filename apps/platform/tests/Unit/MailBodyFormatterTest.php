<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Mail\MailBodyFormatter;
use Tests\TestCase;

final class MailBodyFormatterTest extends TestCase
{
    public function test_untrusted_html_is_escaped_and_script_links_are_not_activated(): void
    {
        $body = '<script>alert("x")</script> <img src=x onerror=alert(1)> [run](javascript:alert(1))';
        $html = MailBodyFormatter::toSafeHtml($body);

        self::assertStringContainsString('&lt;script&gt;', $html);
        self::assertStringContainsString('&lt;img', $html);
        self::assertStringNotContainsString('<script', $html);
        self::assertStringNotContainsString('<img', $html);
        self::assertStringNotContainsString('href="javascript:', $html);
        self::assertStringNotContainsString('onerror=', str_replace('&lt;img src=x onerror=alert(1)&gt;', '', $html));
    }

    public function test_valid_https_and_mailto_links_are_escaped_and_safe(): void
    {
        $html = MailBodyFormatter::toSafeHtml(
            '[website](https://kmjtechno.com/?a=1&b=2) [email](mailto:team@example.com)'
        );

        self::assertStringContainsString('href="https://kmjtechno.com/?a=1&amp;b=2"', $html);
        self::assertStringContainsString('href="mailto:team@example.com"', $html);
        self::assertSame(2, substr_count($html, '<a '));
        self::assertSame(2, substr_count($html, 'rel="noopener noreferrer"'));
    }

    public function test_code_span_markers_remain_literal_while_regular_markdown_renders(): void
    {
        $html = MailBodyFormatter::toSafeHtml('`**not bold**` and **bold** and *italic*');

        self::assertStringContainsString('**not bold**</code>', $html);
        self::assertStringContainsString('<strong>bold</strong>', $html);
        self::assertStringContainsString('<em>italic</em>', $html);
        self::assertStringNotContainsString('<strong>not bold</strong>', $html);
    }

    public function test_invalid_accent_is_replaced_with_fixed_safe_color(): void
    {
        $html = MailBodyFormatter::toSafeHtml('[site](https://kmjtechno.com)', '#123456;position:fixed');

        self::assertStringContainsString('color:#b91c1c', $html);
        self::assertStringNotContainsString('position:fixed', $html);
    }

    public function test_lists_and_quotes_handle_crlf_without_unescaped_html(): void
    {
        $html = MailBodyFormatter::toSafeHtml("- item\r\n> quoted <b>unsafe</b>\r\n");

        self::assertStringContainsString('&#8226;', $html);
        self::assertStringContainsString('<blockquote', $html);
        self::assertStringContainsString('&lt;b&gt;unsafe&lt;/b&gt;', $html);
        self::assertStringNotContainsString('<b>unsafe</b>', $html);
    }
}
