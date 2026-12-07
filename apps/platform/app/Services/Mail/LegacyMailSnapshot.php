<?php

declare(strict_types=1);

namespace App\Services\Mail;

use App\Models\User;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Owner-local migration source data only. No HTTP endpoint, mail delivery,
 * file publication, routing change or import authority. Never log the payload.
 * A separately reviewed root host driver must authorize and protect output.
 */
final class LegacyMailSnapshot
{
    private const RECIPIENT = 'info@kmjtechno.com';

    private const MAX_ROWS = 1000;

    private const MAX_MIME = 262144;

    private const MAX_TOTAL = 32 * 1024 * 1024;

    public function __construct(private readonly MailEngineAccessPolicy $access) {}

    /** @return array<string, mixed> Sensitive local snapshot, not a browser response or log record. */
    public function capture(User $owner): array
    {
        $connection = DB::connection();
        $postgres = $connection->getDriverName() === 'pgsql';
        $outermost = $connection->transactionLevel() === 0;
        // RefreshDatabase fixtures may already be inside a transaction. In
        // production there is no fallback to a weaker isolation level.
        $this->require(($postgres && $outermost) || app()->environment('testing'), 'LEGACY_SNAPSHOT_READ_ONLY_REQUIRED');

        return $connection->transaction(function () use ($owner, $postgres, $outermost): array {
            if ($postgres && $outermost) {
                DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY');
                $state = DB::selectOne("SELECT current_setting('transaction_isolation') AS isolation, current_setting('transaction_read_only') AS read_only");
                $this->require($state !== null && $state->isolation === 'repeatable read' && $state->read_only === 'on', 'LEGACY_SNAPSHOT_READ_ONLY_REQUIRED');
            }
            $fresh = User::query()->find($owner->getKey());
            $ownerId = (int) $owner->getKey();
            $this->require($fresh instanceof User && $ownerId > 0
                && $this->access->allows($fresh, 'mail.recover')
                && config('kmj-mail-inbound.owner_id') === $ownerId
                && config('kmj-mail-inbound.recipient') === self::RECIPIENT
                && config('app.timezone') === 'UTC', 'LEGACY_SNAPSHOT_OWNER_SCOPE');

            $originals = $this->readOriginals($ownerId);
            $projections = $this->readProjections($ownerId, $originals);
            $native = $this->readNative($ownerId);

            $foreignOriginals = $this->foreignCount('kmj_mail_inbound_quarantine', $ownerId, count($originals));
            $foreignProjections = $this->foreignCount('kmj_mail_external_inbox', $ownerId, count($projections));
            $foreignNative = $this->foreignCount('kmj_mail_messages', $ownerId, count($native));

            return [
                'schema' => 'KMJ_LEGACY_OWNER_SNAPSHOT_V1',
                'consistency' => $postgres && $outermost ? 'postgres_repeatable_read_only' : 'test_fixture_only',
                'owner_id' => $ownerId,
                'recipient' => self::RECIPIENT,
                'originals' => $originals,
                'projections' => $projections,
                'native_rows' => $native,
                'foreign_original_count' => $foreignOriginals,
                'foreign_projection_count' => $foreignProjections,
                'foreign_native_count' => $foreignNative,
                'production_cutover' => false,
            ];
        }, 1);
    }

