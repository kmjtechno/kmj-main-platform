<?php

declare(strict_types=1);

namespace App\Services\Mail;

use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Clean intake only. Unscanned or infected uploads are never persisted.
 * Clean bytes and filename remain encrypted in private database quarantine
 * until a later reviewed submission/download contract admits them.
 */
final class PrivateDraftAttachmentStore
{
    private const TABLE = 'kmj_mail_draft_attachments';

    private const OWNER_MAX_BYTES = 64 * 1024 * 1024;

    public function __construct(
        private readonly MailEngineAccessPolicy $access,
        private readonly MailAttachmentPolicy $policy,
        private readonly AttachmentVirusScanner $scanner,
    ) {}

    public static function blockUnsupportedSend(int $ownerId, int $messageId): void
    {
        // Previous application schema has no attachment rows. Once migrated,
        // never silently drop a retained file, even if intake is disabled.
        abort_if(Schema::hasTable(self::TABLE) && DB::table(self::TABLE)
            ->where('owner_user_id', $ownerId)->where('message_id', $messageId)->exists(),
            409, 'Remove attachments before sending. Attachment delivery is not yet enabled.');
    }

    /**
     * @return array{id:string,name:string,mime:string,bytes:int,sha256:string,state:string}
     */
    public function add(User $user, int $messageId, string $clientKey, string $name, string $bytes): array
    {
        $this->requireDraft($user, $messageId);
        abort_unless(config('kmj-mail-attachments.intake_enabled') === true, 503, 'Attachment intake is disabled.');
        abort_unless(Str::isUuid($clientKey), 422);

        $meta = $this->policy->inspect($name, $bytes);
        abort_if($meta === null, 422, 'Unsupported attachment type, filename or size.');

        $verdict = $this->scanner->scan($bytes);
        abort_if($verdict === 'infected' || $verdict === 'invalid', 422, 'Attachment was rejected.');
        abort_unless($verdict === 'clean', 503, 'Attachment scanning is unavailable.');

        return DB::transaction(function () use ($user, $messageId, $clientKey, $meta, $bytes): array {
            $ownerId = (int) $user->getKey();
            $actor = User::query()->whereKey($ownerId)->lockForUpdate()->firstOrFail();
            $this->requireDraft($actor, $messageId, true);
            abort_unless(config('kmj-mail-attachments.intake_enabled') === true, 503);

            $scope = DB::table(self::TABLE)->where('owner_user_id', $ownerId);
            $draft = (clone $scope)->where('message_id', $messageId);
            $prior = (clone $draft)->where('client_key', $clientKey)
                ->first(['id', 'encrypted_name', 'mime', 'byte_size', 'sha256']);
            if ($prior !== null) {
                $receipt = $this->receipt($prior);
                abort_unless(hash_equals($receipt['sha256'], $meta['sha256'])
                    && $receipt['name'] === $meta['name'] && $receipt['mime'] === $meta['mime']
                    && $receipt['bytes'] === $meta['bytes'], 409);

                return $receipt;
            }

            abort_unless($this->policy->permitsBatch(
                (int) (clone $draft)->count() + 1,
                (int) (clone $draft)->sum('byte_size') + $meta['bytes'],
            ), 422, 'Attachment count or total size exceeds the draft limit.');
            abort_if((int) (clone $scope)->sum('byte_size') + $meta['bytes'] > self::OWNER_MAX_BYTES,
                422, 'Private draft attachment quota reached.');

            $id = (string) Str::uuid();
            $now = now();
            DB::table(self::TABLE)->insert([
                'id' => $id,
                'message_id' => $messageId,
                'owner_user_id' => $ownerId,
                'client_key' => $clientKey,
                'encrypted_name' => Crypt::encryptString($meta['name']),
                'mime' => $meta['mime'],
                'byte_size' => $meta['bytes'],
                'sha256' => $meta['sha256'],
                'encrypted_bytes' => Crypt::encryptString(base64_encode($bytes)),
                'scanned_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return ['id' => $id, ...$meta, 'state' => 'clean_private'];
        });
    }

    /** @return list<array{id:string,name:string,mime:string,bytes:int,sha256:string,state:string}> */
    public function list(User $user, int $messageId): array
    {
        $this->requireDraft($user, $messageId);

        return array_values(DB::table(self::TABLE)
            ->where('owner_user_id', (int) $user->getKey())->where('message_id', $messageId)
            ->orderBy('created_at')->orderBy('id')
            ->get(['id', 'encrypted_name', 'mime', 'byte_size', 'sha256'])
            ->map(fn (object $row): array => $this->receipt($row))->all());
    }

    /**
     * Return a verified copy for an authorized sender only. No preview, public
     * URL, or storage path is exposed. Rescan the exact bytes before release.
     *
     * @return array{name:string,mime:string,bytes:string}
     */
    public function download(User $user, int $messageId, string $attachmentId): array
    {
        $this->requireDraft($user, $messageId);
        $row = DB::table(self::TABLE)->where('owner_user_id', (int) $user->getKey())
            ->where('message_id', $messageId)->where('id', $attachmentId)->first();
        abort_if($row === null, 404);

        try {
            $name = Crypt::decryptString((string) $row->encrypted_name);
            $bytes = base64_decode(Crypt::decryptString((string) $row->encrypted_bytes), true);
            $meta = is_string($bytes) ? $this->policy->inspect($name, $bytes) : null;
        } catch (Throwable) {
            abort(409, 'Attachment integrity verification failed.');
        }
        abort_unless(is_string($bytes) && $meta !== null
            && hash_equals((string) $row->sha256, $meta['sha256'])
            && (int) $row->byte_size === $meta['bytes']
            && (string) $row->mime === $meta['mime'], 409, 'Attachment integrity verification failed.');

        $verdict = $this->scanner->scan($bytes);
        abort_if($verdict === 'infected' || $verdict === 'invalid', 422, 'Attachment was rejected.');
        abort_unless($verdict === 'clean', 503, 'Attachment scanning is unavailable.');
        // Recheck eligibility after the bounded scan.
        $this->requireDraft($user->fresh() ?? $user, $messageId);
        abort_unless(DB::table(self::TABLE)->where('owner_user_id', (int) $user->getKey())
            ->where('message_id', $messageId)->where('id', $attachmentId)
            ->where('sha256', $meta['sha256'])->exists(), 404);

        return ['name' => $name, 'mime' => $meta['mime'], 'bytes' => $bytes];
    }

    public function remove(User $user, int $messageId, string $attachmentId): void
    {
        DB::transaction(function () use ($user, $messageId, $attachmentId): void {
            $ownerId = (int) $user->getKey();
            $actor = User::query()->whereKey($ownerId)->lockForUpdate()->firstOrFail();
            $this->requireDraft($actor, $messageId, true);
            $removed = DB::table(self::TABLE)->where('owner_user_id', $ownerId)
                ->where('message_id', $messageId)->where('id', $attachmentId)->delete();
            abort_unless($removed === 1, 404);
        });
    }

    private function requireDraft(User $user, int $messageId, bool $lock = false): void
    {
        $this->access->require($user, 'mailbox.send');
        abort_unless(Schema::hasTable(self::TABLE), 503);
        $id = (int) $user->getKey();
        $query = DB::table('kmj_mail_messages')->where('mailbox_user_id', $id)
            ->where('sender_user_id', $id)->where('id', $messageId)->where('folder', 'drafts');
        if ($lock) {
            $query->lockForUpdate();
        }
        abort_if($query->first(['id']) === null, 404);
    }

    /** @return array{id:string,name:string,mime:string,bytes:int,sha256:string,state:string} */
    private function receipt(object $row): array
    {
        $fields = get_object_vars($row);

        return [
            'id' => (string) $fields['id'],
            'name' => Crypt::decryptString((string) $fields['encrypted_name']),
            'mime' => (string) $fields['mime'],
            'bytes' => (int) $fields['byte_size'],
            'sha256' => (string) $fields['sha256'],
            'state' => 'clean_private',
        ];
    }
}
