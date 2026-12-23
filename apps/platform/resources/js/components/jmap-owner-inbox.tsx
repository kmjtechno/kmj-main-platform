import { formatIstDate, formatIstStamp } from '@/lib/format-ist-date-time';
import {
    Activity,
    Clock,
    Crown,
    Gem,
    Inbox,
    Layers,
    Paperclip,
    RefreshCw,
    Send,
    Settings,
    ShieldCheck,
    Sparkles,
    Star,
    Zap,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';

type Summary = {
    id: string;
    subject: string | null;
    from: { name: string | null; email: string }[];
    receivedAt: string;
    isRead: boolean;
    isFlagged: boolean;
    hasAttachment: boolean;
};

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

export type NativeSavedView =
    | 'none'
    | 'priority'
    | 'pending'
    | 'followup'
    | 'attachments';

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
    const [triageFilter, setTriageFilter] = useState<
        'priority' | 'all' | 'unread'
    >('all');
    const [savedView, setSavedView] = useState<NativeSavedView>('none');
    const [portalTargets, setPortalTargets] = useState<{
        heroTop: Element | null;
        hero: Element | null;
        folders: Element | null;
    }>({ heroTop: null, hero: null, folders: null });

    useEffect(() => {
        if (!primary) return;
        setPortalTargets({
            heroTop: document.querySelector(
                '.kmj-mail-approved-shell > .kmj-mail-hero .kmj-mail-hero-top',
            ),
            hero: document.querySelector(
                '.kmj-mail-approved-shell > .kmj-mail-hero',
            ),
            folders: document.querySelector(
                '.kmj-mail-approved-shell .kmj-mail-folders',
            ),
        });
    }, [primary]);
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
                const nextStats = {
                    folder,
                    total: result.inbox.total,
                    unread: result.inbox.messages.filter((m) => !m.isRead)
                        .length,
                };
                onStatsRef.current?.(nextStats);
                window.dispatchEvent(
                    new CustomEvent('kmj-mail-native-stats', {
                        detail: { ...nextStats, folderLabel: label },
                    }),
                );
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

    const openComposeFromHero = () => {
        const btn = document.querySelector<HTMLButtonElement>(
            '.kmj-mail-folders > button:first-child',
        );
        btn?.click();
    };

    const heroBadgesPortal =
        primary && portalTargets.heroTop
            ? createPortal(
                  <div
                      className="kmj-mail-hero-badges"
                      aria-label="KMJ Mail Enterprise highlights"
                  >
                      <span className="kmj-mail-hero-badge is-amber">
                          <Crown className="size-3.5" aria-hidden="true" />
                          Premium
                      </span>
                      <span className="kmj-mail-hero-badge is-indigo">
                          <Gem className="size-3.5" aria-hidden="true" />
                          World-Class UX
                      </span>
                      <span className="kmj-mail-hero-badge is-violet">
                          <Layers className="size-3.5" aria-hidden="true" />
                          Native KMJ Mail Engine
                      </span>
                  </div>,
                  portalTargets.heroTop,
              )
            : null;

    const heroStripPortal =
        primary && portalTargets.hero
            ? createPortal(
                  <div
                      className="kmj-mail-feature-strip"
                      aria-label="KMJ Mail Enterprise quick capabilities"
                  >
                      <button
                          type="button"
                          onClick={openComposeFromHero}
                          className="kmj-mail-feature-tile"
                      >
                          <Sparkles
                              className="size-4 shrink-0 text-rose-400"
                              aria-hidden="true"
                          />
                          <span>
                              <strong>AI Compose</strong>
                              <small>(Hindi/Hinglish)</small>
                          </span>
                      </button>
                      <a
                          href="/operator/mail?folder=sent"
                          className="kmj-mail-feature-tile"
                      >
                          <Send
                              className="size-4 shrink-0 text-sky-400"
                              aria-hidden="true"
                          />
                          <span>
                              <strong>Delivery</strong>
                              <small>Intelligence</small>
                          </span>
                      </a>
                      <a
                          href="#kmj-mail-help"
                          className="kmj-mail-feature-tile"
                      >
                          <ShieldCheck
                              className="size-4 shrink-0 text-fuchsia-400"
                              aria-hidden="true"
                          />
                          <span>
                              <strong>Private</strong>
                              <small>by Default</small>
                          </span>
                      </a>
                      <button
                          type="button"
                          disabled={activeBusy}
                          onClick={() => void load(0)}
                          className="kmj-mail-feature-tile"
                      >
                          <RefreshCw
                              className={
                                  'size-4 shrink-0 text-cyan-400 ' +
                                  (activeBusy ? 'animate-spin' : '')
                              }
                              aria-hidden="true"
                          />
                          <span>
                              <strong>JMAP</strong>
                              <small>Sync</small>
                          </span>
                      </button>
                      <button
                          type="button"
                          onClick={() => {
                              setSavedView((cur) =>
                                  cur === 'attachments'
                                      ? 'none'
                                      : 'attachments',
                              );
                              setTriageFilter('all');
                          }}
                          className="kmj-mail-feature-tile"
                      >
                          <Paperclip
                              className="size-4 shrink-0 text-sky-300"
                              aria-hidden="true"
                          />
                          <span>
                              <strong>Attachments</strong>
                              <small>(Policy &amp; Scan)</small>
                          </span>
                      </button>
                      <button
                          type="button"
                          onClick={() => {
                              setTriageFilter('priority');
                              setSavedView('none');
                          }}
                          className="kmj-mail-feature-tile"
                      >
                          <Inbox
                              className="size-4 shrink-0 text-rose-400"
                              aria-hidden="true"
                          />
                          <span>
                              <strong>Priority</strong>
                              <small>Inbox</small>
                          </span>
                      </button>
                      <a
                          href="#kmj-ai-copilot"
                          className="kmj-mail-feature-tile"
                      >
                          <Activity
                              className="size-4 shrink-0 text-emerald-400"
                              aria-hidden="true"
                          />
                          <span>
                              <strong>Queues &amp;</strong>
                              <small>Health</small>
                          </span>
                      </a>
                      <a
                          href="/operator/mail-engine"
                          className="kmj-mail-feature-tile"
                      >
                          <Settings
                              className="size-4 shrink-0 text-violet-300"
                              aria-hidden="true"
                          />
                          <span>
                              <strong>KMJ Mail Engine</strong>
                              <small>Admin</small>
                          </span>
                      </a>
                  </div>,
                  portalTargets.hero,
              )
            : null;

    const savedViewsPortal =
        primary && portalTargets.folders
            ? createPortal(
                  <div className="kmj-mail-saved-views mt-3 border-t border-white/10 pt-3">
                      <div className="mb-1 flex items-center justify-between gap-2 px-2 text-xs font-bold text-slate-200">
                          <span>Saved Views</span>
                          {savedView !== 'none' && (
                              <button
                                  type="button"
                                  onClick={() => setSavedView('none')}
                                  className="text-[10px] font-medium text-rose-400 hover:underline"
                              >
                                  Clear
                              </button>
                          )}
                      </div>
                      {(
                          [
                              ['pending', 'My Pending', Clock],
                              ['followup', 'Follow-up', Star],
                              ['attachments', 'With Attachments', Paperclip],
                          ] as const
                      ).map(([id, name, Icon]) => (
                          <button
                              key={id}
                              type="button"
                              onClick={() =>
                                  setSavedView((cur) =>
                                      cur === id ? 'none' : id,
                                  )
                              }
                              className={
                                  'flex min-h-8 w-full items-center gap-2 rounded-lg px-2 text-left text-xs transition ' +
                                  (savedView === id
                                      ? 'bg-rose-500/15 font-semibold text-rose-200'
                                      : 'text-slate-300 hover:bg-white/[0.06]')
                              }
                          >
                              <Icon
                                  className="size-3.5 shrink-0 text-slate-400"
                                  aria-hidden="true"
                              />
                              <span>{name}</span>
                          </button>
                      ))}
                  </div>,
                  portalTargets.folders,
              )
            : null;

    return (
        <>
            {heroBadgesPortal}
            {heroStripPortal}
            {savedViewsPortal}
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
                                </button>
                            ))}
                        </div>
                        <button
                            type="button"
                            disabled={activeBusy}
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
                )}
                <div className="flex flex-wrap items-center justify-between gap-2">
                    {primary ? (
                        <div className="flex w-full items-center justify-between gap-2 text-[11px]">
                            <span className="inline-flex items-center gap-1.5 font-medium text-slate-300">
                                <Zap
                                    className="size-3 text-rose-400"
                                    aria-hidden="true"
                                />
                                {label} ({activePage ? activePage.total : 0}) ·
                                Prioritized by AI
                            </span>
                            <span
                                role="status"
                                aria-live="polite"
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
                                Read-only native mail. Plain-text preview; no
                                attachment downloads.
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
                                      : activePage.total +
                                        ' messages in ' +
                                        label
                                  : 'Not loaded.')}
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
                                              visibleMessages[index - 1]
                                                  .receivedAt,
                                          )
                                        : null;
                                const showBucket =
                                    primary && bucket !== prevBucket;
                                return (
                                    <li
                                        key={message.id}
                                        className={
                                            primary ? 'list-none' : 'py-3'
                                        }
                                    >
                                        {showBucket && (
                                            <div className="mt-2 mb-1 px-1 text-[11px] font-semibold tracking-wide text-slate-400 first:mt-0">
                                                {bucket}
                                            </div>
                                        )}
                                        <div
                                            className={
                                                primary
                                                    ? 'rounded-xl border transition ' +
                                                      (isSelected
                                                          ? 'border-rose-500/80 bg-gradient-to-r from-[#5a122e]/65 via-[#2a1127]/55 to-[#121426]/65 shadow-[0_0_22px_-7px_rgba(244,63,94,0.75)]'
                                                          : 'border-white/[0.07] bg-[#0c1220]/85 hover:border-white/15 hover:bg-[#121a2d]')
                                                    : ''
                                            }
                                        >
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
                                                    (primary ? 'p-2.5 ' : '') +
                                                    'w-full text-left disabled:opacity-50'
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
                                                                <span className="shrink-0 text-[10px] text-slate-400 tabular-nums">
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
                                                                <Star
                                                                    className={
                                                                        'size-3.5 shrink-0 ' +
                                                                        (message.isFlagged
                                                                            ? 'fill-amber-400 text-amber-400'
                                                                            : 'text-slate-600')
                                                                    }
                                                                    aria-hidden="true"
                                                                />
                                                            </div>
                                                            {(!message.isRead ||
                                                                message.isFlagged ||
                                                                message.hasAttachment) && (
                                                                <div className="mt-1.5 flex flex-wrap items-center gap-1.5 text-[10px]">
                                                                    {!message.isRead && (
                                                                        <span className="rounded-full bg-red-500/15 px-1.5 py-0.5 font-semibold text-red-300">
                                                                            Unread
                                                                        </span>
                                                                    )}
                                                                    {message.isFlagged && (
                                                                        <span className="inline-flex items-center gap-0.5 rounded-full bg-amber-500/15 px-1.5 py-0.5 font-medium text-amber-300">
                                                                            <Star
                                                                                className="size-2.5"
                                                                                aria-hidden="true"
                                                                            />
                                                                            Starred
                                                                        </span>
                                                                    )}
                                                                    {message.hasAttachment && (
                                                                        <span className="inline-flex items-center gap-0.5 rounded-full bg-white/[0.06] px-1.5 py-0.5 text-slate-300">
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
                                            Math.max(
                                                0,
                                                activePage.position - 40,
                                            ),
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
        </>
    );
}
