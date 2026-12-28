<?php

declare(strict_types=1);

namespace App\Services\Mail;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use RuntimeException;
use Throwable;
use UnexpectedValueException;

/**
 * Best-effort JMAP Email/set creator that appends an SMTP-accepted outbound
 * message into the owner's Stalwart Sent mailbox so it appears immediately
 * in the native Sent folder.
 */
final class JmapOwnerSentAppender
{
    private const SESSION = 'https://mail.kmjtechno.com/jmap/session';

    private const MAX_BYTES = 1048576;

    public function __construct(private readonly ?ClientInterface $http = null) {}

    /**
     * @param  list<string>  $cc
     * @param  list<string>  $bcc
     */
    public function append(
        string $expectedUsername,
        #[\SensitiveParameter] string $token,
        string $fromEmail,
        string $toEmail,
        array $cc,
        array $bcc,
        string $subject,
        string $textBody,
        ?string $sentAtIso = null,
    ): ?string {
        $session = $this->authenticatedSession($expectedUsername, $token);
        $contract = new JmapMailboxContract;
        $account = $contract->primaryMailAccount($session);

        $mailboxResponse = $this->request('POST', $account['apiUrl'], $token, $contract->mailboxGet($session));
        $mailboxes = (new JmapMailboxResponse)->parse($session, $mailboxResponse);
        $matches = array_values(array_filter(
            $mailboxes,
            static fn (array $mailbox): bool => $mailbox['role'] === 'sent',
        ));
        if (count($matches) !== 1) {
            throw new RuntimeException('Sent mailbox unavailable.');
        }

        $email = [
            'mailboxIds' => [$matches[0]['id'] => true],
            'keywords' => ['$seen' => true],
            'from' => [['email' => $fromEmail]],
            'to' => [['email' => $toEmail]],
            'subject' => $subject,
            'sentAt' => $sentAtIso ?? gmdate('Y-m-d\TH:i:s\Z'),
            'textBody' => [
                ['partId' => '1', 'type' => 'text/plain'],
            ],
            'bodyValues' => [
                '1' => [
                    'value' => $textBody,
                    'isEncodingProblem' => false,
                    'isTruncated' => false,
                ],
            ],
        ];

        if ($cc !== []) {
            $email['cc'] = array_map(static fn (string $addr): array => ['email' => $addr], $cc);
        }
        if ($bcc !== []) {
            $email['bcc'] = array_map(static fn (string $addr): array => ['email' => $addr], $bcc);
        }

        $payload = [
            'using' => ['urn:ietf:params:jmap:core', 'urn:ietf:params:jmap:mail'],
            'methodCalls' => [
                [
                    'Email/set',
                    [
                        'accountId' => $account['accountId'],
                        'create' => [
                            'sent-copy' => $email,
                        ],
                    ],
                    'append-sent',
                ],
            ],
        ];

        $response = $this->request('POST', $account['apiUrl'], $token, $payload);
        $calls = $response['methodResponses'] ?? null;
        if (! is_array($calls) || ! array_is_list($calls) || count($calls) !== 1) {
            return null;
        }
        $call = $calls[0];
        if (! is_array($call) || ($call[0] ?? null) !== 'Email/set' || ($call[2] ?? null) !== 'append-sent') {
            return null;
        }
        $created = $call[1]['created']['sent-copy']['id'] ?? null;

        return is_string($created) && $created !== '' ? $created : null;
    }

    /** @return array<string, mixed> */
    private function authenticatedSession(string $expectedUsername, #[\SensitiveParameter] string $token): array
    {
        if ($expectedUsername === '' || strlen($expectedUsername) > 320
            || preg_match('/[\x00-\x1F\x7F]/', $expectedUsername) === 1
            || preg_match('/\A[A-Za-z0-9._~+\/-]{1,4096}=*\z/D', $token) !== 1
            || strlen($token) > 4096) {
            throw new UnexpectedValueException('Invalid KMJ mailbox credential binding.');
        }

        $session = $this->request('GET', self::SESSION, $token);
        if (($session['username'] ?? null) !== $expectedUsername) {
            throw new UnexpectedValueException('KMJ mailbox identity mismatch.');
        }

        return $session;
    }

    /**
     * @param  array<string, mixed>|null  $payload
     * @return array<string, mixed>
     */
    private function request(string $method, string $url, #[\SensitiveParameter] string $token, ?array $payload = null): array
    {
        try {
            $options = [
                'headers' => ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'],
                'allow_redirects' => false,
                'http_errors' => false,
                'verify' => true,
                'stream' => true,
                'connect_timeout' => 5,
                'timeout' => 15,
                'read_timeout' => 5,
                'decode_content' => false,
            ];
            if ($payload !== null) {
                $options['json'] = $payload;
            }

            $response = ($this->http ?? new Client)->request($method, $url, $options);
            $body = $response->getBody();

            try {
                $contentType = strtolower(trim(explode(';', $response->getHeaderLine('Content-Type'), 2)[0]));
                if ($response->getStatusCode() !== 200 || $contentType !== 'application/json'
                    || ($body->getSize() !== null && $body->getSize() > self::MAX_BYTES)) {
                    throw new RuntimeException('Invalid KMJ mail HTTP response.');
                }

                $raw = '';
                $deadline = hrtime(true) + 15_000_000_000;
                while (! $body->eof()) {
                    $chunk = $body->read(min(8192, self::MAX_BYTES + 1 - strlen($raw)));
                    if ($chunk === '' || hrtime(true) > $deadline) {
                        throw new RuntimeException('Incomplete KMJ mail response.');
                    }
                    $raw .= $chunk;
                    if (strlen($raw) > self::MAX_BYTES) {
                        throw new RuntimeException('KMJ mail response exceeded limit.');
                    }
                }

                $decoded = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
                if (! is_array($decoded) || array_is_list($decoded)) {
                    throw new RuntimeException('Invalid KMJ mail response document.');
                }

                /** @var array<string, mixed> $decoded */
                return $decoded;
            } finally {
                $body->close();
            }
        } catch (Throwable) {
            throw new RuntimeException('KMJ mail sent-copy transport unavailable.');
        }
    }
}
