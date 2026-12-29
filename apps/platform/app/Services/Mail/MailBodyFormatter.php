<?php

declare(strict_types=1);

namespace App\Services\Mail;

/**
 * Zero-XSS safe subset renderer for KMJ outgoing branded HTML emails.
 *
 * Every character is HTML-escaped BEFORE any formatting tags are applied.
 * Only strictly validated https://, http://, and mailto: URLs become links.
 */
final class MailBodyFormatter
{
    public static function toSafeHtml(string $body, string $accentColor = '#b91c1c'): string
    {
        $accent = preg_match('/^#[0-9a-fA-F]{6}$/', $accentColor) === 1
            ? $accentColor
            : '#b91c1c';

        $normalized = str_replace(["\r\n", "\r"], "\n", $body);
        $lines = explode("\n", $normalized);
        $html = [];

        foreach ($lines as $line) {
            if (preg_match('/^\s*>\s?(.*)$/', $line, $quoteMatch) === 1) {
                $inner = self::formatInline($quoteMatch[1], $accent);
                $html[] = '<blockquote style="margin:8px 0;padding:8px 14px;border-left:3px solid '.$accent.';background:#f8fafc;color:#334155;">'.$inner.'</blockquote>';

                continue;
            }

            if (preg_match('/^\s*[-*•]\s+(.*)$/', $line, $bulletMatch) === 1) {
                $inner = self::formatInline($bulletMatch[1], $accent);
                $html[] = '<div style="margin:2px 0;padding-left:18px;text-indent:-12px;">&#8226;&nbsp;&nbsp;'.$inner.'</div>';

                continue;
            }

            if (preg_match('/^\s*(\d{1,3})\.\s+(.*)$/', $line, $numMatch) === 1) {
                $inner = self::formatInline($numMatch[2], $accent);
                $html[] = '<div style="margin:2px 0;padding-left:22px;text-indent:-18px;">'.$numMatch[1].'.&nbsp;'.$inner.'</div>';

                continue;
            }

            if (trim($line) === '') {
                $html[] = '<div style="height:12px;line-height:12px;font-size:1px;">&nbsp;</div>';

                continue;
            }

            $html[] = '<div>'.self::formatInline($line, $accent).'</div>';
        }

        return implode("\n", $html);
    }

    private static function formatInline(string $text, string $accent): string
    {
        $escaped = e($text);

        // Protect inline code spans first so markers inside code stay literal.
        $codeSpans = [];
        $escaped = (string) preg_replace_callback(
            '/`([^`\n]{1,300})`/',
            static function (array $m) use (&$codeSpans): string {
                $token = "\x00KMJCODE".count($codeSpans)."\x00";
                $codeSpans[] = '<code style="background:#f1f5f9;border:1px solid #e2e8f0;border-radius:4px;padding:1px 5px;font-family:Consolas,Menlo,monospace;font-size:14px;color:#0f172a;">'.$m[1].'</code>';

                return $token;
            },
            $escaped,
        );

        // Markdown links: [label](url) — strictly allow https://, http://, mailto:.
        $escaped = (string) preg_replace_callback(
            '/\[([^\]\n]{1,200})\]\((https?:\/\/[^\s\)\<\>]{1,500}|mailto:[^\s\)\<\>]{3,254})\)/i',
            static function (array $m) use ($accent): string {
                $label = $m[1];
                $url = $m[2];

                return '<a href="'.$url.'" target="_blank" rel="noopener noreferrer" style="color:'.$accent.';text-decoration:underline;">'.$label.'</a>';
            },
            $escaped,
        );

        // Bold **text**
        $escaped = (string) preg_replace(
            '/\*\*([^*\n]{1,300})\*\*/',
            '<strong>$1</strong>',
            $escaped,
        );

        // Italic *text*
        $escaped = (string) preg_replace(
            '/(?<!\*)\*([^*\n]{1,300})\*(?!\*)/',
            '<em>$1</em>',
            $escaped,
        );

        // Restore protected inline code spans.
        foreach ($codeSpans as $index => $snippet) {
            $escaped = str_replace("\x00KMJCODE".$index."\x00", $snippet, $escaped);
        }

        return $escaped;
    }
}
