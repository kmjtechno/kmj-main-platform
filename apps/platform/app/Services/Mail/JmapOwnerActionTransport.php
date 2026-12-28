<?php

declare(strict_types=1);

namespace App\Services\Mail;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use RuntimeException;
use Throwable;
use UnexpectedValueException;

/**
 * Owner-only JMAP Email/set action transport. Never accepts mailbox IDs or
 * arbitrary endpoints from browser input; resolves role IDs server-side.
 */
final class JmapOwnerActionTransport
{
    public const ACTIONS = [
        'mark_read',
        'mark_unread',
        'star',
        'unstar',
        'archive',
        'trash',
        'spam',
        'restore',
        'delete_forever',
    ];

    private const SESSION = 'https://mail.kmjtechno.com/jmap/session';

    private const MAX_BYTES = 1048576;

    private const MAX_BATCH = 40;

    public function __construct(private readonly ?ClientInterface $http = null) {}

    /**
     * @param  list<string>  $ids
     * @return array{action: string, updated: list<string>, destroyed: list<string>, failed: list<string>}
     */
    public function apply(
        string $expectedUsername,
        #[\SensitiveParameter] string $token,
        string $action,
        string $folder,
        array $ids,
    ): array {
        if (! in_array($action, self::ACTIONS, true)
            || ! in_array($folder, JmapInboxQuery::FOLDERS, true)
            || $ids === [] || count($ids) > self::MAX_BATCH) {
            throw new UnexpectedValueException('Invalid KMJ mail action request.');
        }

        if ($action === 'delete_forever' && $folder !== 'trash') {
            throw new UnexpectedValueException('Permanent delete is only allowed inside Trash.');
        }

        $validatedIds = [];
        foreach ($ids as $id) {
            if (preg_match('/\A[A-Za-z0-9_-]{1,128}\z/D', $id) !== 1
                || in_array($id, $validatedIds, true)) {
                throw new UnexpectedValueException('Invalid KMJ message identifier.');
            }
            $validatedIds[] = $id;
        }

        $session = $this->authenticatedSession($expectedUsername, $token);
        $contract = new JmapMailboxContract;
        $account = $contract->primaryMailAccount($session);

        $setArgs = ['accountId' => $account['accountId']];
        if ($action === 'delete_forever') {
            $setArgs['destroy'] = $validatedIds;
        } else {
            $patch = match ($action) {
                'mark_read' => ['keywords/$seen' => true],
                'mark_unread' => ['keywords/$seen' => null],
                'star' => ['keywords/$flagged' => true],
                'unstar' => ['keywords/$flagged' => null],
                'archive', 'trash', 'spam', 'restore' => $this->movePatch($session, $account['apiUrl'], $token, $contract, $action),
            };

            $updates = [];
            foreach ($validatedIds as $id) {
                $updates[$id] = $patch;
            }
            $setArgs['update'] = $updates;
        }

        $payload = [
            'using' => ['urn:ietf:params:jmap:core', 'urn:ietf:params:jmap:mail'],
            'methodCalls' => [
                ['Email/set', $setArgs, 'owner-action'],
            ],
        ];

        $response = $this->request('POST', $account['apiUrl'], $token, $payload);

        return $this->parseResponse($account['accountId'], $action, $validatedIds, $response);
    }

    /**
     * @param  array<string, mixed>  $session
     * @return array<string, mixed>
     */
    private function movePatch(
        array $session,
        string $apiUrl,
        #[\SensitiveParameter] string $token,
        JmapMailboxContract $contract,
        string $action,
    ): array {
        $targetRole = match ($action) {
            'archive' => 'archive',
            'trash' => 'trash',
            'spam' => 'junk',
            'restore' => 'inbox',
            default => throw new UnexpectedValueException('Invalid move target.'),
        };

        $mailboxResponse = $this->request('POST', $apiUrl, $token, $contract->mailboxGet($session));
        $mailboxes = (new JmapMailboxResponse)->parse($session, $mailboxResponse);
        $matches = array_values(array_filter(
            $mailboxes,
            static fn (array $mailbox): bool => $mailbox['role'] === $targetRole,
        ));
        if (count($matches) !== 1) {
            throw new RuntimeException('Target KMJ mailbox folder unavailable.');
        }

        return ['mailboxIds' => [$matches[0]['id'] => true]];
    }

    /**
     * @param  list<string>  $expectedIds
     * @param  array<string, mixed>  $response
     * @return array{action: string, updated: list<string>, destroyed: list<string>, failed: list<string>}
     */
    private function parseResponse(string $accountId, string $action, array $expectedIds, array $response): array
    {
        $calls = $response['methodResponses'] ?? null;
        if (! is_array($calls) || ! array_is_list($calls) || count($calls) !== 1) {
            throw new RuntimeException('Invalid KMJ action response.');
        }

        $call = $calls[0];
        if (! is_array($call) || ! array_is_list($call) || count($call) !== 3
            || $call[0] !== 'Email/set' || $call[2] !== 'owner-action' || ! is_array($call[1])) {
            throw new RuntimeException('Invalid KMJ action method response.');
        }

        $data = $call[1];
        if (($data['accountId'] ?? null) !== $accountId) {
            throw new RuntimeException('KMJ action account mismatch.');
        }

        $updated = [];
        $destroyed = [];
        $failed = [];

        if ($action === 'delete_forever') {
            $rawDestroyed = $data['destroyed'] ?? [];
            if (is_array($rawDestroyed) && array_is_list($rawDestroyed)) {
                foreach ($rawDestroyed as $id) {
                    if (is_string($id) && in_array($id, $expectedIds, true)) {
                        $destroyed[] = $id;
                    }
                }
            }
            $notDestroyed = $data['notDestroyed'] ?? [];
            if (is_array($notDestroyed)) {
                foreach (array_keys($notDestroyed) as $id) {
                    if (is_string($id) && in_array($id, $expectedIds, true)) {
                        $failed[] = $id;
                    }
                }
            }
        } else {
            $rawUpdated = $data['updated'] ?? [];
            if (is_array($rawUpdated)) {
                foreach (array_keys($rawUpdated) as $id) {
                    if (is_string($id) && in_array($id, $expectedIds, true)) {
                        $updated[] = $id;
                    }
                }
            }
            $notUpdated = $data['notUpdated'] ?? [];
            if (is_array($notUpdated)) {
                foreach (array_keys($notUpdated) as $id) {
                    if (is_string($id) && in_array($id, $expectedIds, true)) {
                        $failed[] = $id;
                    }
                }
            }
        }

        return [
            'action' => $action,
            'updated' => $updated,
            'destroyed' => $destroyed,
            'failed' => $failed,
        ];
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
            throw new RuntimeException('KMJ mail action transport unavailable.');
        }
    }
}
