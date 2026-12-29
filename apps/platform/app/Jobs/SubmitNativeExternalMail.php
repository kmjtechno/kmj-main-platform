<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Mail\NativeExternalMailMessage;
use App\Models\OperatorActionAudit;
use App\Models\User;
use App\Services\Mail\ExternalRecipientSet;
use App\Services\Mail\JmapOwnerSentAppender;
use App\Services\Mail\NativeExternalMailService;
use App\Services\Mail\OwnerNativeSmtpSettings;
use App\Services\Mail\PrivateDraftAttachmentStore;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Submit a single, owner-authorized outbound email to local Elite Postfix.
 *
 * No automatic retry after the transport attempt begins: if PHP dies after
 * Postfix accepts but before our status update, the state remains
 * "submitting" (unknown) rather than sending a duplicate.
 */
final class SubmitNativeExternalMail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(public readonly int $messageId) {}

    public function handle(NativeExternalMailService $policy): void
    {
        $message = DB::table('kmj_mail_messages')
            ->where('id', $this->messageId)
            ->where('folder', 'sent')
            ->where('delivery_state', 'queued')
            ->whereNotNull('recipient_email')
            ->first();

        if ($message === null) {
            return;
        }

        $actor = User::query()->whereKey((int) $message->sender_user_id)->first();
        if (! $actor instanceof User
            || ! is_string($message->sender_email)
            || ! $policy->senderStillAuthorized($actor, $message->sender_email)) {
            $this->transition('queued', 'blocked', 'authorization_lost');

            return;
        }

        // Revalidate the immutable sender-private envelope before any transport.
        try {
            $recipients = ExternalRecipientSet::fromStored((string) $message->recipient_email, $message->external_recipient_extras);
        } catch (Throwable) {
            $this->transition('queued', 'blocked', 'recipient_metadata_invalid');

            return;
        }

        try {
            $files = app(PrivateDraftAttachmentStore::class)->submissionFiles($actor, $this->messageId, $message->attachment_manifest_sha256 ?? null);
        } catch (Throwable) {
            $this->transition('queued', 'blocked', 'attachment_verification_failed');

            return;
        }

        // Scanning can take time. Recheck the live sender authorization before claiming.
        $fresh = $actor->fresh();
        if (! $fresh instanceof User || ! $policy->senderStillAuthorized($fresh, $message->sender_email)) {
            $this->transition('queued', 'blocked', 'authorization_lost');

            return;
        }
        $settings = app(OwnerNativeSmtpSettings::class);
        $profile = (string) ($message->native_smtp_profile ?? 'loopback');
        $mailer = $settings->mailer($profile);
        if ($mailer === null || $settings->activeProfile() !== $profile
            || ($files !== [] && ($profile !== 'loopback' || config('kmj-mail-attachments.external_delivery_enabled') !== true))) {
            $this->transition('queued', 'blocked', 'smtp_profile_changed');

            return;
        }

        // One worker claims this message, preventing competing queue jobs from
        // sending twice. A crash after this point needs manual reconciliation.
        $claimed = DB::table('kmj_mail_messages')
            ->where('id', $this->messageId)->where('folder', 'sent')->where('delivery_state', 'queued')
            ->update([
                'delivery_state' => 'submitting',
                'transport_attempted_at' => now(),
                'updated_at' => now(),
            ]);
        if ($claimed !== 1) {
            return;
        }

        try {
            // Never silently reroute a queued message to another provider.
            // Only the exact pinned, currently authorized profile is used.
            $receipt = $settings->send($profile, (string) $message->recipient_email, new NativeExternalMailMessage(
                (string) $message->subject,
                (string) $message->body,
                (string) $message->sender_email,
                $recipients,
                $files,
            ));
        } catch (Throwable) {
            // An SMTP exception may occur AFTER DATA was accepted but before
            // the client observed its final 250 reply. Marking this as failed
            // would invite a duplicate on retry. Leave the claimed state
            // non-retryable and require a human to reconcile the MTA queue,
            // external recipient and signed delivery evidence.
            DB::table('kmj_mail_messages')->where('id', $this->messageId)
                ->where('delivery_state', 'submitting')
                ->update([
                    'delivery_error_code' => 'transport_outcome_unknown',
                    'updated_at' => now(),
                ]);
            $this->audit((int) $message->sender_user_id, 'kmj_mail_transport_uncertain', 'manual_reconciliation_required');

            return;
        }

        // A canceled Laravel MessageSending event can return no receipt
        // without throwing. That definitive no-submission outcome is safe
        // to classify as a failed transport attempt.
        if ($receipt === null) {
            $this->transition('submitting', 'failed', 'transport_receipt_missing');
            $this->audit((int) $message->sender_user_id, 'kmj_mail_transport_failed', 'failed');

            return;
        }

        // This means SMTP transport acceptance, NOT recipient delivery.
        $accepted = DB::table('kmj_mail_messages')->where('id', $this->messageId)
            ->where('delivery_state', 'submitting')
            ->update([
                'delivery_state' => 'mta_accepted',
                'transport_accepted_at' => now(),
                'updated_at' => now(),
            ]);
        if ($accepted !== 1) {
            // A concurrent status change must not be recorded as a confirmed
            // MTA acceptance by this worker. Preserve the existing state and
            // require reconciliation of the already-sent transport outcome.
            $this->audit((int) $message->sender_user_id, 'kmj_mail_transport_uncertain', 'manual_reconciliation_required');

            return;
        }
        $this->audit((int) $message->sender_user_id, 'kmj_mail_mta_accepted', 'accepted');
        $this->appendSentCopy(
            (string) $message->sender_email,
            $recipients,
            (string) $message->subject,
            (string) $message->body,
        );
    }

    private function appendSentCopy(
        string $senderEmail,
        ExternalRecipientSet $recipients,
        string $subject,
        string $body,
    ): void {
        if (config('kmj-mail-engine.pilot_enabled') !== true) {
            return;
        }
        $username = config('kmj-mail-engine.pilot_username');
        $token = config('kmj-mail-engine.pilot_access_token');
        if (! is_string($username) || ! is_string($token) || $token === ''
            || strtolower($username) !== strtolower($senderEmail)) {
            return;
        }
        try {
            app(JmapOwnerSentAppender::class)->append(
                $username,
                $token,
                $senderEmail,
                $recipients->to,
                $recipients->cc,
                $recipients->bcc,
                $subject,
                $body,
                gmdate('Y-m-d\TH:i:s\Z'),
            );
        } catch (Throwable) {
            // Best-effort JMAP Sent sync must never alter confirmed SMTP acceptance.
        }
    }

    private function transition(string $from, string $to, string $reason): void
    {
        DB::table('kmj_mail_messages')->where('id', $this->messageId)
            ->where('delivery_state', $from)
            ->update([
                'delivery_state' => $to,
                'delivery_error_code' => $reason,
                'updated_at' => now(),
            ]);
    }

    private function audit(int $userId, string $action, string $outcome): void
    {
        OperatorActionAudit::query()->create([
            'actor_user_id' => $userId,
            'action' => $action,
            'outcome' => $outcome,
            'metadata' => ['message_id' => $this->messageId],
        ]);
    }
}
