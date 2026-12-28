import { formatIstDate, formatIstStamp } from '@/lib/format-ist-date-time';
import {
    Archive,
    CheckSquare,
    Mail,
    MailOpen,
    Paperclip,
    RefreshCw,
    RotateCcw,
    ShieldAlert,
    Square,
    Star,
    Trash2,
    Undo2,
    Zap,
} from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';

type Summary = {
    id: string;
    subject: string | null;
    from: { name: string | null; email: string }[];
    receivedAt: string;
    isRead: boolean;
    isFlagged: boolean;
    hasAttachment: boolean;
};

export type NativeAction =
    | 'mark_read'
    | 'mark_unread'
    | 'star'
    | 'unstar'
    | 'archive'
    | 'trash'
    | 'spam'
    | 'restore'
    | 'delete_forever';

const avatarTones = [
    'from-rose-500/80 to-red-700/80',
    'from-sky-500/80 to-blue-700/80',
    'from-emerald-500/80 to-teal-700/80',
    'from-amber-500/80 to-orange-700/80',
    'from-violet-500/80 to-indigo-700/80',
    'from-fuchsia-500/80 to-pink-700/80',
];

function senderLabel(message: Summary): string {
    const names = message.from.map((sender) => sender.name || sender.email);
    return names.join(', ') || 'Unknown sender';
}

function senderInitials(label: string): string {
    const parts = label
        .replace(/<[^>]*>/g, '')
        .trim()
        .split(/\s+/)
        .filter(Boolean);
    if (parts.length === 0) return 'M';
    if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
    return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase();
}

function avatarTone(seed: string): string {
    let hash = 0;
    for (let i = 0; i < seed.length; i++) {
        hash = (hash * 31 + seed.charCodeAt(i)) >>> 0;
    }
    return avatarTones[hash % avatarTones.length];
}

function dateBucketLabel(iso: string): 'Today' | 'Yesterday' | 'Earlier' {
    const key = formatIstDate(iso, '');
    if (!key) return 'Earlier';
    const now = Date.now();
    if (key === formatIstDate(now, '')) return 'Today';
    if (key === formatIstDate(now - 86400000, '')) return 'Yesterday';
    return 'Earlier';
}

function readXsrfToken(): string | undefined {
    const raw = document.cookie
        .split('; ')
        .find((value) => value.startsWith('XSRF-TOKEN='))
        ?.slice('XSRF-TOKEN='.length);
    return raw ? decodeURIComponent(raw) : undefined;
}