    /** @return list<array<string, mixed>> */
    private function readOriginals(int $ownerId): array
    {
        $query = DB::table('kmj_mail_inbound_quarantine')->where('mailbox_user_id', $ownerId);
        $count = $query->count();
        $this->require($count <= self::MAX_ROWS, 'LEGACY_SNAPSHOT_ROW_BOUND');
        $this->require((int) $query->sum('raw_bytes') <= self::MAX_TOTAL, 'LEGACY_SNAPSHOT_BYTE_BOUND');

        $rows = [];
        $total = 0;
        $events = [];
        $digests = [];
        // Use small bounded chunks, never retrieve other users' ciphertext.
        $query->orderBy('id')->chunkById(20, function ($chunk) use (&$rows, &$total, &$events, &$digests, $ownerId): void {
            foreach ($chunk as $row) {
                $event = $this->event($row->event_id);
                $recipient = $this->recipient($row->recipient);
                $length = (int) $row->raw_bytes;
                $digest = $row->raw_sha256;
                $this->require((int) $row->mailbox_user_id === $ownerId
                    && $length > 0 && $length <= self::MAX_MIME
                    && is_string($digest) && preg_match('/\A[a-f0-9]{64}\z/D', $digest) === 1
                    && is_string($row->encrypted_mime) && strlen($row->encrypted_mime) <= 524288,
                    'LEGACY_SNAPSHOT_MIME_INTEGRITY');
                try {
                    $raw = Crypt::decryptString($row->encrypted_mime);
                } catch (Throwable) {
                    // The raw exception can contain sensitive details.
                    throw new RuntimeException('LEGACY_SNAPSHOT_MIME_INTEGRITY');
                }
                $this->require(strlen($raw) === $length && hash_equals($digest, hash('sha256', $raw)), 'LEGACY_SNAPSHOT_MIME_INTEGRITY');
                $key = $recipient.':'.$digest;
                $this->require(! isset($events[$event]) && ! isset($digests[$key]), 'LEGACY_SNAPSHOT_DUPLICATE_ORIGINAL');
                $events[$event] = true;
                $digests[$key] = true;
                $total += $length;
                $this->require($total <= self::MAX_TOTAL && count($rows) < self::MAX_ROWS, 'LEGACY_SNAPSHOT_BYTE_BOUND');
                $rows[] = [
                    'event_id' => $event,
                    'owner_id' => $ownerId,
                    'recipient' => $recipient,
                    'received_at' => $this->timestamp($row->received_at),
                    'raw_sha256' => $digest,
                    'raw_bytes' => $length,
                    'mime_base64' => base64_encode($raw),
                ];
                unset($raw);
            }
        });
        $this->require(count($rows) === $count, 'LEGACY_SNAPSHOT_INVENTORY_CHANGED');

        return $rows;
    }

