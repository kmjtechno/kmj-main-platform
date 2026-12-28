<?php

declare(strict_types=1);

use App\Http\Controllers\JmapOwnerInboxController;
use App\Http\Controllers\JmapOwnerMessageActionController;
use App\Http\Controllers\NativeMailAiController;
use App\Http\Controllers\NativeMailAttachmentController;
use App\Http\Controllers\NativeMailController;
use App\Http\Controllers\OwnerNativeSmtpController;
use Illuminate\Support\Facades\Route;

/*
 * KMJ native mail — no Gmail connector, no arbitrary SMTP endpoint;\n * external submission is guarded through existing local Elite Postfix.
 * Only verified passkey Platform Owners and explicitly granted KMJ staff.
 * Staff membership is a separate owner-controlled allowlist, NOT a customer
 * organization membership or arbitrary login.
 */
Route::middleware(['auth', 'verified', 'password.confirm'])->group(function (): void {
    Route::get('{portal}/mail', [NativeMailController::class, 'index'])
        ->whereIn('portal', ['operator', 'team'])
        ->name('kmj-mail.index');
    Route::post('{portal}/mail/send', [NativeMailController::class, 'send'])
        ->whereIn('portal', ['operator', 'team'])
        ->middleware('throttle:6,1')
        ->name('kmj-mail.send');
    Route::post('{portal}/mail/send-external', [NativeMailController::class, 'sendExternal'])
        ->whereIn('portal', ['operator', 'team'])
        ->middleware('throttle:5,1')
        ->name('kmj-mail.send-external');

    Route::post('{portal}/mail/drafts', [NativeMailController::class, 'draft'])
        ->whereIn('portal', ['operator', 'team'])
        ->middleware('throttle:15,1')
        ->name('kmj-mail.draft');
    Route::post('{portal}/mail/drafts/autosave', [NativeMailController::class, 'autosaveDraft'])
        ->whereIn('portal', ['operator', 'team'])
        ->middleware('throttle:15,1,kmj-mail-autosave')
        ->name('kmj-mail.draft-autosave');
    Route::post('{portal}/mail/drafts/{message}/send', [NativeMailController::class, 'sendDraft'])
        ->whereIn('portal', ['operator', 'team'])
        ->whereNumber('message')
        ->middleware('throttle:6,1')
        ->name('kmj-mail.draft-send');
    Route::get('{portal}/mail/messages/{message}/attachments', [NativeMailAttachmentController::class, 'submittedIndex'])
        ->whereIn('portal', ['operator', 'team'])->whereNumber('message')
        ->middleware('throttle:20,1,kmj-mail-submitted-attachment-read')
        ->name('kmj-mail.submitted-attachment-index');
    Route::get('{portal}/mail/messages/{message}/attachments/{attachment}/download', [NativeMailAttachmentController::class, 'submittedDownload'])
        ->whereIn('portal', ['operator', 'team'])->whereNumber('message')->whereUuid('attachment')
        ->middleware('throttle:6,1,kmj-mail-submitted-attachment-download')
        ->name('kmj-mail.submitted-attachment-download');

    Route::get('{portal}/mail/drafts/{message}/attachments', [NativeMailAttachmentController::class, 'index'])
        ->whereIn('portal', ['operator', 'team'])->whereNumber('message')
        ->middleware('throttle:20,1,kmj-mail-attachment-read')
        ->name('kmj-mail.attachment-index');
    Route::post('{portal}/mail/drafts/{message}/attachments', [NativeMailAttachmentController::class, 'upload'])
        ->whereIn('portal', ['operator', 'team'])->whereNumber('message')
        ->middleware('throttle:4,1,kmj-mail-attachment-intake')
        ->name('kmj-mail.attachment-upload');
    Route::get('{portal}/mail/drafts/{message}/attachments/{attachment}/download', [NativeMailAttachmentController::class, 'download'])
        ->whereIn('portal', ['operator', 'team'])->whereNumber('message')->whereUuid('attachment')
        ->middleware('throttle:6,1,kmj-mail-attachment-download')
        ->name('kmj-mail.attachment-download');
    Route::delete('{portal}/mail/drafts/{message}/attachments/{attachment}', [NativeMailAttachmentController::class, 'remove'])
        ->whereIn('portal', ['operator', 'team'])->whereNumber('message')->whereUuid('attachment')
        ->middleware('throttle:10,1,kmj-mail-attachment-remove')
        ->name('kmj-mail.attachment-remove');

    // Independent AI quota: staff administration and mailbox writes must not
    // exhaust this bucket. Consent and provider admission remain mandatory.
    Route::post('{portal}/mail/ai/generate', [NativeMailAiController::class, 'generate'])
        ->whereIn('portal', ['operator', 'team'])
        ->middleware('throttle:4,1,kmj-mail-ai')
        ->name('kmj-mail.ai-generate');

    // One authorized mailbox per request, max 40 IDs, no SMTP or irreversible delete.
    Route::post('{portal}/mail/messages/manage', [NativeMailController::class, 'manage'])
        ->whereIn('portal', ['operator', 'team'])
        ->middleware('throttle:20,1')
        ->name('kmj-mail.manage');
    Route::post('{portal}/mail/messages/{message}/trash', [NativeMailController::class, 'trash'])
        ->whereIn('portal', ['operator', 'team'])
        ->whereNumber('message')
        ->middleware('throttle:20,1')
        ->name('kmj-mail.trash');
    Route::post('{portal}/mail/messages/{message}/restore', [NativeMailController::class, 'restore'])
        ->whereIn('portal', ['operator', 'team'])
        ->whereNumber('message')
        ->middleware('throttle:20,1')
        ->name('kmj-mail.restore');

    // Render-only preview: no queue, external mail or administrative side effects.
    Route::post('{portal}/mail/templates/render', [NativeMailController::class, 'renderHtmlPreview'])
        ->whereIn('portal', ['operator', 'team'])
        ->middleware('throttle:20,1,kmj-mail-template-render')
        ->name('kmj-mail.template-render');

    // Preview-only external transport retains a separate default-off gate.
    Route::post('{portal}/mail/preview', [NativeMailController::class, 'preview'])
        ->whereIn('portal', ['operator', 'team'])
        ->middleware('throttle:2,1')
        ->name('kmj-mail.preview');

    // Owner-only read operation; POST avoids automatic browser prefetch of private mail.
    Route::post('operator/mail/jmap/inbox', JmapOwnerInboxController::class)
        ->middleware('throttle:30,1,kmj-jmap-owner-inbox')
        ->name('kmj-mail.jmap-inbox');

    // Owner-only JMAP actions (read/unread, star, archive, trash, spam, restore, delete in Trash).
    Route::post('operator/mail/jmap/messages/action', JmapOwnerMessageActionController::class)
        ->middleware('throttle:30,1,kmj-jmap-owner-action')
        ->name('kmj-mail.jmap-action');

    // Owner-only administrative module. The existing mailbox and legacy
    // settings URLs remain compatible; no engine registry/routing mutation
    // or alternate mailbox identity is introduced here.
    Route::prefix('operator/mail-engine')->name('kmj-mail-engine.')->group(function (): void {
        Route::get('/', [NativeMailController::class, 'engineSettings'])->name('index');
        Route::post('connection/check', [NativeMailController::class, 'checkEngineConnection'])
            ->middleware('throttle:30,1,kmj-jmap-owner-inbox')
            ->name('connection-check');
        Route::get('smtp', [OwnerNativeSmtpController::class, 'index'])->name('smtp-settings');
        Route::post('smtp/credentials', [OwnerNativeSmtpController::class, 'credentials'])
            ->middleware('throttle:3,10,kmj-native-smtp-credentials')
            ->name('smtp-credentials');
        Route::post('smtp/theme', [OwnerNativeSmtpController::class, 'theme'])
            ->middleware('throttle:6,1,kmj-mail-theme')
            ->name('enterprise-theme');
        Route::post('smtp/test', [OwnerNativeSmtpController::class, 'test'])
            ->middleware('throttle:2,1,kmj-native-smtp-test')
            ->name('smtp-test');
        Route::post('smtp/activate', [OwnerNativeSmtpController::class, 'activate'])
            ->middleware('throttle:4,1,kmj-native-smtp-activate')
            ->name('smtp-activate');
        Route::post('smtp/pause', [OwnerNativeSmtpController::class, 'pause'])
            ->middleware('throttle:4,1,kmj-native-smtp-pause')
            ->name('smtp-pause');
        Route::post('staff', [NativeMailController::class, 'grantStaff'])
            ->middleware('throttle:6,1,kmj-mail-staff-admin')
            ->name('staff-grant');
        Route::post('staff/{userId}/sender-alias', [NativeMailController::class, 'setStaffSenderAlias'])
            ->whereNumber('userId')
            ->middleware('throttle:6,1,kmj-mail-staff-admin')
            ->name('staff-sender-alias');
        Route::post('staff/{userId}/revoke', [NativeMailController::class, 'revokeStaff'])
            ->whereNumber('userId')
            ->middleware('throttle:6,1,kmj-mail-staff-admin')
            ->name('staff-revoke');
    });

    Route::get('operator/mail/smtp', [OwnerNativeSmtpController::class, 'index'])
        ->name('kmj-mail.smtp-settings');
    Route::post('operator/mail/smtp/credentials', [OwnerNativeSmtpController::class, 'credentials'])
        ->middleware('throttle:3,10,kmj-native-smtp-credentials')
        ->name('kmj-mail.smtp-credentials');
    Route::post('operator/mail/smtp/theme', [OwnerNativeSmtpController::class, 'theme'])
        ->middleware('throttle:6,1,kmj-mail-theme')
        ->name('kmj-mail.enterprise-theme');
    Route::post('operator/mail/smtp/test', [OwnerNativeSmtpController::class, 'test'])
        ->middleware('throttle:2,1,kmj-native-smtp-test')
        ->name('kmj-mail.smtp-test');
    Route::post('operator/mail/smtp/activate', [OwnerNativeSmtpController::class, 'activate'])
        ->middleware('throttle:4,1,kmj-native-smtp-activate')
        ->name('kmj-mail.smtp-activate');
    Route::post('operator/mail/smtp/pause', [OwnerNativeSmtpController::class, 'pause'])
        ->middleware('throttle:4,1,kmj-native-smtp-pause')
        ->name('kmj-mail.smtp-pause');

    Route::post('operator/mail/staff', [NativeMailController::class, 'grantStaff'])
        ->middleware('throttle:6,1,kmj-mail-staff-admin')
        ->name('kmj-mail.staff-grant');
    Route::post('operator/mail/staff/{userId}/sender-alias', [NativeMailController::class, 'setStaffSenderAlias'])
        ->whereNumber('userId')
        ->middleware('throttle:6,1,kmj-mail-staff-admin')
        ->name('kmj-mail.staff-sender-alias');

    Route::post('operator/mail/staff/{userId}/revoke', [NativeMailController::class, 'revokeStaff'])
        ->whereNumber('userId')
        ->middleware('throttle:6,1,kmj-mail-staff-admin')
        ->name('kmj-mail.staff-revoke');
});
