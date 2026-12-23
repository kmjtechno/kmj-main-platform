import { formatIstStamp } from '@/lib/format-ist-date-time';
import { useEffect, useRef, useState } from 'react';

type Summary = {
    id: string;
    subject: string | null;
    from: { name: string | null; email: string }[];
    receivedAt: string;
    isRead: boolean;
    isFlagged: boolean;
    hasAttachment: boolean;
};

function senderLabel(message: Summary): string {
    const names = message.from.map((sender) => sender.name || sender.email);
    return names.join(', ') || 'Unknown sender';
}

export type NativePreview = {
    id: string;
    subject: string;
    sender: string;
    senderEmail: string;
    receivedAt: string;
    hasAttachment: boolean;
    text: string | null;
    html?: string | null;
    truncated: boolean;
};

export type NativeFolderStats = {
    folder: NativeFolder;
    total: number;
    unread: number;
};

type InboxPage = {
    messages: Summary[];
    missing: string[];
    position: number;
    total: number;
};

export type NativeFolder =
    | 'inbox'
    | 'sent'
    | 'drafts'
    | 'archive'
    | 'junk'
    | 'trash'
    | 'starred';

const folderLabels: Record<NativeFolder, string> = {
    inbox: 'Inbox',
    sent: 'Sent',
    drafts: 'Drafts',
    archive: 'Archive',
    junk: 'Spam',
    trash: 'Trash',
    starred: 'Starred',
};

