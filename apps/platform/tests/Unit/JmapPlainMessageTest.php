<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Mail\JmapPlainMessage;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

final class JmapPlainMessageTest extends TestCase
{
    public function test_plain_preview_never_requests_html_or_attachments(): void
    {
        $call = (new JmapPlainMessage)->request($this->session(), 'e1')['methodCalls'][0];
        self::assertSame('Email/get', $call[0]);
        self::assertSame('a1', $call[1]['accountId']);
        self::assertSame(['e1'], $call[1]['ids']);
        self::assertFalse($call[1]['fetchHTMLBodyValues']);
        self::assertFalse($call[1]['fetchAllBodyValues']);
        self::assertSame(32768, $call[1]['maxBodyValueBytes']);
        self::assertSame(['id', 'mailboxIds', 'keywords', 'textBody', 'bodyValues'], $call[1]['properties']);
    }

    public function test_only_plain_text_is_returned_and_truncation_is_explicit(): void
    {
        $result = (new JmapPlainMessage)->parse($this->session(), 'e1', 'inbox1', $this->response());
        self::assertSame(['id' => 'e1', 'text' => 'Synthetic plain message', 'truncated' => true], $result);
    }

    public function test_starred_preview_requires_actual_server_flag_and_membership(): void
    {
        $ok = $this->response();
        $ok['methodResponses'][0][1]['list'][0]['keywords'] = ['$flagged' => true];
        $result = (new JmapPlainMessage)->parse($this->session(), 'e1', null, $ok, true);
        self::assertSame('Synthetic plain message', $result['text']);

        $unflagged = $ok;
        $unflagged['methodResponses'][0][1]['list'][0]['keywords'] = [];
        $unfiled = $ok;
        $unfiled['methodResponses'][0][1]['list'][0]['mailboxIds'] = [];
        foreach ([$unflagged, $unfiled] as $bad) {
            try {
                (new JmapPlainMessage)->parse($this->session(), 'e1', null, $bad, true);
                self::fail('Unflagged or unfiled message accepted.');
            } catch (UnexpectedValueException) {
                self::assertTrue(true);
            }
        }
    }

    public function test_foreign_account_moved_message_or_invalid_body_fails_closed(): void
    {
        $foreign = $this->response();
        $foreign['methodResponses'][0][1]['accountId'] = 'foreign';
        $moved = $this->response();
        $moved['methodResponses'][0][1]['list'][0]['mailboxIds'] = ['sent1' => true];
        $invalid = $this->response();
        $invalid['methodResponses'][0][1]['list'][0]['bodyValues']['1']['isEncodingProblem'] = true;

        foreach ([$foreign, $moved, $invalid] as $response) {
            try {
                (new JmapPlainMessage)->parse($this->session(), 'e1', 'inbox1', $response);
                self::fail('Invalid preview accepted.');
            } catch (UnexpectedValueException) {
                self::assertTrue(true);
            }
        }
    }

    /** @return array<string, mixed> */
    private function session(): array
    {
        $mail = 'urn:ietf:params:jmap:mail';

        return [
            'apiUrl' => 'https://mail.kmjtechno.com/jmap/',
            'capabilities' => ['urn:ietf:params:jmap:core' => [], $mail => []],
            'primaryAccounts' => [$mail => 'a1'],
            'accounts' => ['a1' => ['isPersonal' => true, 'accountCapabilities' => [$mail => []]]],
        ];
    }

    /** @return array<string, mixed> */
    private function response(): array
    {
        return ['methodResponses' => [
            ['Email/get', ['accountId' => 'a1', 'state' => 's1', 'notFound' => [], 'list' => [
                [
                    'id' => 'e1',
                    'mailboxIds' => ['inbox1' => true],
                    'keywords' => [],
                    'textBody' => [
                        ['partId' => '1', 'type' => 'text/plain'],
                        ['partId' => '2', 'type' => 'text/html'],
                    ],
                    'bodyValues' => [
                        '1' => ['value' => 'Synthetic plain message', 'isTruncated' => true, 'isEncodingProblem' => false],
                        '2' => ['value' => '<img src="https://example.invalid/tracker">', 'isTruncated' => false, 'isEncodingProblem' => false],
                    ],
                ],
            ]], 'plain-preview'],
        ]];
    }
}
