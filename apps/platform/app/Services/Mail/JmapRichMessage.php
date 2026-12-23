<?php

declare(strict_types=1);

namespace App\Services\Mail;

use UnexpectedValueException;

final class JmapRichMessage
{
    private const MAX_TEXT_BYTES = 32768;

    private const MAX_HTML_BYTES = 131072;

    /**
     * @param  array<string, mixed>  $session
     * @return array<string, mixed>
     */
    public function request(array $session, string $id): array
    {
        $this->identifier($id);
        $account = (new JmapMailboxContract)->primaryMailAccount($session);

        return [
            'using' => ['urn:ietf:params:jmap:core', 'urn:ietf:params:jmap:mail'],
            'methodCalls' => [
                ['Email/get', [
                    'accountId' => $account['accountId'],
                    'ids' => [$id],
                    'properties' => ['id', 'mailboxIds', 'keywords', 'textBody', 'htmlBody', 'bodyValues'],
                    'bodyProperties' => ['partId', 'type'],
                    'fetchTextBodyValues' => true,
                    'fetchHTMLBodyValues' => true,
                    'fetchAllBodyValues' => false,
                    'maxBodyValueBytes' => self::MAX_HTML_BYTES,
                ], 'plain-preview'],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $session
     * @param  array<string, mixed>  $response
     * @return array{id: string, text: ?string, html: ?string, truncated: bool}
     */
    public function parse(array $session, string $id, ?string $mailboxId, array $response, bool $requireFlagged = false): array
    {
        $this->identifier($id);
        if ($mailboxId === null && ! $requireFlagged) {
            throw new UnexpectedValueException('Missing native preview membership.');
        }
        if ($mailboxId !== null) {
            $this->identifier($mailboxId);
        }
        $account = (new JmapMailboxContract)->primaryMailAccount($session);
        $calls = $response['methodResponses'] ?? null;
        if (! is_array($calls) || ! array_is_list($calls) || count($calls) !== 1) {
            throw new UnexpectedValueException('Invalid native message preview.');
        }
        $call = $calls[0];
        if (! is_array($call) || ! array_is_list($call) || count($call) !== 3
            || $call[0] !== 'Email/get' || $call[2] !== 'plain-preview' || ! is_array($call[1])) {
            throw new UnexpectedValueException('Invalid native message preview.');
        }
        $data = $call[1];
        $list = $data['list'] ?? null;
        if (($data['accountId'] ?? null) !== $account['accountId']
            || ! is_string($data['state'] ?? null)
            || ($data['notFound'] ?? null) !== []
            || ! is_array($list) || ! array_is_list($list) || count($list) !== 1
            || ! is_array($list[0])) {
            throw new UnexpectedValueException('Native message changed or unavailable.');
        }

        $entry = $list[0];
        $memberships = $entry['mailboxIds'] ?? null;
        $keywords = $entry['keywords'] ?? null;
        $textParts = $entry['textBody'] ?? [];
        $htmlParts = $entry['htmlBody'] ?? [];
        $values = $entry['bodyValues'] ?? null;
        if (($entry['id'] ?? null) !== $id || ! is_array($memberships)
            || $memberships === [] || ! is_array($keywords)
            || ($mailboxId !== null && ($memberships[$mailboxId] ?? null) !== true)
            || ($requireFlagged && ($keywords['$flagged'] ?? null) !== true)
            || ! is_array($textParts) || ! array_is_list($textParts) || count($textParts) > 32
            || ! is_array($htmlParts) || ! array_is_list($htmlParts) || count($htmlParts) > 32
            || ! is_array($values) || count($values) > 64) {
            throw new UnexpectedValueException('Native message changed or unavailable.');
        }

        $text = '';
        $truncated = false;
        $seenText = [];
        foreach ($textParts as $part) {
            if (! is_array($part) || ! is_string($part['type'] ?? null)) {
                throw new UnexpectedValueException('Invalid native body part.');
            }
            if ($part['type'] !== 'text/plain') {
                continue;
            }
            $partId = $part['partId'] ?? null;
            $this->identifier($partId);
            if (in_array($partId, $seenText, true)) {
                throw new UnexpectedValueException('Duplicate native body part.');
            }
            $seenText[] = $partId;
            $body = $values[$partId] ?? null;
            if (! is_array($body) || ! is_string($body['value'] ?? null)
                || ! is_bool($body['isTruncated'] ?? null)
                || ($body['isEncodingProblem'] ?? null) !== false
                || preg_match('//u', $body['value']) !== 1
                || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $body['value']) === 1) {
                throw new UnexpectedValueException('Invalid native body value.');
            }
            $chunk = $body['value'];
            if (strlen($chunk) > self::MAX_TEXT_BYTES) {
                $chunk = mb_strcut($chunk, 0, self::MAX_TEXT_BYTES, 'UTF-8');
                $truncated = true;
            }
            $next = $text.($text === '' ? '' : "\n\n").$chunk;
            if (strlen($next) > self::MAX_TEXT_BYTES) {
                $truncated = true;

                break;
            }
            $text = $next;
            $truncated = $truncated || $body['isTruncated'];
        }

        $rawHtml = '';
        $seenHtml = [];
        foreach ($htmlParts as $part) {
            if (! is_array($part) || ($part['type'] ?? null) !== 'text/html') {
                continue;
            }
            $partId = $part['partId'] ?? null;
            if (! is_string($partId) || preg_match('/\A[A-Za-z0-9_.-]{1,128}\z/D', $partId) !== 1) {
                continue;
            }
            if (in_array($partId, $seenHtml, true)) {
                continue;
            }
            $seenHtml[] = $partId;
            $body = $values[$partId] ?? null;
            if (! is_array($body) || ! is_string($body['value'] ?? null)
                || ($body['isEncodingProblem'] ?? null) !== false) {
                continue;
            }
            $next = $rawHtml.($rawHtml === '' ? '' : "\n").$body['value'];
            if (strlen($next) > self::MAX_HTML_BYTES) {
                $truncated = true;

                break;
            }
            $rawHtml = $next;
            $truncated = $truncated || (($body['isTruncated'] ?? false) === true);
        }

        $html = $rawHtml !== '' ? (new JmapSafeHtmlSanitizer)->sanitize($rawHtml, true) : null;

        return [
            'id' => $id,
            'text' => $seenText === [] ? null : $text,
            'html' => $html,
            'truncated' => $truncated,
        ];
    }

    private function identifier(mixed $id): void
    {
        if (! is_string($id) || preg_match('/\A[A-Za-z0-9_.-]{1,128}\z/D', $id) !== 1) {
            throw new UnexpectedValueException('Invalid native preview identifier.');
        }
    }
}
