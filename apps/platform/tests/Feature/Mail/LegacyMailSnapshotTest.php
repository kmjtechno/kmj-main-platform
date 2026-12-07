<?php

declare(strict_types=1);

namespace Tests\Feature\Mail;

use App\Models\User;
use App\Services\Mail\LegacyMailSnapshot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

final class LegacyMailSnapshotTest extends TestCase
{
    use RefreshDatabase;

    private const MIME = "From: sender@example.test\r\nTo: info@kmjtechno.com\r\nSubject: Fixture\r\n\r\nExact original bytes.\r\n";

    public function test_snapshot_retains_originals_and_links_without_exporting_foreign_mail(): void
    {
        $owner = $this->owner();
        $staff = User::factory()->create();
        $event = $this->original($owner, self::MIME);
        $hidden = $this->original($owner, self::MIME.'Unpublished.');
        $this->original($staff, 'Foreign original');
        $this->projection($owner, $event);
        $this->native($owner, 'owner copy');
        $this->native($staff, 'foreign staff content');

        self::assertTrue(class_exists(LegacyMailSnapshot::class), 'Owner-scoped legacy snapshot service is missing');
        $snapshot = app(LegacyMailSnapshot::class)->capture($owner);
        self::assertSame('KMJ_LEGACY_OWNER_SNAPSHOT_V1', $snapshot['schema']);
        self::assertSame($owner->id, $snapshot['owner_id']);
        self::assertSame('info@kmjtechno.com', $snapshot['recipient']);
        self::assertSame(2, count($snapshot['originals']));
        $originals = array_column($snapshot['originals'], null, 'event_id');
        self::assertSame(self::MIME, base64_decode($originals[$event]['mime_base64'], true));
        self::assertSame(hash('sha256', self::MIME), $originals[$event]['raw_sha256']);
        self::assertSame(strlen(self::MIME), $originals[$event]['raw_bytes']);
        self::assertSame('2026-12-06T00:00:00Z', $originals[$event]['received_at']);
        self::assertSame(self::MIME.'Unpublished.', base64_decode($originals[$hidden]['mime_base64'], true));
        self::assertSame([['event_id' => $event, 'owner_id' => $owner->id,
            'recipient' => 'info@kmjtechno.com', 'read_at' => '2026-12-06T00:01:00Z']], $snapshot['projections']);
        self::assertSame('owner copy', $snapshot['native_rows'][0]['body']);
        self::assertSame(1, count($snapshot['native_rows']));
        self::assertSame(1, $snapshot['foreign_original_count']);
        self::assertSame(1, $snapshot['foreign_native_count']);
        self::assertStringNotContainsString('foreign staff content', json_encode($snapshot, JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString(base64_encode('Foreign original'), json_encode($snapshot, JSON_THROW_ON_ERROR));
        self::assertDatabaseCount('kmj_mail_inbound_quarantine', 3);
        self::assertDatabaseCount('kmj_mail_external_inbox', 1);
        self::assertDatabaseCount('kmj_mail_messages', 2);
    }

    public function test_mismatched_owner_or_corrupt_mime_cannot_export(): void
    {
        $owner = $this->owner();
        $event = $this->original($owner, self::MIME);
        self::assertTrue(class_exists(LegacyMailSnapshot::class), 'Owner-scoped legacy snapshot service is missing');
        $service = app(LegacyMailSnapshot::class);
        config(['kmj-super-admin.owner_email' => 'wrong@example.test']);
        try {
            $service->capture($owner);
            self::fail('Mismatched owner was accepted');
        } catch (RuntimeException $error) {
            self::assertSame('LEGACY_SNAPSHOT_OWNER_SCOPE', $error->getMessage());
        }

        config(['kmj-super-admin.owner_email' => $owner->email]);
        DB::table('kmj_mail_inbound_quarantine')->where('event_id', $event)->update(['raw_sha256' => str_repeat('0', 64)]);
        $this->expectExceptionMessage('LEGACY_SNAPSHOT_MIME_INTEGRITY');
        $service->capture($owner);
    }

    public function test_projection_cannot_reference_a_foreign_original(): void
    {
        $owner = $this->owner();
        $staff = User::factory()->create();
        $foreign = $this->original($staff, self::MIME);
        $this->projection($owner, $foreign);
        self::assertTrue(class_exists(LegacyMailSnapshot::class), 'Owner-scoped legacy snapshot service is missing');
        $this->expectExceptionMessage('LEGACY_SNAPSHOT_PROJECTION_SCOPE');
        app(LegacyMailSnapshot::class)->capture($owner);
    }

    private function owner(): User
    {
        $owner = User::factory()->create([
            'email_verified_at' => now(),
            'is_platform_owner' => true,
            'platform_owner_granted_at' => now(),
        ]);
        DB::table('passkeys')->insert([
            'user_id' => $owner->id,
            'name' => 'Legacy snapshot fixture passkey',
            'credential_id' => 'legacy-snapshot-'.Str::uuid(),
            'credential' => '{}',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        config([
            'kmj-super-admin.owner_email' => $owner->email,
            'kmj-mail-inbound.owner_id' => $owner->id,
            'kmj-mail-inbound.recipient' => 'info@kmjtechno.com',
        ]);

        return $owner;
    }

    private function original(User $user, string $raw): string
    {
        $event = (string) Str::uuid();
        DB::table('kmj_mail_inbound_quarantine')->insert([
            'mailbox_user_id' => $user->id,
            'event_id' => $event,
            'recipient' => 'info@kmjtechno.com',
            'raw_sha256' => hash('sha256', $raw),
            'raw_bytes' => strlen($raw),
            'encrypted_envelope_sender' => Crypt::encryptString('sender@example.test'),
            'encrypted_mime' => Crypt::encryptString($raw),
            'received_at' => '2026-12-06 00:00:00',
        ]);

        return $event;
    }

    private function projection(User $owner, string $event): void
    {
        DB::table('kmj_mail_external_inbox')->insert([
            'mailbox_user_id' => $owner->id,
            'event_id' => $event,
            'recipient_email' => 'info@kmjtechno.com',
            'sender_email' => 'sender@example.test',
            'subject' => 'Fixture',
            'body' => 'Fixture body',
            'read_at' => '2026-12-06 00:01:00',
            'created_at' => '2026-12-06 00:00:00',
            'updated_at' => '2026-12-06 00:01:00',
        ]);
    }

    private function native(User $user, string $body): void
    {
        DB::table('kmj_mail_messages')->insert([
            'mailbox_user_id' => $user->id,
            'sender_user_id' => $user->id,
            'recipient_user_id' => null,
            'thread_id' => (string) Str::uuid(),
            'folder' => 'drafts',
            'subject' => 'Fixture draft',
            'body' => $body,
            'is_starred' => true,
            'created_at' => '2026-12-06 00:00:00',
            'updated_at' => '2026-12-06 00:00:00',
        ]);
    }
}
