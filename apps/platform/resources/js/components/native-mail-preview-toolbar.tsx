import {
    type NativeAction,
    type NativeFolder,
    type NativePreview,
} from '@/components/jmap-owner-inbox';
import { Link } from '@inertiajs/react';
import {
    AlertTriangle,
    Archive,
    ExternalLink,
    Mail,
    Paperclip,
    Printer,
    RotateCcw,
    ShieldAlert,
    Star,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';

function dispatchNativeAction(action: NativeAction, id: string): void {
    window.dispatchEvent(
        new CustomEvent('kmj-mail-native-action', {
            detail: { action, ids: [id] },
        }),
    );
}

export function NativeMailPreviewToolbar({
    preview,
}: {
    preview: NativePreview;
}) {
    const [confirmDelete, setConfirmDelete] = useState(false);
    const folder: NativeFolder = preview.folder ?? 'inbox';
    const isStarred = Boolean(preview.isFlagged);

    return (
        <div className="flex flex-wrap items-center gap-1.5">
            <button
                type="button"
                onClick={() =>
                    dispatchNativeAction(
                        isStarred ? 'unstar' : 'star',
                        preview.id,
                    )
                }
                title={isStarred ? 'Remove star (S)' : 'Star message (S)'}
                aria-label={isStarred ? 'Remove star' : 'Star message'}
                className={
                    'inline-flex items-center gap-1 rounded-lg border px-2.5 py-1.5 text-xs font-medium transition ' +
                    (isStarred
                        ? 'border-amber-400/50 bg-amber-500/15 text-amber-200'
                        : 'border-white/15 bg-white/[0.04] text-slate-200 hover:border-amber-400/40 hover:text-amber-200')
                }
            >
                <Star
                    className={
                        'size-3.5 ' + (isStarred ? 'fill-amber-400' : '')
                    }
                />
                {isStarred ? 'Starred' : 'Star'}
            </button>
            <button
                type="button"
                onClick={() => dispatchNativeAction('mark_unread', preview.id)}
                title="Mark as unread (U)"
                className="inline-flex items-center gap-1 rounded-lg border border-white/15 bg-white/[0.04] px-2.5 py-1.5 text-xs font-medium text-slate-200 transition hover:border-white/30 hover:text-white"
            >
                <Mail className="size-3.5" />
                Mark unread
            </button>
            {folder !== 'archive' && (
                <button
                    type="button"
                    onClick={() => dispatchNativeAction('archive', preview.id)}
                    title="Archive (E)"
                    className="inline-flex items-center gap-1 rounded-lg border border-white/15 bg-white/[0.04] px-2.5 py-1.5 text-xs font-medium text-slate-200 transition hover:border-white/30 hover:text-white"
                >
                    <Archive className="size-3.5" />
                    Archive
                </button>
            )}
            {folder !== 'junk' && folder !== 'trash' && (
                <button
                    type="button"
                    onClick={() => dispatchNativeAction('spam', preview.id)}
                    title="Mark as Spam"
                    className="inline-flex items-center gap-1 rounded-lg border border-amber-400/25 bg-amber-500/10 px-2.5 py-1.5 text-xs font-medium text-amber-200 transition hover:border-amber-400/50 hover:bg-amber-500/20"
                >
                    <ShieldAlert className="size-3.5" />
                    Spam
                </button>
            )}
            {folder === 'trash' ? (
                <>
                    <button
                        type="button"
                        onClick={() =>
                            dispatchNativeAction('restore', preview.id)
                        }
                        className="inline-flex items-center gap-1 rounded-lg border border-emerald-400/35 bg-emerald-500/15 px-2.5 py-1.5 text-xs font-semibold text-emerald-200 transition hover:bg-emerald-500/25"
                    >
                        <RotateCcw className="size-3.5" />
                        Restore
                    </button>
                    {confirmDelete ? (
                        <button
                            type="button"
                            onClick={() => {
                                setConfirmDelete(false);
                                dispatchNativeAction(
                                    'delete_forever',
                                    preview.id,
                                );
                            }}
                            className="inline-flex items-center gap-1 rounded-lg border border-red-400/60 bg-red-600/80 px-2.5 py-1.5 text-xs font-semibold text-white hover:bg-red-600"
                        >
                            <Trash2 className="size-3.5" />
                            Confirm permanent delete
                        </button>
                    ) : (
                        <button
                            type="button"
                            onClick={() => setConfirmDelete(true)}
                            className="inline-flex items-center gap-1 rounded-lg border border-red-500/40 bg-red-500/15 px-2.5 py-1.5 text-xs font-medium text-red-200 transition hover:bg-red-500/25"
                        >
                            <Trash2 className="size-3.5" />
                            Delete forever
                        </button>
                    )}
                </>
            ) : (
                <button
                    type="button"
                    onClick={() => dispatchNativeAction('trash', preview.id)}
                    title="Move to Trash (Del)"
                    className="inline-flex items-center gap-1 rounded-lg border border-red-500/35 bg-red-500/10 px-2.5 py-1.5 text-xs font-semibold text-red-200 transition hover:border-red-400/60 hover:bg-red-500/20"
                >
                    <Trash2 className="size-3.5" />
                    Delete
                </button>
            )}
            <button
                type="button"
                onClick={() => window.print()}
                title="Print message"
                aria-label="Print message"
                className="inline-flex items-center gap-1 rounded-lg border border-white/15 bg-white/[0.04] px-2 py-1.5 text-xs text-slate-300 transition hover:border-white/30 hover:text-white"
            >
                <Printer className="size-3.5" />
            </button>
        </div>
    );
}

export function NativeMailBounceBanner({
    preview,
}: {
    preview: NativePreview;
}) {
    const isBounce =
        /mailer-daemon|postmaster/i.test(preview.senderEmail) ||
        /failed to deliver|warning: delay in message delivery|delivery status notification/i.test(
            preview.subject,
        );
    if (!isBounce) return null;

    const text = preview.text ?? '';
    const dnsIssue = /dns resolution error|failed to lookup|timed out/i.test(
        text,
    );
    const recipientMatch = text.match(/<([A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+)>/);

    return (
        <div
            role="status"
            className="mt-4 flex flex-wrap items-start justify-between gap-3 rounded-2xl border border-amber-400/35 bg-amber-500/10 p-4 text-xs text-amber-100"
        >
            <div className="min-w-0 flex-1 space-y-1">
                <p className="flex items-center gap-1.5 text-sm font-semibold text-amber-200">
                    <AlertTriangle className="size-4 shrink-0" />
                    {dnsIssue
                        ? 'Outbound DNS resolution timeout detected'
                        : 'Delivery status report (bounce / delay)'}
                </p>
                {recipientMatch && (
                    <p className="text-amber-100/90">
                        Affected recipient:{' '}
                        <span className="font-mono font-semibold text-white">
                            {recipientMatch[1]}
                        </span>
                    </p>
                )}
                {dnsIssue && (
                    <p className="text-amber-100/80">
                        The mail engine could not resolve the destination MX
                        domain in time. Verify outbound DNS resolver and queue
                        health in Mail Engine settings.
                    </p>
                )}
            </div>
            <Link
                href="/operator/mail-engine"
                className="inline-flex shrink-0 items-center gap-1.5 rounded-lg border border-amber-300/40 bg-amber-500/20 px-3 py-1.5 text-xs font-semibold text-amber-50 transition hover:bg-amber-500/30"
            >
                Open Mail Engine Health
                <ExternalLink className="size-3.5" />
            </Link>
        </div>
    );
}

export function NativeMailAttachmentNotice({
    preview,
}: {
    preview: NativePreview;
}) {
    if (!preview.hasAttachment) return null;
    return (
        <div className="mt-4 flex items-center gap-2 rounded-xl border border-white/10 bg-white/[0.03] px-3.5 py-2.5 text-xs text-slate-300">
            <Paperclip className="size-4 shrink-0 text-slate-400" />
            <span>
                This message includes an attachment or inline delivery-report
                part. Direct file downloads remain protected behind separate
                quarantine scanning.
            </span>
        </div>
    );
}