export default function JmapOwnerInbox({
    folder = 'inbox',
    onPreview,
    onStats,
    autoLoad = false,
    primary = false,
    searchQuery = '',
}: {
    folder?: NativeFolder;
    onPreview: (preview: NativePreview | null) => void;
    onStats?: (stats: NativeFolderStats) => void;
    autoLoad?: boolean;
    primary?: boolean;
    searchQuery?: string;
}) {
    const [page, setPage] = useState<InboxPage | null>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [selectedId, setSelectedId] = useState<string | null>(null);
    const [pageFolder, setPageFolder] = useState<NativeFolder | null>(null);
    const [previousFolder, setPreviousFolder] = useState(folder);
    const [busyFolder, setBusyFolder] = useState<NativeFolder | null>(null);
    const [errorFolder, setErrorFolder] = useState<NativeFolder | null>(null);
    const request = useRef<AbortController | null>(null);
    const onStatsRef = useRef(onStats);
    onStatsRef.current = onStats;
    const label = folderLabels[folder];

    // React preserves state across prop changes. Invalidate before commit,
    // including when an owner switches away and later returns to this folder.
    if (previousFolder !== folder) {
        setPreviousFolder(folder);
        setPage(null);
        setPageFolder(null);
        setBusy(false);
        setBusyFolder(null);
        setError('');
        setErrorFolder(null);
        setSelectedId(null);
    }
    const activePage = pageFolder === folder ? page : null;
    const activeBusy = busyFolder === folder && busy;
    const activeError = errorFolder === folder ? error : '';

    useEffect(
        () => () => {
            request.current?.abort();
            request.current = null;
            onPreview(null);
        },
        [folder, onPreview],
    );

    async function load(
        position: number,
        selection?: { message: Summary; index: number },
    ) {
        if (request.current) return;
        const controller = new AbortController();
        request.current = controller;
        setBusyFolder(folder);
        setBusy(true);
        setErrorFolder(folder);
        setError('');
        if (!selection) {
            onPreview(null);
            setPage(null);
            setSelectedId(null);
        } else {
            setSelectedId(selection.message.id);
        }
        try {
            const xsrf = document.cookie
                .split('; ')
                .find((value) => value.startsWith('XSRF-TOKEN='))
                ?.slice('XSRF-TOKEN='.length);
            const response = await fetch('/operator/mail/jmap/inbox', {
                method: 'POST',
                credentials: 'same-origin',
                cache: 'no-store',
                redirect: 'error',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    ...(xsrf
                        ? { 'X-XSRF-TOKEN': decodeURIComponent(xsrf) }
                        : {}),
                },
                signal: controller.signal,
                body: JSON.stringify({
                    position,
                    folder,
                    ...(selection
                        ? {
                              preview_index: selection.index,
                              expected_id: selection.message.id,
                          }
                        : {}),
                }),
            });
            if (controller.signal.aborted) return;
            if (!response.ok) {
                setError(
                    response.status === 423 || response.status === 419
                        ? 'Confirm your session again before loading mail.'
                        : response.status === 429
                          ? 'Too many refresh requests. Please wait a moment and try again.'
                          : 'Native folder unavailable. No messages were loaded.',
                );
                return;
            }
            const result = (await response.json()) as {
                status: string;
                folder: NativeFolder;
                inbox: InboxPage;
                message?: {
                    id: string;
                    text: string | null;
                    html?: string | null;
                    truncated: boolean;
                };
            };
            if (controller.signal.aborted) return;
            if (selection) {
                const message = result.message;
                if (
                    result.status !== 'available' ||
                    result.folder !== folder ||
                    !message ||
                    message.id !== selection.message.id ||
                    (message.text !== null &&
                        (typeof message.text !== 'string' ||
                            message.text.length > 32768)) ||
                    (message.html !== undefined &&
                        message.html !== null &&
                        (typeof message.html !== 'string' ||
                            message.html.length > 131072)) ||
                    typeof message.truncated !== 'boolean'
                ) {
                    throw new Error('Invalid preview response');
                }
                onPreview({
                    id: message.id,
                    text: message.text,
                    html: message.html ?? null,
                    truncated: message.truncated,
                    subject: selection.message.subject || '(No subject)',
                    sender: senderLabel(selection.message),
                    senderEmail: selection.message.from[0]?.email ?? '',
                    receivedAt: selection.message.receivedAt,
                    hasAttachment: selection.message.hasAttachment,
                });
                return;
            }
            if (
                result.status !== 'available' ||
                result.folder !== folder ||
                !Number.isSafeInteger(result.inbox?.total) ||
                result.inbox.total < 0 ||
                !Array.isArray(result.inbox?.messages) ||
                !Array.isArray(result.inbox?.missing) ||
                result.inbox.position !== position
            ) {
                throw new Error('Invalid inbox response');
            }
            if (!controller.signal.aborted) {
                setPageFolder(folder);
                setPage(result.inbox);
                onStatsRef.current?.({
                    folder,
                    total: result.inbox.total,
                    unread: result.inbox.messages.filter((m) => !m.isRead)
                        .length,
                });
            }
        } catch {
            if (!controller.signal.aborted) {
                setError(
                    selection
                        ? 'Message preview unavailable. Refresh this folder.'
                        : 'Native folder unavailable. No messages were loaded.',
                );
            }
        } finally {
            if (request.current === controller) request.current = null;
            if (!controller.signal.aborted) setBusy(false);
        }
    }

    const loadRef = useRef(load);
    loadRef.current = load;

    useEffect(() => {
        if (!autoLoad) return;
        void loadRef.current(0);
    }, [autoLoad, folder]);

    const normalizedQuery = searchQuery.trim().toLowerCase();
    const visibleMessages = activePage
        ? normalizedQuery === ''
            ? activePage.messages
            : activePage.messages.filter((message) => {
                  const hay = [
                      message.subject || '',
                      senderLabel(message),
                      ...message.from.map((s) => s.email),
                  ]
                      .join(' ')
                      .toLowerCase();
                  return hay.includes(normalizedQuery);
              })
        : [];

    return (
        <section
            aria-label={`Native mail engine ${label}`}
            className={
                primary ? 'mt-2 space-y-2' : 'mt-4 rounded-xl border p-4'
            }
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                {primary ? (
                    <div
                        role="status"
                        aria-live="polite"
                        className="text-muted-foreground text-xs"
                    >
                        {activeError ||
                            (activeBusy
                                ? 'Loading private native mail…'
                                : activePage
                                  ? normalizedQuery
                                      ? `${visibleMessages.length} matching of ${activePage.total} in ${label}`
                                      : activePage.total +
                                        ' messages in ' +
                                        label
                                  : 'Not loaded.')}
                    </div>
                ) : (
                    <div>
                        <h3 className="text-sm font-semibold">
                            Native mail engine · {label}
                        </h3>
                        <p className="text-muted-foreground mt-1 text-xs">
                            Read-only native mail. Plain-text preview; no
                            attachment downloads.
                        </p>
                    </div>
                )}
                <button
                    type="button"
                    disabled={activeBusy}
                    onClick={() => void load(0)}
                    className="min-h-8 rounded-lg border border-white/15 px-2.5 text-xs font-semibold transition hover:border-red-400/60 hover:text-white disabled:opacity-50"
                >
                    {activeBusy
                        ? 'Loading…'
                        : primary
                          ? 'Refresh'
                          : 'Load latest'}
                </button>
            </div>
            {!primary && (
                <div
                    role="status"
                    aria-live="polite"
                    className="text-muted-foreground text-xs"
                >
                    {activeError ||
                        (activeBusy
                            ? 'Loading private native mail…'
                            : activePage
                              ? normalizedQuery
                                  ? `${visibleMessages.length} matching of ${activePage.total} in ${label}`
                                  : activePage.total + ' messages in ' + label
                              : 'Not loaded.')}
                </div>
            )}
            {activePage && (
                <>
                    <ul
                        className={
                            primary ? 'mt-2 space-y-1.5' : 'mt-2 divide-y'
                        }
                    >
                        {visibleMessages.map((message, index) => {
                            const originalIndex =
                                activePage.messages.indexOf(message);
                            const isSelected = selectedId === message.id;
                            return (
                                <li
                                    key={message.id}
                                    className={
                                        primary
                                            ? 'rounded-xl border transition ' +
                                              (isSelected
                                                  ? 'border-red-500/60 bg-red-500/10'
                                                  : 'border-white/10 bg-white/[0.02] hover:border-red-400/40')
                                            : 'py-3'
                                    }
                                >
                                    <button
                                        type="button"
                                        disabled={
                                            activeBusy ||
                                            activePage.missing.length > 0
                                        }
                                        onClick={() =>
                                            void load(activePage.position, {
                                                message,
                                                index:
                                                    originalIndex >= 0
                                                        ? originalIndex
                                                        : index,
                                            })
                                        }
                                        className={
                                            (primary ? 'p-3 ' : '') +
                                            'w-full text-left disabled:opacity-50'
                                        }
                                    >
                                        <span className="flex items-center gap-2 text-sm font-semibold break-words hover:text-red-400">
                                            {!message.isRead && (
                                                <span
                                                    aria-hidden="true"
                                                    className="size-2 shrink-0 rounded-full bg-red-500"
                                                />
                                            )}
                                            <span className="truncate">
                                                {message.subject ||
                                                    '(No subject)'}
                                            </span>
                                        </span>
                                        <p className="text-muted-foreground mt-1 truncate text-xs">
                                            {senderLabel(message)}
                                        </p>
                                        <p className="text-muted-foreground mt-1 text-[11px]">
                                            {formatIstStamp(
                                                message.receivedAt,
                                                message.receivedAt,
                                            )}{' '}
                                            ·{' '}
                                            {message.isRead ? 'Read' : 'Unread'}
                                            {message.isFlagged
                                                ? ' · Starred'
                                                : ''}
                                            {message.hasAttachment
                                                ? ' · Has attachment'
                                                : ''}
                                        </p>
                                    </button>
                                </li>
                            );
                        })}
                    </ul>
                    {visibleMessages.length === 0 && (
                        <p className="text-muted-foreground mt-2 text-xs">
                            {normalizedQuery
                                ? 'No matching native messages in this folder.'
                                : 'No messages on this page.'}
                        </p>
                    )}
                    {activePage.missing.length > 0 && (
                        <p className="mt-2 text-xs">
                            Some messages changed. Refresh to update.
                        </p>
                    )}
                    {(activePage.total > 40 || !primary) && (
                        <div className="mt-3 flex flex-wrap gap-2">
                            <button
                                type="button"
                                disabled={
                                    activeBusy || activePage.position === 0
                                }
                                onClick={() =>
                                    void load(
                                        Math.max(0, activePage.position - 40),
                                    )
                                }
                                className="min-h-9 rounded-lg border border-white/15 px-3 text-xs disabled:opacity-50"
                            >
                                Previous
                            </button>
                            <button
                                type="button"
                                disabled={
                                    activeBusy ||
                                    activePage.position + 40 >=
                                        activePage.total ||
                                    activePage.position + 40 > 40000
                                }
                                onClick={() =>
                                    void load(activePage.position + 40)
                                }
                                className="min-h-9 rounded-lg border border-white/15 px-3 text-xs disabled:opacity-50"
                            >
                                Next
                            </button>
                            {!primary && (
                                <button
                                    type="button"
                                    disabled={activeBusy}
                                    onClick={() => {
                                        onPreview(null);
                                        setPage(null);
                                    }}
                                    className="min-h-9 rounded-lg border border-white/15 px-3 text-xs"
                                >
                                    Clear
                                </button>
                            )}
                        </div>
                    )}
                </>
            )}
        </section>
    );
}