export type NativePreview = {
    id: string;
    folder?: NativeFolder;
    isRead?: boolean;
    isFlagged?: boolean;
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

export type NativeSavedView =
    | 'none'
    | 'priority'
    | 'pending'
    | 'followup'
    | 'attachments';

type UndoToast = {
    message: string;
    action: NativeAction;
    targetFolder: NativeFolder;
    ids: string[];
};

const actionSuccessLabels: Record<NativeAction, string> = {
    mark_read: 'Marked as read',
    mark_unread: 'Marked as unread',
    star: 'Starred',
    unstar: 'Unstarred',
    archive: 'Moved to Archive',
    trash: 'Moved to Trash',
    spam: 'Marked as Spam',
    restore: 'Restored to Inbox',
    delete_forever: 'Deleted permanently',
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
    const [actionBusy, setActionBusy] = useState(false);
    const [error, setError] = useState('');
    const [selectedId, setSelectedId] = useState<string | null>(null);
    const [checkedIds, setCheckedIds] = useState<string[]>([]);
    const [undoToast, setUndoToast] = useState<UndoToast | null>(null);
    const [triageFilter, setTriageFilter] = useState<
        'priority' | 'all' | 'unread'
    >('all');
    const [savedView, setSavedView] = useState<NativeSavedView>('none');
    useEffect(() => {
        if (!primary) return;
        const onSavedView = (event: Event) => {
            const view = (event as CustomEvent<NativeSavedView>).detail;
            if (view) setSavedView(view);
        };
        window.addEventListener('kmj-mail-saved-view', onSavedView);
        return () =>
            window.removeEventListener('kmj-mail-saved-view', onSavedView);
    }, [primary]);
    const [pageFolder, setPageFolder] = useState<NativeFolder | null>(null);
    const [previousFolder, setPreviousFolder] = useState(folder);
    const [busyFolder, setBusyFolder] = useState<NativeFolder | null>(null);
    const [errorFolder, setErrorFolder] = useState<NativeFolder | null>(null);
    const request = useRef<AbortController | null>(null);
    const currentPreviewRef = useRef<NativePreview | null>(null);
    const undoTimerRef = useRef<number | null>(null);
    const onStatsRef = useRef(onStats);
    onStatsRef.current = onStats;
    const onPreviewRef = useRef(onPreview);
    onPreviewRef.current = onPreview;
    const label = folderLabels[folder];

    if (previousFolder !== folder) {
        setPreviousFolder(folder);
        setPage(null);
        setPageFolder(null);
        setBusy(false);
        setBusyFolder(null);
        setError('');
        setErrorFolder(null);
        setSelectedId(null);
        setCheckedIds([]);
        setUndoToast(null);
    }
    const activePage = pageFolder === folder ? page : null;
    const activeBusy = busyFolder === folder && busy;
    const activeError = errorFolder === folder ? error : '';

    const emitStats = useCallback(
        (nextPage: InboxPage) => {
            const nextStats = {
                folder,
                total: nextPage.total,
                unread: nextPage.messages.filter((m) => !m.isRead).length,
            };
            onStatsRef.current?.(nextStats);
            window.dispatchEvent(
                new CustomEvent('kmj-mail-native-stats', {
                    detail: { ...nextStats, folderLabel: label },
                }),
            );
        },
        [folder, label],
    );

    const showUndo = useCallback((toast: UndoToast) => {
        if (undoTimerRef.current) {
            window.clearTimeout(undoTimerRef.current);
        }
        setUndoToast(toast);
        undoTimerRef.current = window.setTimeout(() => {
            setUndoToast(null);
            undoTimerRef.current = null;
        }, 7000);
    }, []);

    useEffect(
        () => () => {
            request.current?.abort();
            request.current = null;
            if (undoTimerRef.current) {
                window.clearTimeout(undoTimerRef.current);
            }
            onPreviewRef.current(null);
            currentPreviewRef.current = null;
        },
        [folder],
    );

    const performAction = useCallback(
        async (
            action: NativeAction,
            ids: string[],
            opts?: { silent?: boolean; fromFolder?: NativeFolder },
        ): Promise<boolean> => {
            if (ids.length === 0) return false;
            const targetFolder = opts?.fromFolder ?? folder;
            const prevPage = pageFolder === folder ? page : null;
            if (!prevPage && !opts?.fromFolder) return false;

            const isMove =
                action === 'archive' ||
                action === 'trash' ||
                action === 'spam' ||
                action === 'restore' ||
                action === 'delete_forever';

            if (!opts?.silent) setActionBusy(true);
            setErrorFolder(folder);
            setError('');

            // Optimistic UI update so unread badge, star, and delete feel instant
            if (prevPage && !opts?.fromFolder) {
                const idSet = new Set(ids);
                const nextMessages = isMove
                    ? prevPage.messages.filter((m) => !idSet.has(m.id))
                    : prevPage.messages.map((m) => {
                          if (!idSet.has(m.id)) return m;
                          if (action === 'mark_read')
                              return { ...m, isRead: true };
                          if (action === 'mark_unread')
                              return { ...m, isRead: false };
                          if (action === 'star')
                              return { ...m, isFlagged: true };
                          if (action === 'unstar')
                              return { ...m, isFlagged: false };
                          return m;
                      });
                const removedCount =
                    prevPage.messages.length - nextMessages.length;
                const nextPage: InboxPage = {
                    ...prevPage,
                    messages: nextMessages,
                    total: Math.max(0, prevPage.total - removedCount),
                };
                setPage(nextPage);
                emitStats(nextPage);

                if (
                    currentPreviewRef.current &&
                    idSet.has(currentPreviewRef.current.id)
                ) {
                    if (isMove) {
                        currentPreviewRef.current = null;
                        setSelectedId(null);
                        onPreviewRef.current(null);
                    } else {
                        const updatedPreview: NativePreview = {
                            ...currentPreviewRef.current,
                            isRead:
                                action === 'mark_read'
                                    ? true
                                    : action === 'mark_unread'
                                      ? false
                                      : currentPreviewRef.current.isRead,
                            isFlagged:
                                action === 'star'
                                    ? true
                                    : action === 'unstar'
                                      ? false
                                      : currentPreviewRef.current.isFlagged,
                        };
                        currentPreviewRef.current = updatedPreview;
                        onPreviewRef.current(updatedPreview);
                    }
                }
                if (isMove) {
                    setCheckedIds((old) => old.filter((id) => !idSet.has(id)));
                }
            }

            try {
                const xsrf = readXsrfToken();
                const response = await fetch(
                    '/operator/mail/jmap/messages/action',
                    {
                        method: 'POST',
                        credentials: 'same-origin',
                        cache: 'no-store',
                        redirect: 'error',
                        headers: {
                            Accept: 'application/json',
                            'Content-Type': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            ...(xsrf ? { 'X-XSRF-TOKEN': xsrf } : {}),
                        },
                        body: JSON.stringify({
                            action,
                            folder: targetFolder,
                            ids,
                        }),
                    },
                );

                if (!response.ok) {
                    throw new Error(`HTTP ${response.status}`);
                }

                const payload = (await response.json()) as {
                    status: string;
                    result?: {
                        updated?: string[];
                        destroyed?: string[];
                        failed?: string[];
                    };
                };

                const failed = payload.result?.failed ?? [];
                if (payload.status !== 'ok' || failed.length > 0) {
                    throw new Error('Action failed');
                }

                if (!opts?.silent) {
                    if (action === 'trash') {
                        showUndo({
                            message: `${ids.length} ${ids.length === 1 ? 'message' : 'messages'} moved to Trash`,
                            action: 'restore',
                            targetFolder: 'trash',
                            ids,
                        });
                    } else if (action === 'archive') {
                        showUndo({
                            message: `${ids.length} ${ids.length === 1 ? 'message' : 'messages'} archived`,
                            action: 'restore',
                            targetFolder: 'archive',
                            ids,
                        });
                    } else if (action === 'spam') {
                        showUndo({
                            message: `${ids.length} ${ids.length === 1 ? 'message' : 'messages'} marked as Spam`,
                            action: 'restore',
                            targetFolder: 'junk',
                            ids,
                        });
                    } else if (action === 'mark_read') {
                        showUndo({
                            message: actionSuccessLabels.mark_read,
                            action: 'mark_unread',
                            targetFolder,
                            ids,
                        });
                    } else if (action === 'mark_unread') {
                        showUndo({
                            message: actionSuccessLabels.mark_unread,
                            action: 'mark_read',
                            targetFolder,
                            ids,
                        });
                    }
                }
                return true;
            } catch {
                // Roll back optimistic state if server rejected the action
                if (prevPage && !opts?.fromFolder) {
                    setPage(prevPage);
                    emitStats(prevPage);
                }
                if (!opts?.silent) {
                    setError(
                        `Could not update message (${actionSuccessLabels[action]}). Please refresh and try again.`,
                    );
                }
                return false;
            } finally {
                if (!opts?.silent) setActionBusy(false);
            }
        },
        [emitStats, folder, page, pageFolder, showUndo],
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
            currentPreviewRef.current = null;
            onPreview(null);
            setPage(null);
            setSelectedId(null);
            setCheckedIds([]);
        } else {
            setSelectedId(selection.message.id);
        }
        try {
            const xsrf = readXsrfToken();
            const response = await fetch('/operator/mail/jmap/inbox', {
                method: 'POST',
                credentials: 'same-origin',
                cache: 'no-store',
                redirect: 'error',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    ...(xsrf ? { 'X-XSRF-TOKEN': xsrf } : {}),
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
                const nextPreview: NativePreview = {
                    id: message.id,
                    folder,
                    isRead: true,
                    isFlagged: selection.message.isFlagged,
                    text: message.text,
                    html: message.html ?? null,
                    truncated: message.truncated,
                    subject: selection.message.subject || '(No subject)',
                    sender: senderLabel(selection.message),
                    senderEmail: selection.message.from[0]?.email ?? '',
                    receivedAt: selection.message.receivedAt,
                    hasAttachment: selection.message.hasAttachment,
                };
                currentPreviewRef.current = nextPreview;
                onPreview(nextPreview);

                // Auto mark-as-read on open when message is currently unread
                if (!selection.message.isRead) {
                    void performAction('mark_read', [selection.message.id], {
                        silent: true,
                    });
                }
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
                emitStats(result.inbox);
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

    // Listen for toolbar actions triggered from the reading pane in mail-center.tsx
    useEffect(() => {
        if (!primary) return;
        const onToolbarAction = (event: Event) => {
            const detail = (
                event as CustomEvent<{
                    action: NativeAction;
                    ids: string[];
                }>
            ).detail;
            if (!detail || !detail.action || !Array.isArray(detail.ids)) return;
            void performAction(detail.action, detail.ids);
        };
        window.addEventListener('kmj-mail-native-action', onToolbarAction);
        return () =>
            window.removeEventListener(
                'kmj-mail-native-action',
                onToolbarAction,
            );
    }, [performAction, primary]);

    const normalizedQuery = searchQuery.trim().toLowerCase();
    const searchFiltered = activePage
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
    const savedFiltered =
        primary && savedView !== 'none'
            ? savedView === 'pending'
                ? searchFiltered.filter((m) => !m.isRead)
                : savedView === 'followup'
                  ? searchFiltered.filter((m) => m.isFlagged)
                  : savedView === 'attachments'
                    ? searchFiltered.filter((m) => m.hasAttachment)
                    : searchFiltered.filter((m) => !m.isRead || m.isFlagged)
            : searchFiltered;
    const visibleMessages = primary
        ? triageFilter === 'unread'
            ? savedFiltered.filter((m) => !m.isRead)
            : triageFilter === 'priority'
              ? savedFiltered.filter((m) => !m.isRead || m.isFlagged)
              : savedFiltered
        : searchFiltered;

    // Keyboard shortcuts (j/k navigate, e archive, #/Delete trash, u unread, s star, Esc close)
    useEffect(() => {
        if (!primary || !activePage) return;
        const onKeyDown = (event: KeyboardEvent) => {
            const target = event.target as HTMLElement | null;
            if (
                target &&
                (target.tagName === 'INPUT' ||
                    target.tagName === 'TEXTAREA' ||
                    target.tagName === 'SELECT' ||
                    target.isContentEditable)
            ) {
                return;
            }
            if (event.metaKey || event.ctrlKey || event.altKey) return;

            if (event.key === 'Escape') {
                currentPreviewRef.current = null;
                setSelectedId(null);
                setCheckedIds([]);
                onPreviewRef.current(null);
                return;
            }

            if (event.key === 'j' || event.key === 'k') {
                if (visibleMessages.length === 0) return;
                event.preventDefault();
                const currentIdx = selectedId
                    ? visibleMessages.findIndex((m) => m.id === selectedId)
                    : -1;
                const nextIdx =
                    event.key === 'j'
                        ? Math.min(visibleMessages.length - 1, currentIdx + 1)
                        : Math.max(0, currentIdx <= 0 ? 0 : currentIdx - 1);
                const nextMsg = visibleMessages[nextIdx];
                if (!nextMsg) return;
                const originalIndex = activePage.messages.indexOf(nextMsg);
                void loadRef.current(activePage.position, {
                    message: nextMsg,
                    index: originalIndex >= 0 ? originalIndex : nextIdx,
                });
                return;
            }

            if (!selectedId) return;
            const currentMsg = activePage.messages.find(
                (m) => m.id === selectedId,
            );
            if (!currentMsg) return;

            if (event.key === 's') {
                event.preventDefault();
                void performAction(currentMsg.isFlagged ? 'unstar' : 'star', [
                    selectedId,
                ]);
            } else if (event.key === 'u') {
                event.preventDefault();
                void performAction('mark_unread', [selectedId]);
            } else if (event.key === 'e' && folder !== 'archive') {
                event.preventDefault();
                void performAction('archive', [selectedId]);
            } else if (
                (event.key === '#' || event.key === 'Delete') &&
                folder !== 'trash'
            ) {
                event.preventDefault();
                void performAction('trash', [selectedId]);
            }
        };
        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    }, [
        activePage,
        folder,
        performAction,
        primary,
        selectedId,
        visibleMessages,
    ]);

    const allVisibleChecked =
        visibleMessages.length > 0 &&
        visibleMessages.every((m) => checkedIds.includes(m.id));

    const toggleSelectAll = () => {
        if (allVisibleChecked) {
            setCheckedIds([]);
        } else {
            setCheckedIds(visibleMessages.map((m) => m.id));
        }
    };

    const toggleChecked = (id: string) => {
        setCheckedIds((prev) =>
            prev.includes(id)
                ? prev.filter((item) => item !== id)
                : [...prev, id],
        );
    };

    const unreadCount = activePage
        ? activePage.messages.filter((m) => !m.isRead).length
        : 0;

    return (
        <section
            data-native-primary={primary ? 'true' : undefined}
            aria-label={`Native mail engine ${label}`}
            className={
                primary ? 'mt-2 space-y-2.5' : 'mt-4 rounded-xl border p-4'
            }
        >
            {primary && (
                <div className="flex items-center justify-between gap-1.5">
                    <div
                        role="tablist"
                        aria-label="Inbox filter"
                        className="inline-flex items-center gap-1 rounded-xl border border-white/10 bg-[#070b14] p-1"
                    >
                        {(
                            [
                                ['priority', 'Priority'],
                                ['all', 'All'],
                                ['unread', 'Unread'],
                            ] as const
                        ).map(([id, text]) => (
                            <button
                                key={id}
                                type="button"
                                role="tab"
                                aria-selected={triageFilter === id}
                                onClick={() => {
                                    setTriageFilter(id);
                                    setSavedView('none');
                                }}
                                className={
                                    'inline-flex items-center gap-1 rounded-lg px-2.5 py-1 text-[11px] font-semibold transition ' +
                                    (triageFilter === id
                                        ? 'border border-rose-500/50 bg-rose-500/15 text-rose-200 shadow-[0_0_12px_-4px_rgba(244,63,94,0.6)]'
                                        : 'border border-transparent text-slate-400 hover:bg-white/[0.05] hover:text-slate-200')
                                }
                            >
                                {id === 'priority' && (
                                    <Zap
                                        className="size-3 text-rose-400"
                                        aria-hidden="true"
                                    />
                                )}
                                {text}
                                {id === 'unread' && unreadCount > 0 && (
                                    <span className="ml-0.5 rounded-full bg-red-500/25 px-1.5 text-[10px] text-red-200">
                                        {unreadCount}
                                    </span>
                                )}
                            </button>
                        ))}
                    </div>
                    <div className="flex items-center gap-1.5">
                        {visibleMessages.length > 0 && (
                            <button
                                type="button"
                                onClick={toggleSelectAll}
                                title={
                                    allVisibleChecked
                                        ? 'Deselect all'
                                        : 'Select all'
                                }
                                aria-label={
                                    allVisibleChecked
                                        ? 'Deselect all messages'
                                        : 'Select all messages'
                                }
                                className="inline-flex size-8 items-center justify-center rounded-lg border border-white/10 bg-white/[0.03] text-slate-300 transition hover:border-white/25 hover:text-white"
                            >
                                {allVisibleChecked ? (
                                    <CheckSquare className="size-3.5 text-rose-300" />
                                ) : (
                                    <Square className="size-3.5" />
                                )}
                            </button>
                        )}
                        <button
                            type="button"
                            disabled={activeBusy || actionBusy}
                            onClick={() => void load(0)}
                            title="Refresh native folder"
                            aria-label="Refresh native folder"
                            className="inline-flex size-8 items-center justify-center rounded-lg border border-white/10 bg-white/[0.03] text-slate-300 transition hover:border-rose-400/50 hover:bg-white/[0.07] hover:text-white disabled:opacity-50"
                        >
                            <RefreshCw
                                className={
                                    'size-3.5 ' +
                                    (activeBusy ? 'animate-spin' : '')
                                }
                                aria-hidden="true"
                            />
                        </button>
                    </div>
                </div>
            )}

            {primary && checkedIds.length > 0 && (
                <div
                    role="toolbar"
                    aria-label="Bulk mail actions"
                    className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-rose-500/35 bg-rose-500/10 px-2.5 py-2 text-[11px]"
                >
                    <span className="font-semibold text-rose-200">
                        {checkedIds.length} selected
                    </span>
                    <div className="flex flex-wrap items-center gap-1">
                        <button
                            type="button"
                            disabled={actionBusy}
                            onClick={() =>
                                void performAction('mark_read', checkedIds)
                            }
                            title="Mark selected as read"
                            className="inline-flex items-center gap-1 rounded-md border border-white/15 bg-white/[0.06] px-2 py-1 text-slate-100 hover:bg-white/15 disabled:opacity-50"
                        >
                            <MailOpen className="size-3" /> Read
                        </button>
                        <button
                            type="button"
                            disabled={actionBusy}
                            onClick={() =>
                                void performAction('mark_unread', checkedIds)
                            }
                            title="Mark selected as unread"
                            className="inline-flex items-center gap-1 rounded-md border border-white/15 bg-white/[0.06] px-2 py-1 text-slate-100 hover:bg-white/15 disabled:opacity-50"
                        >
                            <Mail className="size-3" /> Unread
                        </button>
                        <button
                            type="button"
                            disabled={actionBusy}
                            onClick={() =>
                                void performAction('star', checkedIds)
                            }
                            title="Star selected"
                            className="inline-flex items-center gap-1 rounded-md border border-white/15 bg-white/[0.06] px-2 py-1 text-amber-200 hover:bg-amber-500/20 disabled:opacity-50"
                        >
                            <Star className="size-3" /> Star
                        </button>
                        {folder !== 'archive' && (
                            <button
                                type="button"
                                disabled={actionBusy}
                                onClick={() =>
                                    void performAction('archive', checkedIds)
                                }
                                title="Archive selected"
                                className="inline-flex items-center gap-1 rounded-md border border-white/15 bg-white/[0.06] px-2 py-1 text-slate-100 hover:bg-white/15 disabled:opacity-50"
                            >
                                <Archive className="size-3" /> Archive
                            </button>
                        )}
                        {folder === 'trash' ? (
                            <>
                                <button
                                    type="button"
                                    disabled={actionBusy}
                                    onClick={() =>
                                        void performAction(
                                            'restore',
                                            checkedIds,
                                        )
                                    }
                                    title="Restore selected to Inbox"
                                    className="inline-flex items-center gap-1 rounded-md border border-emerald-400/35 bg-emerald-500/15 px-2 py-1 text-emerald-200 hover:bg-emerald-500/25 disabled:opacity-50"
                                >
                                    <RotateCcw className="size-3" /> Restore
                                </button>
                                <button
                                    type="button"
                                    disabled={actionBusy}
                                    onClick={() => {
                                        if (
                                            window.confirm(
                                                `Permanently delete ${checkedIds.length} selected ${checkedIds.length === 1 ? 'message' : 'messages'}? This cannot be undone.`,
                                            )
                                        ) {
                                            void performAction(
                                                'delete_forever',
                                                checkedIds,
                                            );
                                        }
                                    }}
                                    title="Permanently delete selected messages"
                                    className="inline-flex items-center gap-1 rounded-md border border-red-500/45 bg-red-500/20 px-2 py-1 text-red-100 hover:bg-red-500/30 disabled:opacity-50"
                                >
                                    <Trash2 className="size-3" /> Delete forever
                                </button>
                            </>
                        ) : (
                            <>
                                {folder !== 'junk' && (
                                    <button
                                        type="button"
                                        disabled={actionBusy}
                                        onClick={() =>
                                            void performAction(
                                                'spam',
                                                checkedIds,
                                            )
                                        }
                                        title="Mark selected as Spam"
                                        className="inline-flex items-center gap-1 rounded-md border border-amber-400/30 bg-amber-500/10 px-2 py-1 text-amber-200 hover:bg-amber-500/20 disabled:opacity-50"
                                    >
                                        <ShieldAlert className="size-3" /> Spam
                                    </button>
                                )}
                                <button
                                    type="button"
                                    disabled={actionBusy}
                                    onClick={() =>
                                        void performAction('trash', checkedIds)
                                    }
                                    title="Move selected to Trash"
                                    className="inline-flex items-center gap-1 rounded-md border border-red-500/40 bg-red-500/15 px-2 py-1 text-red-200 hover:bg-red-500/25 disabled:opacity-50"
                                >
                                    <Trash2 className="size-3" /> Delete
                                </button>
                            </>
                        )}
                    </div>
                </div>
            )}

            <div className="flex flex-wrap items-center justify-between gap-2">
                {primary ? (
                    <div className="flex w-full items-center justify-between gap-2 text-[11px]">
                        <span className="inline-flex items-center gap-1.5 font-medium text-slate-300">
                            {label} ({activePage ? activePage.total : 0})
                            {unreadCount > 0 && (
                                <span className="text-red-300">
                                    · {unreadCount} unread
                                </span>
                            )}
                        </span>
                        <span
                            role="status"
                            aria-live="polite"
                            title="Shortcuts: J/K · S · U · E · Del"
                            className="text-muted-foreground text-[11px]"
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
                        </span>
                    </div>
                ) : (
                    <div>
                        <h3 className="text-sm font-semibold">
                            Native mail engine · {label}
                        </h3>
                        <p className="text-muted-foreground mt-1 text-xs">
                            Authenticated native mail with read/unread, star,
                            archive, and trash controls.
                        </p>
                    </div>
                )}
                {!primary && (
                    <button
                        type="button"
                        disabled={activeBusy}
                        onClick={() => void load(0)}
                        className="inline-flex min-h-8 items-center gap-1.5 rounded-lg border border-white/15 bg-white/[0.03] px-2.5 text-xs font-semibold text-slate-200 transition hover:border-red-400/50 hover:bg-white/[0.07] hover:text-white disabled:opacity-50"
                    >
                        {activeBusy ? 'Loading…' : 'Load latest'}
                    </button>
                )}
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

            {folder === 'trash' &&
                activePage &&
                activePage.messages.length > 0 && (
                    <div
                        role="region"
                        aria-label="Trash actions"
                        className="mt-2 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-red-500/35 bg-red-500/10 px-3 py-2 text-xs text-red-100"
                    >
                        <span>
                            Trash holds {activePage.total}{' '}
                            {activePage.total === 1 ? 'message' : 'messages'}.
                            Restore to Inbox or permanently empty this page.
                        </span>
                        <button
                            type="button"
                            disabled={actionBusy || activeBusy}
                            onClick={() => {
                                const ids = activePage.messages.map(
                                    (m) => m.id,
                                );
                                if (ids.length === 0) return;
                                if (
                                    !window.confirm(
                                        `Permanently delete ${ids.length} ${ids.length === 1 ? 'message' : 'messages'} from Trash? This cannot be undone.`,
                                    )
                                ) {
                                    return;
                                }
                                void performAction('delete_forever', ids, {
                                    silent: true,
                                }).then((ok) => {
                                    if (ok) void load(0);
                                });
                            }}
                            className="inline-flex min-h-7 items-center gap-1 rounded-lg border border-red-400/50 bg-red-500/25 px-2.5 py-1 text-[11px] font-bold text-white transition hover:bg-red-500/40 disabled:opacity-50"
                        >
                            <Trash2 className="size-3" /> Empty Trash
                        </button>
                    </div>
                )}

            {undoToast && (
                <div
                    role="status"
                    aria-live="polite"
                    className="flex items-center justify-between gap-2 rounded-xl border border-emerald-500/35 bg-emerald-500/15 px-3 py-2 text-xs text-emerald-100"
                >
                    <span>{undoToast.message}</span>
                    <button
                        type="button"
                        disabled={actionBusy}
                        onClick={() => {
                            const toast = undoToast;
                            setUndoToast(null);
                            if (undoTimerRef.current) {
                                window.clearTimeout(undoTimerRef.current);
                                undoTimerRef.current = null;
                            }
                            void performAction(toast.action, toast.ids, {
                                fromFolder: toast.targetFolder,
                                silent: true,
                            }).then((ok) => {
                                if (ok) void load(0);
                            });
                        }}
                        className="inline-flex items-center gap-1 rounded-md border border-emerald-300/40 bg-emerald-500/20 px-2 py-0.5 text-[11px] font-semibold text-white hover:bg-emerald-500/30"
                    >
                        <Undo2 className="size-3" /> Undo
                    </button>
                </div>
            )}

            {activePage && (
                <>
                    <ul
                        className={
                            primary
                                ? 'kmj-mail-native-list mt-2 space-y-1.5 pr-0.5'
                                : 'mt-2 divide-y'
                        }
                    >
                        {visibleMessages.map((message, index) => {
                            const originalIndex =
                                activePage.messages.indexOf(message);
                            const isSelected = selectedId === message.id;
                            const isChecked = checkedIds.includes(message.id);
                            const sender = senderLabel(message);
                            const stamp = formatIstStamp(
                                message.receivedAt,
                                message.receivedAt,
                            );
                            const bucket = primary
                                ? dateBucketLabel(message.receivedAt)
                                : null;
                            const prevBucket =
                                primary && index > 0
                                    ? dateBucketLabel(
                                          visibleMessages[index - 1].receivedAt,
                                      )
                                    : null;
                            const showBucket = primary && bucket !== prevBucket;
                            return (
                                <li
                                    key={message.id}
                                    className={primary ? 'list-none' : 'py-3'}
                                >
                                    {showBucket && (
                                        <div className="mt-2 mb-1 px-1 text-[11px] font-semibold tracking-wide text-slate-300 first:mt-0">
                                            {bucket}
                                        </div>
                                    )}
                                    <div
                                        className={
                                            primary
                                                ? 'group relative rounded-xl border transition ' +
                                                  (isSelected
                                                      ? 'border-rose-500/80 bg-gradient-to-r from-[#5a122e]/65 via-[#2a1127]/55 to-[#121426]/65 shadow-[0_0_22px_-7px_rgba(244,63,94,0.75)]'
                                                      : isChecked
                                                        ? 'border-rose-400/50 bg-rose-500/10'
                                                        : 'border-white/[0.08] bg-[#0c1220]/90 hover:border-white/20 hover:bg-[#121a2d]')
                                                : ''
                                        }
                                    >
                                        <div className="flex items-start">
                                            {primary && (
                                                <button
                                                    type="button"
                                                    role="checkbox"
                                                    aria-checked={isChecked}
                                                    onClick={() =>
                                                        toggleChecked(
                                                            message.id,
                                                        )
                                                    }
                                                    aria-label={
                                                        isChecked
                                                            ? `Deselect ${message.subject || 'message'}`
                                                            : `Select ${message.subject || 'message'}`
                                                    }
                                                    className="mt-3 ml-2 shrink-0 text-slate-500 transition hover:text-white"
                                                >
                                                    {isChecked ? (
                                                        <CheckSquare className="size-3.5 text-rose-400" />
                                                    ) : (
                                                        <Square className="size-3.5" />
                                                    )}
                                                </button>
                                            )}
                                            <button
                                                type="button"
                                                disabled={
                                                    activeBusy ||
                                                    activePage.missing.length >
                                                        0
                                                }
                                                onClick={() =>
                                                    void load(
                                                        activePage.position,
                                                        {
                                                            message,
                                                            index:
                                                                originalIndex >=
                                                                0
                                                                    ? originalIndex
                                                                    : index,
                                                        },
                                                    )
                                                }
                                                className={
                                                    (primary
                                                        ? 'p-2.5 pl-2 '
                                                        : '') +
                                                    'min-w-0 flex-1 text-left disabled:opacity-50'
                                                }
                                            >
                                                {primary ? (
                                                    <div className="flex items-start gap-2.5">
                                                        <div className="relative mt-0.5 shrink-0">
                                                            <div
                                                                aria-hidden="true"
                                                                className={
                                                                    'flex size-9 items-center justify-center rounded-lg bg-gradient-to-br text-xs font-bold text-white shadow-inner ' +
                                                                    avatarTone(
                                                                        sender,
                                                                    )
                                                                }
                                                            >
                                                                {senderInitials(
                                                                    sender,
                                                                )}
                                                            </div>
                                                            {!message.isRead && (
                                                                <span
                                                                    aria-hidden="true"
                                                                    className="absolute -top-0.5 -right-0.5 size-2.5 rounded-full border-2 border-[#08101c] bg-red-500"
                                                                />
                                                            )}
                                                        </div>
                                                        <div className="min-w-0 flex-1">
                                                            <div className="flex items-baseline justify-between gap-2">
                                                                <span
                                                                    className={
                                                                        'truncate text-xs ' +
                                                                        (!message.isRead
                                                                            ? 'font-bold text-white'
                                                                            : 'font-medium text-slate-300')
                                                                    }
                                                                >
                                                                    {sender}
                                                                </span>
                                                                <span className="shrink-0 text-[10px] text-slate-300/85 tabular-nums">
                                                                    {stamp.slice(
                                                                        0,
                                                                        14,
                                                                    )}
                                                                </span>
                                                            </div>
                                                            <div className="mt-0.5 flex items-center justify-between gap-2">
                                                                <p
                                                                    className={
                                                                        'min-w-0 flex-1 truncate text-[13px] ' +
                                                                        (!message.isRead
                                                                            ? 'font-semibold text-slate-50'
                                                                            : 'font-normal text-slate-300')
                                                                    }
                                                                >
                                                                    {message.subject ||
                                                                        '(No subject)'}
                                                                </p>
                                                            </div>
                                                            {(!message.isRead ||
                                                                message.isFlagged ||
                                                                message.hasAttachment) && (
                                                                <div className="mt-1.5 flex flex-wrap items-center gap-1.5 text-[10px]">
                                                                    {!message.isRead && (
                                                                        <span className="rounded-full bg-red-500/20 px-1.5 py-0.5 font-semibold text-red-200">
                                                                            Unread
                                                                        </span>
                                                                    )}
                                                                    {message.isFlagged && (
                                                                        <span className="inline-flex items-center gap-0.5 rounded-full bg-amber-500/20 px-1.5 py-0.5 font-medium text-amber-200">
                                                                            <Star
                                                                                className="size-2.5 fill-amber-300"
                                                                                aria-hidden="true"
                                                                            />
                                                                            Starred
                                                                        </span>
                                                                    )}
                                                                    {message.hasAttachment && (
                                                                        <span className="inline-flex items-center gap-0.5 rounded-full bg-white/[0.08] px-1.5 py-0.5 text-slate-200">
                                                                            <Paperclip
                                                                                className="size-2.5"
                                                                                aria-hidden="true"
                                                                            />
                                                                            Attachment
                                                                        </span>
                                                                    )}
                                                                </div>
                                                            )}
                                                        </div>
                                                    </div>
                                                ) : (
                                                    <>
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
                                                            {sender}
                                                        </p>
                                                        <p className="text-muted-foreground mt-1 text-[11px]">
                                                            {stamp} ·{' '}
                                                            {message.isRead
                                                                ? 'Read'
                                                                : 'Unread'}
                                                            {message.isFlagged
                                                                ? ' · Starred'
                                                                : ''}
                                                            {message.hasAttachment
                                                                ? ' · Has attachment'
                                                                : ''}
                                                        </p>
                                                    </>
                                                )}
                                            </button>
                                        </div>

                                        {primary && (
                                            <div className="absolute right-2 bottom-2 hidden items-center gap-1 rounded-lg border border-white/15 bg-[#090f1d]/95 p-1 shadow-lg group-hover:flex focus-within:flex">
                                                <button
                                                    type="button"
                                                    disabled={actionBusy}
                                                    onClick={(e) => {
                                                        e.stopPropagation();
                                                        void performAction(
                                                            message.isFlagged
                                                                ? 'unstar'
                                                                : 'star',
                                                            [message.id],
                                                        );
                                                    }}
                                                    title={
                                                        message.isFlagged
                                                            ? 'Remove star'
                                                            : 'Star'
                                                    }
                                                    aria-label={
                                                        message.isFlagged
                                                            ? 'Remove star'
                                                            : 'Star message'
                                                    }
                                                    className="rounded p-1 text-slate-300 hover:bg-amber-500/20 hover:text-amber-300"
                                                >
                                                    <Star
                                                        className={
                                                            'size-3.5 ' +
                                                            (message.isFlagged
                                                                ? 'fill-amber-400 text-amber-400'
                                                                : '')
                                                        }
                                                    />
                                                </button>
                                                <button
                                                    type="button"
                                                    disabled={actionBusy}
                                                    onClick={(e) => {
                                                        e.stopPropagation();
                                                        void performAction(
                                                            message.isRead
                                                                ? 'mark_unread'
                                                                : 'mark_read',
                                                            [message.id],
                                                        );
                                                    }}
                                                    title={
                                                        message.isRead
                                                            ? 'Mark unread'
                                                            : 'Mark read'
                                                    }
                                                    aria-label={
                                                        message.isRead
                                                            ? 'Mark unread'
                                                            : 'Mark read'
                                                    }
                                                    className="rounded p-1 text-slate-300 hover:bg-white/10 hover:text-white"
                                                >
                                                    {message.isRead ? (
                                                        <Mail className="size-3.5" />
                                                    ) : (
                                                        <MailOpen className="size-3.5" />
                                                    )}
                                                </button>
                                                {folder !== 'archive' && (
                                                    <button
                                                        type="button"
                                                        disabled={actionBusy}
                                                        onClick={(e) => {
                                                            e.stopPropagation();
                                                            void performAction(
                                                                'archive',
                                                                [message.id],
                                                            );
                                                        }}
                                                        title="Archive"
                                                        aria-label="Archive message"
                                                        className="rounded p-1 text-slate-300 hover:bg-white/10 hover:text-white"
                                                    >
                                                        <Archive className="size-3.5" />
                                                    </button>
                                                )}
                                                {folder === 'trash' ? (
                                                    <button
                                                        type="button"
                                                        disabled={actionBusy}
                                                        onClick={(e) => {
                                                            e.stopPropagation();
                                                            void performAction(
                                                                'restore',
                                                                [message.id],
                                                            );
                                                        }}
                                                        title="Restore to Inbox"
                                                        aria-label="Restore message"
                                                        className="rounded p-1 text-emerald-300 hover:bg-emerald-500/20"
                                                    >
                                                        <RotateCcw className="size-3.5" />
                                                    </button>
                                                ) : (
                                                    <button
                                                        type="button"
                                                        disabled={actionBusy}
                                                        onClick={(e) => {
                                                            e.stopPropagation();
                                                            void performAction(
                                                                'trash',
                                                                [message.id],
                                                            );
                                                        }}
                                                        title="Move to Trash"
                                                        aria-label="Move message to Trash"
                                                        className="rounded p-1 text-slate-300 hover:bg-red-500/20 hover:text-red-300"
                                                    >
                                                        <Trash2 className="size-3.5" />
                                                    </button>
                                                )}
                                            </div>
                                        )}
                                    </div>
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
                                        currentPreviewRef.current = null;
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