    /**
     * @param  list<array<string, mixed>>  $originals
     * @return list<array<string, mixed>>
     */
    private function readProjections(int $ownerId, array $originals): array
    {
        $byEvent = array_column($originals, 'recipient', 'event_id');
        $query = DB::table('kmj_mail_external_inbox')->where('mailbox_user_id', $ownerId);
        $count = $query->count();
        $this->require($count <= count($originals), 'LEGACY_SNAPSHOT_PROJECTION_SCOPE');
        if ($byEvent !== []) {
            $this->require(! DB::table('kmj_mail_external_inbox')
                ->where('mailbox_user_id', '!=', $ownerId)
                ->whereIn('event_id', array_keys($byEvent))->exists(), 'LEGACY_SNAPSHOT_PROJECTION_SCOPE');
        }
        // Only event linkage and read flag; do not export the secondary
        // projected message body or reconstruct the original from it.
        $rows = $query->orderBy('id')->get(['event_id', 'recipient_email', 'read_at']);
        $out = [];
        $seen = [];
        foreach ($rows as $row) {
            $event = $this->event($row->event_id);
            $recipient = $this->recipient($row->recipient_email);
            $this->require(isset($byEvent[$event]) && $byEvent[$event] === $recipient
                && ! isset($seen[$event]), 'LEGACY_SNAPSHOT_PROJECTION_SCOPE');
            $seen[$event] = true;
            $out[] = [
                'event_id' => $event,
                'owner_id' => $ownerId,
                'recipient' => $recipient,
                'read_at' => $row->read_at === null ? null : $this->timestamp($row->read_at),
            ];
        }
        $this->require(count($out) === $count, 'LEGACY_SNAPSHOT_INVENTORY_CHANGED');

        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function readNative(int $ownerId): array
    {
        $query = DB::table('kmj_mail_messages')->where('mailbox_user_id', $ownerId);
        $count = $query->count();
        $this->require($count <= self::MAX_ROWS, 'LEGACY_SNAPSHOT_ROW_BOUND');
        $out = [];
        $total = 0;
        $query->select([
            'id', 'mailbox_user_id', 'sender_user_id', 'recipient_user_id', 'thread_id',
            'folder', 'subject', 'body', 'is_starred', 'read_at', 'sent_at', 'created_at',
            'delivery_state', 'recipient_email', 'sender_email',
        ])->orderBy('id')->chunkById(20, function ($chunk) use (&$out, &$total, $ownerId): void {
            foreach ($chunk as $row) {
                $this->require((int) $row->mailbox_user_id === $ownerId
                    && (int) $row->id > 0 && (int) $row->sender_user_id > 0
                    && ($row->recipient_user_id === null || (int) $row->recipient_user_id > 0)
                    && is_string($row->body) && strlen($row->body) <= self::MAX_MIME
                    && is_string($row->subject) && strlen($row->subject) <= 1024,
                    'LEGACY_SNAPSHOT_NATIVE_SCOPE');
                $starred = match ($row->is_starred) {
                    true, 1, '1', 't' => true,
                    false, 0, '0', 'f' => false,
                    default => throw new RuntimeException('LEGACY_SNAPSHOT_NATIVE_FLAG'),
                };
                $entry = [
                    'id' => (int) $row->id,
                    'mailbox_user_id' => $ownerId,
                    'sender_user_id' => (int) $row->sender_user_id,
                    'recipient_user_id' => $row->recipient_user_id === null ? null : (int) $row->recipient_user_id,
                    'thread_id' => $this->event($row->thread_id),
                    'folder' => $row->folder,
                    'subject' => $row->subject,
                    'body' => $row->body,
                    'is_starred' => $starred,
                    'read_at' => $row->read_at === null ? null : $this->timestamp($row->read_at),
                    'sent_at' => $row->sent_at === null ? null : $this->timestamp($row->sent_at),
                    'created_at' => $this->timestamp($row->created_at),
                    'delivery_state' => $row->delivery_state,
                    'recipient_email' => $row->recipient_email,
                    'sender_email' => $row->sender_email,
                ];
                $total += strlen(json_encode($entry, JSON_THROW_ON_ERROR));
                $this->require($total <= self::MAX_TOTAL && count($out) < self::MAX_ROWS, 'LEGACY_SNAPSHOT_BYTE_BOUND');
                $out[] = $entry;
            }
        });
        $this->require(count($out) === $count, 'LEGACY_SNAPSHOT_INVENTORY_CHANGED');

        return $out;
    }

    private function foreignCount(string $table, int $ownerId, int $localCount): int
    {
        $foreign = DB::table($table)->where('mailbox_user_id', '!=', $ownerId)->count();
        $this->require($foreign + $localCount <= self::MAX_ROWS, 'LEGACY_SNAPSHOT_ROW_BOUND');

        return $foreign;
    }

    private function event(mixed $value): string
    {
        $this->require(is_string($value) && preg_match('/\A[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}\z/D', $value) === 1, 'LEGACY_SNAPSHOT_EVENT_ID');

        return $value;
    }

    private function recipient(mixed $value): string
    {
        $this->require(in_array($value, [self::RECIPIENT, 'mail-pilot@kmjtechno.com'], true), 'LEGACY_SNAPSHOT_RECIPIENT_SCOPE');

        return $value;
    }

    private function timestamp(mixed $value): string
    {
        // The database stores UTC. Do not guess an offset or round a
        // nonzero subsecond timestamp into a different original instant.
        $this->require(is_string($value) && preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}(?:\.0{1,6})?\z/D', $value) === 1, 'LEGACY_SNAPSHOT_UTC_TIMESTAMP');
        $stamp = substr($value, 0, 19);
        $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $stamp, new DateTimeZone('UTC'));
        if ($date === false) {
            throw new RuntimeException('LEGACY_SNAPSHOT_UTC_TIMESTAMP');
        }
        $this->require($date->format('Y-m-d H:i:s') === $stamp
            && (int) $date->format('Y') >= 1970 && (int) $date->format('Y') <= 2100,
            'LEGACY_SNAPSHOT_UTC_TIMESTAMP');

        return $date->format('Y-m-d\TH:i:s\Z');
    }

    private function require(bool $condition, string $reason): void
    {
        if (! $condition) {
            throw new RuntimeException($reason);
        }
    }
}
