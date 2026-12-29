<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Mail\EnterpriseMailTheme;
use App\Services\Mail\ExternalRecipientSet;
use App\Services\Mail\JmapOwnerPilot;
use App\Services\Mail\MailEngineAccessPolicy;
use App\Services\Mail\NativeExternalMailService;
use App\Services\Mail\NativeInboundTextPilot;
use App\Services\Mail\NativeMailService;
use App\Services\Mail\OwnerNativeSmtpSettings;
use App\Services\Mail\PrivateMailHealthReceipt;
use App\Services\Mail\RegistrationMailReadiness;
use App\Services\Mail\WorkforceMailActions;
use App\Services\Mail\WorkforceMailCatalog;
use App\Services\PlatformOwnerAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

final class NativeMailController
{
    public function __construct(
        private readonly NativeMailService $mail,
        private readonly NativeExternalMailService $external,
        private readonly PlatformOwnerAccess $owner,
        private readonly MailEngineAccessPolicy $mailEnginePolicy,
    ) {}

    public function index(Request $request, string $portal): Response
    {
        $user = $this->user($request, $portal);
        $values = $request->validate([
            'folder' => ['sometimes', 'in:inbox,sent,drafts,archive,starred,trash'],
            'q' => ['sometimes', 'nullable', 'string', 'max:80'],
            'message' => ['sometimes', 'integer', 'min:1'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'incoming' => ['sometimes', 'integer', 'min:1'],
        ]);
        $folder = (string) ($values['folder'] ?? 'inbox');
        $search = trim((string) ($values['q'] ?? ''));
        abort_if(isset($values['incoming']) && ($portal !== 'operator' || $folder !== 'inbox' || isset($values['message'])), 404);
        $externalInbox = $portal === 'operator' && $folder === 'inbox' && Schema::hasTable('kmj_mail_external_inbox')
            ? app(NativeInboundTextPilot::class)->inbox((int) $user->getKey(), $search, isset($values['incoming']) ? (int) $values['incoming'] : null)
            : null;
        abort_if(isset($values['incoming']) && $externalInbox === null, 404);
        $thread = isset($values['message']) ? $this->mail->thread($user, (int) $values['message']) : null;
        $mailbox = $this->mail->mailbox($user, $folder, $search, (int) ($values['page'] ?? 1));
        // Folder-specific payloads: do not query or expose Sent records in Inbox.

        return Inertia::render('mail-center', [
            'audience' => $portal === 'operator' ? 'owner' : 'staff',
            'templates' => WorkforceMailCatalog::forAudience($portal === 'operator' ? 'owner' : 'team'),
            'workspaceMode' => 'native_internal',
            'mailbox' => $mailbox,
            'recentSent' => null, // Compatibility only; no cross-folder data.
            'mailMetrics' => $this->mail->summary($user),
            'folder' => $folder,
            'q' => $search,
            'selectedThread' => $thread,
            'selectedMessageId' => isset($values['message']) ? (int) $values['message'] : null,
            'directory' => $this->mail->directory(),
            'staff' => [], // Administrative grant records are only loaded by engineSettings().
            'myUserId' => (int) $user->getKey(),
            'externalMailEnabled' => $this->external->transportEnabled(),
            'externalInbox' => $externalInbox,
            'jmapOwnerInboxEnabled' => $portal === 'operator'
                && config('kmj-mail-engine.pilot_enabled') === true
                && $user->getKey() === config('kmj-mail-engine.pilot_owner_id'),
            'externalInboundPilotConfigured' => $portal === 'operator'
                && config('kmj-mail-inbound.enabled') === true
                && config('kmj-mail-inbound.publish_text') === true
                && (int) config('kmj-mail-inbound.owner_id') === (int) $user->getKey(),
            'externalOutbound' => $this->external->capability($user),
            'attachmentStorageReady' => Schema::hasTable('kmj_mail_draft_attachments'),
            'attachmentIntakeEnabled' => Schema::hasTable('kmj_mail_draft_attachments')
                && config('kmj-mail-attachments.intake_enabled') === true,
            'attachmentExternalDeliveryEnabled' => Schema::hasColumn('kmj_mail_messages', 'attachment_manifest_sha256')
                && config('kmj-mail-attachments.external_delivery_enabled') === true
                && app(OwnerNativeSmtpSettings::class)->activeProfile() === 'loopback',
            'transportCanAttempt' => app(RegistrationMailReadiness::class)->canAttemptDelivery(),
            'testEnabled' => config('services.kmj_workforce_mail.preview_enabled', false) === true,
            'enterpriseTheme' => EnterpriseMailTheme::selected(),
            'enterpriseThemes' => EnterpriseMailTheme::catalog(),
        ]);
    }

    public function engineSettings(Request $request, OwnerNativeSmtpSettings $settings, PrivateMailHealthReceipt $health): Response
    {
        $owner = $this->user($request, 'operator');
        $smtp = $settings->snapshot($owner);
        // Aggregate only: never return staff messages, sender/recipient addresses,
        // or SMTP credentials in the engine administration payload.
        $states = ['queued', 'submitting', 'mta_accepted', 'failed', 'blocked'];
        $queue = null;
        if (Schema::hasColumn('kmj_mail_messages', 'delivery_state')) {
            $observed = DB::table('kmj_mail_messages')
                ->whereIn('delivery_state', $states)
                ->select('delivery_state')
                ->selectRaw('COUNT(*) AS total')
                ->groupBy('delivery_state')
                ->pluck('total', 'delivery_state');
            $queue = [];
            foreach ($states as $state) {
                $queue[$state] = (int) ($observed[$state] ?? 0);
            }
        }

        $attachmentTableReady = Schema::hasTable('kmj_mail_draft_attachments');
        $draftFileCount = 0;
        $draftTotalBytes = 0;
        if ($attachmentTableReady) {
            $stats = DB::table('kmj_mail_draft_attachments')
                ->selectRaw('COUNT(*) AS file_count, COALESCE(SUM(byte_size), 0) AS total_bytes')
                ->first();
            $draftFileCount = (int) ($stats->file_count ?? 0);
            $draftTotalBytes = (int) ($stats->total_bytes ?? 0);
        }

        return Inertia::render('operator-mail-engine', [
            // This is the Platform's persisted submission state, not a native
            // Mail Engine queue or proof of delivery to a recipient.
            'platformSubmissionCounts' => $queue,
            'nativeHealth' => $health->snapshot(),
            'staff' => $this->mail->activeStaff(),
            'legacyTransport' => [
                'active' => $smtp['active'],
                'sender' => $smtp['sender'],
                'loopbackReady' => $smtp['loopback_ready'],
                'brevoReady' => $smtp['brevo_ready'],
            ],
            'attachmentSecurity' => [
                'storageReady' => $attachmentTableReady,
                'intakeEnabled' => $attachmentTableReady && config('kmj-mail-attachments.intake_enabled') === true,
                'externalDeliveryEnabled' => Schema::hasColumn('kmj_mail_messages', 'attachment_manifest_sha256')
                    && config('kmj-mail-attachments.external_delivery_enabled') === true
                    && $smtp['active'] === 'loopback',
                'clamdSocketReady' => file_exists('/var/run/clamav/clamd.ctl'),
                'draftFileCount' => $draftFileCount,
                'draftTotalBytes' => $draftTotalBytes,
            ],
            // Configuration only, not a health or public delivery assertion.
            'ownerJmapPilotConfigured' => config('kmj-mail-engine.pilot_enabled') === true
                && $owner->getKey() === config('kmj-mail-engine.pilot_owner_id'),
        ]);
    }

    public function checkEngineConnection(Request $request, JmapOwnerPilot $pilot): RedirectResponse
    {
        $owner = $this->user($request, 'operator');
        abort_unless($request->except('_token') === [], 422);

        try {
            // Reuse the exact account-bound, read-only pilot transport. Discard
            // all mailbox metadata; the administration screen gets status only.
            $pilot->mailboxes($owner);
        } catch (RuntimeException) {
            return redirect()->to('/operator/mail-engine')->withErrors([
                'connection' => 'Owner JMAP connection unavailable. Verify the scoped pilot configuration.',
            ]);
        }

        return redirect()->to('/operator/mail-engine')->with('status',
            'Owner JMAP account and read-only connection verified. Runtime, restart and public delivery are not verified by this check.');
    }

    public function send(Request $request, string $portal): RedirectResponse
    {
        $user = $this->user($request, $portal);
        $input = $request->validate([
            'recipient_id' => ['required', 'integer', 'min:1'],
            'subject' => ['required', 'string', 'min:1', 'max:180'],
            'body' => ['required', 'string', 'min:1', 'max:12000'],
            'client_key' => ['required', 'uuid'],
            'reply_to_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ]);
        $this->mail->send($user, (int) $input['recipient_id'],
            trim((string) $input['subject']), trim((string) $input['body']),
            (string) $input['client_key'],
            isset($input['reply_to_id']) ? (int) $input['reply_to_id'] : null);

        return redirect()->to('/'.$portal.'/mail?folder=sent')
            ->with('status', 'Delivered to the recipient’s KMJ private inbox. No external email was sent.');
    }

    public function sendExternal(Request $request, string $portal): RedirectResponse
    {
        $user = $this->user($request, $portal);
        $input = $request->validate([
            'recipient_email' => ['required', 'email', 'max:254'],
            'cc_addresses' => ['sometimes', 'array', 'list', 'max:4'],
            'cc_addresses.*' => ['required', 'string', 'email', 'max:254'],
            'bcc_addresses' => ['sometimes', 'array', 'list', 'max:4'],
            'bcc_addresses.*' => ['required', 'string', 'email', 'max:254'],
            'subject' => ['required', 'string', 'min:1', 'max:180'],
            'body' => ['required', 'string', 'min:1', 'max:12000'],
            'client_key' => ['required', 'uuid'],
            'reply_to_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ]);
        $this->external->queue(
            $user,
            (string) $input['recipient_email'],
            (string) $input['subject'],
            (string) $input['body'],
            (string) $input['client_key'],
            isset($input['reply_to_id']) ? (int) $input['reply_to_id'] : null,
            $this->recipientSet($input, true, (string) $input['recipient_email']),
        );

        return redirect()->to('/'.$portal.'/mail?folder=sent')
            ->with('status', 'Queued for KMJ SMTP submission. Mail-server acceptance and recipient inbox delivery are separate statuses.');
    }

    public function draft(Request $request, string $portal): RedirectResponse
    {
        $user = $this->user($request, $portal);
        $input = $request->validate([
            'draft_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'reply_to_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'recipient_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'recipient_type' => ['sometimes', 'in:internal,external'],
            'recipient_email' => ['sometimes', 'nullable', 'email', 'max:254'],
            'cc_addresses' => ['sometimes', 'array', 'list', 'max:4'],
            'cc_addresses.*' => ['required', 'string', 'email', 'max:254'],
            'bcc_addresses' => ['sometimes', 'array', 'list', 'max:4'],
            'bcc_addresses.*' => ['required', 'string', 'email', 'max:254'],
            'subject' => ['present', 'nullable', 'string', 'max:180'],
            'body' => ['present', 'nullable', 'string', 'max:12000'],
        ]);
        $external = ($input['recipient_type'] ?? 'internal') === 'external';
        $set = $this->recipientSet($input, $external, isset($input['recipient_email']) ? (string) $input['recipient_email'] : null);
        if ($external) {
            $this->external->saveDraft(
                $user,
                isset($input['draft_id']) ? (int) $input['draft_id'] : null,
                isset($input['recipient_email']) ? (string) $input['recipient_email'] : null,
                trim((string) $input['subject']),
                (string) $input['body'],
                isset($input['reply_to_id']) ? (int) $input['reply_to_id'] : null,
                $set,
            );
        } else {
            $this->mail->saveDraft($user,
                isset($input['draft_id']) ? (int) $input['draft_id'] : null,
                isset($input['recipient_id']) ? (int) $input['recipient_id'] : null,
                trim((string) $input['subject']), (string) $input['body'],
                isset($input['reply_to_id']) ? (int) $input['reply_to_id'] : null);
        }

        return redirect()->to('/'.$portal.'/mail?folder=drafts')
            ->with('status', 'Draft saved in your private KMJ mailbox.');
    }

    /**
     * Save one private draft without navigating away or sending mail. A stable
     * creation key handles lost responses and the saved revision prevents a
     * second tab from overwriting a more recent draft.
     */
    public function autosaveDraft(Request $request, string $portal): JsonResponse
    {
        $user = $this->user($request, $portal);
        $input = $request->validate([
            'client_key' => ['required', 'uuid'],
            'draft_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'reply_to_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'draft_revision' => ['required_with:draft_id', 'nullable', 'regex:/^[a-f0-9]{64}$/D'],
            'recipient_type' => ['required', 'in:internal,external'],
            'recipient_id' => ['exclude_unless:recipient_type,internal', 'nullable', 'integer', 'min:1'],
            'recipient_email' => ['exclude_unless:recipient_type,external', 'nullable', 'email', 'max:254'],
            'cc_addresses' => ['sometimes', 'array', 'list', 'max:4'],
            'cc_addresses.*' => ['required', 'string', 'email', 'max:254'],
            'bcc_addresses' => ['sometimes', 'array', 'list', 'max:4'],
            'bcc_addresses.*' => ['required', 'string', 'email', 'max:254'],
            'subject' => ['present', 'nullable', 'string', 'max:180'],
            'body' => ['present', 'nullable', 'string', 'max:12000'],
        ]);
        $external = $input['recipient_type'] === 'external';
        $email = $external && isset($input['recipient_email'])
            ? $this->external->normalizeRecipient((string) $input['recipient_email']) : null;
        $set = $this->recipientSet($input, $external, $email);
        $recipient = ! $external && isset($input['recipient_id']) ? (int) $input['recipient_id'] : null;
        $subject = trim((string) $input['subject']);
        $body = (string) $input['body'];
        $draftId = isset($input['draft_id']) ? (int) $input['draft_id'] : null;
        $revision = $input['draft_revision'] ?? null;
        $replyToId = isset($input['reply_to_id']) ? (int) $input['reply_to_id'] : null;
        $key = (string) $input['client_key'];

        $receipt = DB::transaction(function () use ($user, $draftId, $revision, $key, $external, $email, $recipient, $subject, $body, $replyToId, $set): array {
            $id = (int) $user->getKey();
            User::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            $query = DB::table('kmj_mail_messages')->where('mailbox_user_id', $id)
                ->where('sender_user_id', $id);
            $row = ($draftId === null ? $query->where('client_key', $key) : $query->where('id', $draftId))
                ->lockForUpdate()->first();
            abort_if($draftId !== null && $row === null, 404);

            if ($row !== null) {
                abort_unless($row->folder === 'drafts', 409);
                abort_if($external && $row->external_recipient_extras !== null && $set === null, 409);
                if ($replyToId !== null) {
                    abort_unless($row->thread_id === $this->mail->replyThreadId($user, $replyToId, $recipient, $email), 409);
                }
                $current = NativeMailService::draftRevision($row);
                $same = $row->recipient_email === $email
                    && ($row->recipient_user_id === null ? null : (int) $row->recipient_user_id) === $recipient
                    && $row->external_recipient_extras === $set?->storedExtras()
                    && $row->subject === $subject && $row->body === $body;

                if ($same) {
                    // A retry after a lost response must not create or edit
                    // another record, even if the previous revision is stale.
                    return ['draft_id' => (int) $row->id, 'draft_revision' => $current];
                }
                abort_unless(is_string($revision) && hash_equals($current, $revision), 409);
                $draftId = (int) $row->id;
            }

            $savedId = $external
                ? $this->external->saveDraft($user, $draftId, $email, $subject, $body, $replyToId, $set)
                : $this->mail->saveDraft($user, $draftId, $recipient, $subject, $body, $replyToId);
            if ($row === null) {
                DB::table('kmj_mail_messages')->where('mailbox_user_id', $id)
                    ->where('id', $savedId)->where('folder', 'drafts')->update(['client_key' => $key]);
            }
            $saved = DB::table('kmj_mail_messages')->where('mailbox_user_id', $id)
                ->where('id', $savedId)->where('folder', 'drafts')->first();
            abort_if($saved === null, 409);

            return ['draft_id' => $savedId, 'draft_revision' => NativeMailService::draftRevision($saved)];
        });

        return response()->json($receipt, 200, ['Cache-Control' => 'private, no-store, max-age=0']);
    }

    public function sendDraft(Request $request, string $portal, int $message): RedirectResponse
    {
        $user = $this->user($request, $portal);
        // The editor must send the edited draft itself, not create a second
        // message and leave the stale draft in the Drafts folder.
        $external = $request->hasAny(['recipient_type', 'recipient_id', 'recipient_email', 'subject', 'body'])
            ? $this->sendEditedDraft($request, $user, $message)
            : $this->external->isExternalDraft($user, $message);
        if ($external) {
            if (! $request->has('recipient_type')) {
                $this->external->sendDraft($user, $message);
            }

            return redirect()->to('/'.$portal.'/mail?folder=sent')
                ->with('status', 'External draft queued for KMJ mail-server submission. Recipient delivery is not confirmed.');
        }

        if (! $request->has('recipient_type')) {
            $this->mail->sendDraft($user, $message);
        }

        return redirect()->to('/'.$portal.'/mail?folder=sent')
            ->with('status', 'Draft delivered to the recipient’s KMJ private inbox.');
    }

    private function sendEditedDraft(Request $request, User $user, int $message): bool
    {
        $input = $request->validate([
            'recipient_type' => ['required', 'in:internal,external'],
            'recipient_id' => ['exclude_unless:recipient_type,internal', 'required', 'integer', 'min:1'],
            'recipient_email' => ['exclude_unless:recipient_type,external', 'required', 'email', 'max:254'],
            'cc_addresses' => ['sometimes', 'array', 'list', 'max:4'],
            'cc_addresses.*' => ['required', 'string', 'email', 'max:254'],
            'bcc_addresses' => ['sometimes', 'array', 'list', 'max:4'],
            'bcc_addresses.*' => ['required', 'string', 'email', 'max:254'],
            'subject' => ['required', 'string', 'min:1', 'max:180'],
            'body' => ['required', 'string', 'min:1', 'max:12000'],
            'draft_revision' => ['sometimes', 'nullable', 'regex:/^[a-f0-9]{64}$/D'],
            'attachment_manifest' => ['sometimes', 'nullable', 'regex:/^[a-f0-9]{64}$/D'],
            'reply_to_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ]);
        $external = $input['recipient_type'] === 'external';
        $email = $external ? $this->external->normalizeRecipient((string) $input['recipient_email']) : null;
        $set = $this->recipientSet($input, $external, $email);
        $recipient = $external ? null : (int) $input['recipient_id'];
        $subject = trim((string) $input['subject']);
        $body = trim((string) $input['body']);
        abort_if($subject === '' || $body === '', 422);

        $revision = $input['draft_revision'] ?? null;
        $manifest = $input['attachment_manifest'] ?? null;
        abort_if(! $external && $manifest !== null, 422);
        $replyToId = isset($input['reply_to_id']) ? (int) $input['reply_to_id'] : null;
        DB::transaction(function () use ($user, $message, $external, $email, $recipient, $subject, $body, $revision, $replyToId, $set, $manifest): void {
            $id = (int) $user->getKey();
            // Keep the sender-before-message lock order used by external quota
            // and submission. All edits roll back if the send is rejected.
            User::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            $draft = DB::table('kmj_mail_messages')->where('mailbox_user_id', $id)
                ->where('id', $message)->where('sender_user_id', $id)->lockForUpdate()->first();
            abort_if($draft === null, 404);
            abort_if($external && $draft->external_recipient_extras !== null && $set === null, 409);
            if ($replyToId !== null) {
                abort_unless($draft->thread_id === $this->mail->replyThreadId($user, $replyToId, $recipient, $email), 409);
            }
            if ($draft->folder === 'sent') {
                // Identical retry succeeds without another delivery; a changed
                // payload cannot silently become a successful stale send.
                abort_unless($draft->recipient_email === $email
                    && ($draft->recipient_user_id === null ? null : (int) $draft->recipient_user_id) === $recipient
                    && $draft->external_recipient_extras === $set?->storedExtras()
                    && ($draft->attachment_manifest_sha256 ?? null) === $manifest
                    && $draft->subject === $subject && $draft->body === $body, 409);

                return;
            }
            abort_unless($draft->folder === 'drafts', 409);
            abort_if(is_string($revision) && ! hash_equals(NativeMailService::draftRevision($draft), $revision), 409);

            if ($external) {
                $this->external->saveDraft($user, $message, $email, $subject, $body, $replyToId, $set);
                $this->external->sendDraft($user, $message, $manifest);
            } else {
                $this->mail->saveDraft($user, $message, $recipient, $subject, $body, $replyToId);
                $this->mail->sendDraft($user, $message);
            }
        });

        return $external;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function recipientSet(array $input, bool $external, ?string $email): ?ExternalRecipientSet
    {
        $cc = $input['cc_addresses'] ?? [];
        $bcc = $input['bcc_addresses'] ?? [];
        abort_unless(is_array($cc) && is_array($bcc), 422);
        abort_if((! $external || $email === null) && ($cc !== [] || $bcc !== []), 422);
        if (! $external || $email === null) {
            return null;
        }
        if (! array_key_exists('cc_addresses', $input) && ! array_key_exists('bcc_addresses', $input)) {
            return null;
        }
        $set = ExternalRecipientSet::fromAddresses($email, $cc, $bcc);
        abort_if(isset($input['reply_to_id']) && $set->deliveryCount() !== 1, 422);

        return $set;
    }

    public function trash(Request $request, string $portal, int $message): RedirectResponse
    {
        $this->mail->moveToTrash($this->user($request, $portal), $message);

        return redirect()->to('/'.$portal.'/mail?folder=trash')
            ->with('status', 'Message moved to your Trash. Other mailboxes remain unchanged.');
    }

    public function restore(Request $request, string $portal, int $message): RedirectResponse
    {
        $this->mail->moveToTrash($this->user($request, $portal), $message, true);

        return redirect()->to('/'.$portal.'/mail')
            ->with('status', 'Message restored to its previous folder.');
    }

    public function manage(Request $request, string $portal): RedirectResponse
    {
        $user = $this->user($request, $portal);
        $values = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:40'],
            'ids.*' => ['required', 'integer', 'distinct', 'min:1'],
            'action' => ['required', 'in:star,unstar,read,unread,archive,unarchive,trash,restore'],
            'folder' => ['sometimes', 'in:inbox,sent,drafts,archive,starred,trash'],
        ]);
        $count = $this->mail->manage($user, $values['ids'], (string) $values['action']);
        $folder = (string) ($values['folder'] ?? 'inbox');

        return redirect()->to('/'.$portal.'/mail?folder='.$folder)
            ->with('status', $count.' KMJ Mail message(s) updated. Other users’ copies were not changed.');
    }

    public function grantStaff(Request $request): RedirectResponse
    {
        $user = $this->user($request, 'operator');
        $values = $request->validate(['target_user_id' => ['required', 'integer', 'min:1']]);
        $this->mail->grantStaff($user, (int) $values['target_user_id']);

        return redirect()->to($request->routeIs('kmj-mail-engine.*') ? '/operator/mail-engine' : '/operator/mail')
            ->with('status', 'Verified account granted KMJ internal staff-mail access.');
    }

    public function setStaffSenderAlias(Request $request, int $userId): RedirectResponse
    {
        $owner = $this->user($request, 'operator');
        $values = $request->validate([
            'sender_alias' => ['sometimes', 'nullable', 'email', 'max:254'],
        ]);
        $alias = isset($values['sender_alias']) ? (string) $values['sender_alias'] : null;
        $this->external->grantStaffAlias($owner, $userId, $alias);

        return redirect()->to($request->routeIs('kmj-mail-engine.*') ? '/operator/mail-engine' : '/operator/mail')
            ->with('status', $alias === null ? 'Staff sender alias cleared.' : 'Staff sender alias assigned for guarded KMJ domain sending.');
    }

    public function revokeStaff(Request $request, int $userId): RedirectResponse
    {
        $this->mail->revokeStaff($this->user($request, 'operator'), $userId);

        return redirect()->to($request->routeIs('kmj-mail-engine.*') ? '/operator/mail-engine' : '/operator/mail')
            ->with('status', 'KMJ internal staff-mail access revoked.');
    }

    /**
     * Render the actual first-party email views without queuing or sending mail.
     * The preview is private and never accepts caller HTML, URLs or sender identities.
     */
    public function renderHtmlPreview(Request $request, string $portal): JsonResponse
    {
        $user = $this->user($request, $portal);
        $input = $request->validate([
            'mode' => ['required', 'in:catalog,compose'],
            'kind' => ['exclude_unless:mode,catalog', 'required', 'string', 'max:80'],
            'subject' => ['exclude_unless:mode,compose', 'nullable', 'string', 'max:180'],
            'body' => ['exclude_unless:mode,compose', 'nullable', 'string', 'max:12000'],
        ]);

        if ($input['mode'] === 'catalog') {
            $audience = $portal === 'operator' ? 'owner' : 'team';
            $kind = (string) $input['kind'];
            $allowed = array_column(WorkforceMailCatalog::forAudience($audience), 'kind');
            abort_unless(in_array($kind, $allowed, true), 404);
            $message = WorkforceMailCatalog::previewMessage($kind, $audience, 'KMJ colleague');
            $html = view('emails.kmj-transactional', $message->viewData)->render();
            $text = view('emails.kmj-transactional-text', $message->viewData)->render();
        } else {
            $data = [
                'heading' => trim((string) ($input['subject'] ?? '')) ?: 'Your email subject',
                'body' => (string) ($input['body'] ?? ''),
                // A sample identity must never be represented as a live sender.
                'senderAddress' => $this->external->senderAddress($user) ?? 'preview@kmjtechno.invalid',
            ];
            $html = view('emails.kmj-native-outgoing', $data)->render();
            $text = view('emails.kmj-native-outgoing-text', $data)->render();
        }

        return response()->json(['html' => $html, 'text' => $text], 200, [
            'Cache-Control' => 'private, no-store, max-age=0',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function preview(Request $request, string $portal): RedirectResponse
    {
        $user = $this->user($request, $portal);
        app(WorkforceMailActions::class)->previewToSelf($request, $user,
            $portal === 'operator' ? 'owner' : 'team');

        return redirect()->to('/'.$portal.'/mail')
            ->with('status', 'Test email queued for processing; external inbox receipt is not proven.');
    }

    private function user(Request $request, string $portal): User
    {
        abort_unless(in_array($portal, ['operator', 'team'], true), 404);
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        if ($portal === 'operator') {
            $this->owner->require($user);
            // The exact configured owner is the ONLY Mail Engine administrator;
            // the platform-owner flag alone must not unlock mailbox routes.
            $this->mailEnginePolicy->require($user, 'mail.admin');
            // An external customer identity must never act as mail admin,
            // even if its platform-owner flag was set incorrectly.
            abort_if($user->customerProfile()->exists(), 403);
        } else {
            abort_unless($this->mail->staffAllowed($user), 403);
        }

        return $user;
    }
}
