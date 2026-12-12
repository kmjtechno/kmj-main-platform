<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Mail\LegacyMailSnapshot;
use App\Services\Mail\LegacyMailSnapshotFile;
use Illuminate\Console\Command;
use RuntimeException;
use Throwable;

final class LegacyMailSnapshotCommand extends Command
{
    protected $signature = 'kmj:mail:legacy-snapshot {--confirm=}';

    protected $description = 'Owner-authorized local read-only legacy mail snapshot to inherited root-private descriptor 3';

    public function handle(LegacyMailSnapshot $snapshot, LegacyMailSnapshotFile $publisher): int
    {
        // A root driver must preopen an empty root-owned mode 0600 file and
        // drop to the admitted application identity before invoking PHP.
        // A web request, staging, debug mode or ordinary unprivileged file
        // cannot admit this command. No user-selected output path or owner ID.
        if (PHP_SAPI !== 'cli' || ! app()->environment('production')
            || config('app.debug') !== false
            || explode('.', gethostname() ?: '')[0] !== 'KMJ-elite'
            || $this->option('confirm') !== 'OWNER_EXPORT_LEGACY_MAIL_LOCAL_ONLY') {
            $this->error('KMJ_LEGACY_SNAPSHOT=REFUSED_CONTEXT');

            return self::FAILURE;
        }
        $stream = @fopen('php://fd/3', 'r+b');
        if ($stream === false) {
            $this->error('KMJ_LEGACY_SNAPSHOT=REFUSED_DESCRIPTOR');

            return self::FAILURE;
        }

        try {
            $receipt = $publisher->publish($stream, 0, static function () use ($snapshot): array {
                $ownerId = config('kmj-mail-inbound.owner_id');
                if (! is_int($ownerId) || $ownerId <= 0) {
                    throw new RuntimeException('LEGACY_SNAPSHOT_OWNER_SCOPE');
                }
                $owner = User::query()->find($ownerId);
                if (! $owner instanceof User) {
                    throw new RuntimeException('LEGACY_SNAPSHOT_OWNER_SCOPE');
                }
                $data = $snapshot->capture($owner);
                if ($data['consistency'] !== 'postgres_repeatable_read_only') {
                    throw new RuntimeException('LEGACY_SNAPSHOT_READ_ONLY_REQUIRED');
                }

                return $data;
            });
            $this->line('KMJ_LEGACY_SNAPSHOT_SHA256='.$receipt['sha256']);
            $this->line('KMJ_LEGACY_SNAPSHOT_BYTES='.$receipt['bytes']);
            $this->line('KMJ_LEGACY_SNAPSHOT=LOCAL_EXPORT_ONLY');

            return self::SUCCESS;
        } catch (Throwable) {
            // Never expose message data, file paths, SQL, credentials or
            // untrusted exception text. Partial output is not an admission.
            $this->error('KMJ_LEGACY_SNAPSHOT=REFUSED');

            return self::FAILURE;
        } finally {
            fclose($stream);
        }
    }
}
