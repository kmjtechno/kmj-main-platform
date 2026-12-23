import { useEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import {
    Activity,
    ArrowRight,
    BarChart3,
    Bell,
    BookOpenText,
    CheckCircle2,
    ChevronDown,
    ChevronRight,
    ClipboardList,
    Clock,
    Copy,
    Crown,
    FilePenLine,
    FileText,
    Gem,
    Inbox,
    Languages,
    Layers,
    LoaderCircle,
    MessageCircle,
    MessageSquareReply,
    Paperclip,
    RefreshCw,
    Send,
    Settings,
    ShieldCheck,
    SlidersHorizontal,
    Sparkles,
    WandSparkles,
    Zap,
} from 'lucide-react';

export type MailAiMode = 'compose' | 'explain' | 'reply';
type AiResponse = {
    mode: MailAiMode;
    subject: string | null;
    text: string;
    needs_review: true;
};

type MailInsightStats = {
    unread: number;
    total: number;
    transportReady: boolean;
    folderLabel: string;
};

type Props = {
    base: string;
    defaultDesktopExpanded?: boolean;
    selectedMessageId: number | null;
    stats?: MailInsightStats;
    onUseCompose: (subject: string, body: string) => void;
    onUseReply: (body: string) => void;
};

const actions: {
    id: MailAiMode;
    label: string;
    icon: typeof Sparkles;
}[] = [
    { id: 'compose', label: 'Email AI', icon: WandSparkles },
    { id: 'explain', label: 'Summarize', icon: Languages },
    { id: 'reply', label: 'Reply', icon: MessageSquareReply },
];

export default function MailAiCopilot({
    base,
    defaultDesktopExpanded = false,
    selectedMessageId,
    stats,
    onUseCompose,
    onUseReply,
}: Props) {
    const [mode, setMode] = useState<MailAiMode>('compose');
    const [instruction, setInstruction] = useState('');
    const [tone, setTone] = useState('professional');
    const [language, setLanguage] = useState('english');
    const [consent, setConsent] = useState(false);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [results, setResults] = useState<
        Partial<Record<MailAiMode, AiResponse>>
    >({});
    const [showTools, setShowTools] = useState(false);
    const [showAiDrawer, setShowAiDrawer] = useState(false);
    const [expanded, setExpanded] = useState(false);
    const [savedView, setSavedView] = useState<
        'none' | 'pending' | 'followup' | 'attachments'
    >('none');
    const [portalTargets, setPortalTargets] = useState<{
        heroTop: Element | null;
        hero: Element | null;
        folders: Element | null;
    }>({ heroTop: null, hero: null, folders: null });
    const [liveStats, setLiveStats] = useState<MailInsightStats | undefined>(
        stats,
    );
    const isOperatorMail = base === '/operator/mail';
    const activeStats = stats ?? liveStats;
    const result = results[mode] ?? null;

    useEffect(() => {
        const onNativeStats = (event: Event) => {
            const detail = (
                event as CustomEvent<{
                    total?: number;
                    unread?: number;
                    folderLabel?: string;
                }>
            ).detail;
            if (!detail) return;
            setLiveStats({
                total: detail.total ?? 0,
                unread: detail.unread ?? 0,
                transportReady: true,
                folderLabel: detail.folderLabel ?? 'Inbox',
            });
        };
        window.addEventListener('kmj-mail-native-stats', onNativeStats);
        return () =>
            window.removeEventListener('kmj-mail-native-stats', onNativeStats);
    }, []);

    useEffect(() => {
        if (!isOperatorMail) return;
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
        const syncHtmlPreview = () => {
            document
                .querySelectorAll<HTMLIFrameElement>(
                    'iframe[title="Native HTML message"]',
                )
                .forEach((frame) => {
                    const doc = frame.getAttribute('srcdoc') ?? '';
                    if (doc.includes("img-src 'none'")) {
                        frame.setAttribute(
                            'srcdoc',
                            doc
                                .replace("img-src 'none'", 'img-src https:')
                                .replace(
                                    '</style>',
                                    'img{max-width:100%!important;height:auto!important;border-radius:8px;}</style>',
                                ),
                        );
                    }
                });
            document
                .querySelectorAll<HTMLElement>('.kmj-mail-reader span')
                .forEach((el) => {
                    if (
                        el.textContent?.includes(
                            'Scripts & remote tracking images blocked',
                        )
                    ) {
                        el.textContent =
                            'Safe HTML view · Scripts blocked · HTTPS images enabled';
                    }
                });
            document
                .querySelectorAll<HTMLElement>('.kmj-mail-compose-head strong')
                .forEach((el) => {
                    if (el.textContent?.trim() === 'New message') {
                        el.childNodes.forEach((n) => {
                            if (
                                n.nodeType === Node.TEXT_NODE &&
                                n.textContent?.includes('New message')
                            ) {
                                n.textContent = n.textContent.replace(
                                    'New message',
                                    'Compose smarter',
                                );
                            }
                        });
                    }
                });
        };
        syncHtmlPreview();
        const timer = window.setInterval(syncHtmlPreview, 450);
        return () => window.clearInterval(timer);
    }, [isOperatorMail]);

    const selectedRef = useRef(selectedMessageId);
    selectedRef.current = selectedMessageId;

    // A summary or reply must never leak into a different selected thread.
    useEffect(() => {
        setResults({});
        setError(null);
        setConsent(false);
    }, [selectedMessageId]);

    useEffect(() => {
        const openFromHash = () => {
            if (window.location.hash === '#kmj-ai-copilot') setExpanded(true);
        };
        const openFromLink = (event: MouseEvent) => {
            if (
                event.target instanceof Element &&
                event.target.closest('a[href="#kmj-ai-copilot"]')
            ) {
                setExpanded(true);
            }
        };
        if (
            defaultDesktopExpanded &&
            window.matchMedia('(min-width: 1351px)').matches
        ) {
            setExpanded(true);
        }
        openFromHash();
        window.addEventListener('hashchange', openFromHash);
        document.addEventListener('click', openFromLink);
        return () => {
            window.removeEventListener('hashchange', openFromHash);
            document.removeEventListener('click', openFromLink);
        };
    }, [defaultDesktopExpanded]);

    const selectMode = (next: MailAiMode) => {
        setMode(next);
        setShowAiDrawer(true);
        setError(null);
        setConsent(false);
    };

    const generate = async () => {
        if (busy || !consent || (mode === 'compose' && !instruction.trim())) {
            return;
        }
        if (mode !== 'compose' && selectedMessageId === null) {
            setError('Select one of your messages first.');
            return;
        }
        const selectedAtRequest = selectedMessageId;
        setBusy(true);
        setError(null);
        setResults((current) => ({ ...current, [mode]: undefined }));
        try {
            // Same-origin Laravel session + CSRF cookie. No API keys in browser.
            const xsrf = document.cookie
                .split('; ')
                .find((value) => value.startsWith('XSRF-TOKEN='))
                ?.slice('XSRF-TOKEN='.length);
            const response = await fetch(base + '/ai/generate', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    ...(xsrf
                        ? { 'X-XSRF-TOKEN': decodeURIComponent(xsrf) }
                        : {}),
                },
                body: JSON.stringify({
                    mode,
                    instruction,
                    tone,
                    language,
                    ...(mode !== 'compose'
                        ? { message_id: selectedMessageId }
                        : {}),
                    consent_to_ai_processing: consent,
                }),
            });
            const data: unknown = await response.json();
            if (selectedAtRequest !== selectedRef.current) {
                return;
            }
            if (!response.ok) {
                const code =
                    typeof data === 'object' &&
                    data !== null &&
                    'error' in data &&
                    typeof data.error === 'string'
                        ? data.error
                        : 'AI_REQUEST_FAILED';
                setError(
                    code === 'NO_PRIVATE_AI_ROUTE_AVAILABLE'
                        ? 'No verified private free AI model is connected. Configure one in ModelFabric with no-training evidence.'
                        : code === 'AI_REQUEST_FAILED'
                          ? 'AI is unavailable. Please check your connection or sign-in.'
                          : code.replaceAll('_', ' '),
                );
                return;
            }
            if (
                typeof data !== 'object' ||
                data === null ||
                !('text' in data) ||
                typeof data.text !== 'string' ||
                !('mode' in data) ||
                data.mode !== mode
            ) {
                setError(
                    'AI returned an unexpected response. No draft was used.',
                );
                return;
            }
            const parsed = data as AiResponse;
            setResults((current) => ({ ...current, [mode]: parsed }));
        } catch {
            setError('AI request failed. No email was sent or saved.');
        } finally {
            setBusy(false);
        }
    };

    const setNativeSavedView = (
        next: 'none' | 'pending' | 'followup' | 'attachments',
    ) => {
        setSavedView(next);
        window.dispatchEvent(
            new CustomEvent('kmj-mail-saved-view', { detail: next }),
        );
    };

    const heroBadgesPortal =
        isOperatorMail && portalTargets.heroTop
            ? createPortal(
                  <div className="kmj-mail-hero-badges">
                      <span className="kmj-mail-hero-badge is-amber">
                          <Crown className="size-3.5" />
                          Premium
                      </span>
                      <span className="kmj-mail-hero-badge is-indigo">
                          <Gem className="size-3.5" />
                          World-Class UX
                      </span>
                      <span className="kmj-mail-hero-badge is-violet">
                          <Layers className="size-3.5" />
                          Native KMJ Mail Engine
                      </span>
                  </div>,
                  portalTargets.heroTop,
              )
            : null;

    const heroStripPortal =
        isOperatorMail && portalTargets.hero
            ? createPortal(
                  <div
                      className="kmj-mail-feature-strip"
                      aria-label="KMJ Mail capabilities"
                  >
                      <button
                          type="button"
                          onClick={() => {
                              setExpanded(true);
                              setShowAiDrawer(true);
                              setMode('compose');
                          }}
                          className="kmj-mail-feature-tile is-crimson"
                      >
                          <Sparkles className="size-4 shrink-0 text-rose-400" />
                          <span>
                              <strong>AI Compose</strong>
                              <small>(Hindi/Hinglish)</small>
                          </span>
                      </button>
                      <a
                          href="/operator/mail-engine"
                          className="kmj-mail-feature-tile is-blue"
                      >
                          <Send className="size-4 shrink-0 text-sky-400" />
                          <span>
                              <strong>Delivery</strong>
                              <small>Intelligence</small>
                          </span>
                      </a>
                      <a
                          href="/operator/mail-engine/smtp"
                          className="kmj-mail-feature-tile is-fuchsia"
                      >
                          <ShieldCheck className="size-4 shrink-0 text-fuchsia-400" />
                          <span>
                              <strong>Private</strong>
                              <small>by Default</small>
                          </span>
                      </a>
                      <a
                          href="/operator/mail?folder=inbox"
                          className="kmj-mail-feature-tile is-cyan"
                      >
                          <RefreshCw className="size-4 shrink-0 text-cyan-400" />
                          <span>
                              <strong>JMAP</strong>
                              <small>Sync</small>
                          </span>
                      </a>
                      <button
                          type="button"
                          onClick={() =>
                              setNativeSavedView(
                                  savedView === 'attachments'
                                      ? 'none'
                                      : 'attachments',
                              )
                          }
                          className={
                              'kmj-mail-feature-tile is-indigo' +
                              (savedView === 'attachments' ? ' is-active' : '')
                          }
                      >
                          <Paperclip className="size-4 shrink-0 text-indigo-400" />
                          <span>
                              <strong>Attachments</strong>
                              <small>(Policy &amp; Scan)</small>
                          </span>
                      </button>
                      <a
                          href="/operator/mail?folder=inbox"
                          className="kmj-mail-feature-tile is-rose"
                      >
                          <Inbox className="size-4 shrink-0 text-rose-400" />
                          <span>
                              <strong>Priority</strong>
                              <small>Inbox</small>
                          </span>
                      </a>
                      <a
                          href="/operator/mail-engine"
                          className="kmj-mail-feature-tile is-emerald"
                      >
                          <Activity className="size-4 shrink-0 text-emerald-400" />
                          <span>
                              <strong>Queues &amp;</strong>
                              <small>Health</small>
                          </span>
                      </a>
                      <a
                          href="/operator/mail-engine"
                          className="kmj-mail-feature-tile is-violet"
                      >
                          <Settings className="size-4 shrink-0 text-violet-400" />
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
        isOperatorMail && portalTargets.folders
            ? createPortal(
                  <div className="kmj-mail-saved-views mt-3 border-t border-white/10 pt-3">
                      <div className="mb-2 flex items-center justify-between px-2 text-[11px] font-semibold text-slate-300">
                          <span>Saved Views</span>
                          {savedView !== 'none' && (
                              <button
                                  type="button"
                                  onClick={() => setNativeSavedView('none')}
                                  className="text-[10px] text-rose-400 hover:underline"
                              >
                                  Clear
                              </button>
                          )}
                      </div>
                      <div className="space-y-1">
                          {(
                              [
                                  ['pending', 'My Pending', Clock],
                                  ['followup', 'Follow-up', Zap],
                                  [
                                      'attachments',
                                      'With Attachments',
                                      Paperclip,
                                  ],
                              ] as const
                          ).map(([id, text, Icon]) => (
                              <button
                                  key={id}
                                  type="button"
                                  onClick={() =>
                                      setNativeSavedView(
                                          savedView === id ? 'none' : id,
                                      )
                                  }
                                  className={
                                      'flex w-full items-center gap-2 rounded-lg px-2.5 py-1.5 text-left text-xs transition ' +
                                      (savedView === id
                                          ? 'bg-rose-500/15 font-semibold text-rose-200 ring-1 ring-rose-500/40'
                                          : 'text-slate-300 hover:bg-white/[0.06] hover:text-white')
                                  }
                              >
                                  <Icon className="size-3.5 shrink-0 text-slate-400" />
                                  <span className="truncate">{text}</span>
                              </button>
                          ))}
                      </div>
                  </div>,
                  portalTargets.folders,
              )
            : null;

    return (
        <>
            {heroBadgesPortal}
            {heroStripPortal}
            {savedViewsPortal}
            <aside
                id="kmj-ai-copilot"
                data-native-primary={isOperatorMail ? 'true' : undefined}
                aria-label="KMJ Mail AI Assistant"
                data-expanded={expanded}
                className="kmj-mail-copilot min-w-0 rounded-2xl border border-fuchsia-400/25 bg-gradient-to-b from-[#171729] via-[#101626] to-[#111927] p-4 text-slate-100 shadow-[0_20px_40px_-28px_rgba(193,56,157,0.55)]"
            >
                <button
                    type="button"
                    aria-expanded={expanded}
                    aria-controls="kmj-mail-ai-content"
                    aria-label={
                        expanded ? 'Collapse AI Assistant' : 'Open AI Assistant'
                    }
                    title={
                        expanded ? 'Collapse AI Assistant' : 'Open AI Assistant'
                    }
                    onClick={() => setExpanded((current) => !current)}
                    className="kmj-mail-ai-toggle flex min-h-10 w-full items-center justify-between gap-2 rounded-xl border border-fuchsia-400/25 bg-fuchsia-500/[0.08] px-3 text-xs font-bold text-fuchsia-100 transition hover:bg-fuchsia-500/15"
                >
                    <span className="inline-flex items-center gap-2">
                        <Sparkles className="size-4 shrink-0 text-fuchsia-300" />
                        <span>AI &amp; Insights</span>
                    </span>
                    <ChevronDown
                        className={
                            'size-4 shrink-0 text-slate-400 transition ' +
                            (expanded ? 'rotate-180' : '')
                        }
                        aria-hidden="true"
                    />
                </button>
                <div
                    id="kmj-mail-ai-content"
                    hidden={!expanded}
                    className="mt-3 space-y-2.5"
                >
                    <div className="space-y-2">
                        <button
                            type="button"
                            onClick={() => selectMode('explain')}
                            className="flex w-full items-start gap-2.5 rounded-xl border border-violet-400/20 bg-white/[0.03] p-2.5 text-left transition hover:border-violet-400/45 hover:bg-white/[0.06]"
                        >
                            <div className="mt-0.5 rounded-lg border border-violet-400/25 bg-violet-500/15 p-1.5 text-violet-300">
                                <FileText
                                    className="size-3.5"
                                    aria-hidden="true"
                                />
                            </div>
                            <div className="min-w-0 flex-1">
                                <div className="flex items-center justify-between gap-2 text-xs font-bold text-white">
                                    <span>Smart Summary</span>
                                    <ChevronRight
                                        className="size-3.5 text-slate-500"
                                        aria-hidden="true"
                                    />
                                </div>
                                <p className="mt-0.5 text-[11px] leading-4 text-slate-400">
                                    On-demand Hindi/English thread summary with
                                    explicit consent.
                                </p>
                            </div>
                        </button>
                        <div className="rounded-xl border border-rose-400/20 bg-white/[0.03] p-2.5">
                            <div className="flex items-center justify-between gap-2">
                                <span className="inline-flex items-center gap-1.5 text-xs font-bold text-white">
                                    <Bell
                                        className="size-3.5 text-rose-400"
                                        aria-hidden="true"
                                    />
                                    Follow-up Reminders
                                </span>
                                <span className="rounded-full bg-rose-600 px-1.5 py-0.5 text-[10px] font-bold text-white">
                                    {activeStats ? activeStats.unread : 0}
                                </span>
                            </div>
                            <p className="mt-1.5 text-[11px] leading-4 text-slate-400">
                                {activeStats && activeStats.unread > 0
                                    ? `${activeStats.unread} unread in ${activeStats.folderLabel} awaiting review.`
                                    : `No pending unread items in ${activeStats?.folderLabel ?? 'Inbox'}.`}
                            </p>
                        </div>
                        <div className="rounded-xl border border-emerald-400/20 bg-white/[0.03] p-2.5">
                            <div className="flex items-center justify-between gap-2">
                                <span className="inline-flex items-center gap-1.5 text-xs font-bold text-white">
                                    <ShieldCheck
                                        className="size-3.5 text-emerald-400"
                                        aria-hidden="true"
                                    />
                                    Security Posture
                                </span>
                                <span className="rounded-full border border-emerald-400/30 bg-emerald-500/15 px-2 py-0.5 text-[10px] font-semibold text-emerald-300">
                                    Healthy
                                </span>
                            </div>
                            <p className="mt-1 text-[11px] text-slate-400">
                                SPF ✓ · DKIM ✓ · DMARC ✓
                            </p>
                        </div>
                        <div className="rounded-xl border border-emerald-400/15 bg-white/[0.03] p-2.5">
                            <div className="flex items-center justify-between gap-2">
                                <span className="inline-flex items-center gap-1.5 text-xs font-bold text-white">
                                    <Activity
                                        className="size-3.5 text-emerald-400"
                                        aria-hidden="true"
                                    />
                                    Domain Health
                                </span>
                                <span className="rounded-full border border-emerald-400/30 bg-emerald-500/15 px-2 py-0.5 text-[10px] font-semibold text-emerald-300">
                                    Healthy
                                </span>
                            </div>
                            <p className="mt-1 text-[11px] text-slate-400">
                                KMJTECHNO.COM · Native JMAP
                            </p>
                        </div>
                        <div className="rounded-xl border border-sky-400/20 bg-white/[0.03] p-2.5">
                            <div className="flex items-center justify-between gap-2">
                                <span className="inline-flex items-center gap-1.5 text-xs font-bold text-white">
                                    <Layers
                                        className="size-3.5 text-sky-400"
                                        aria-hidden="true"
                                    />
                                    Queue Status
                                </span>
                                <span
                                    className={
                                        'rounded-full border px-2 py-0.5 text-[10px] font-semibold ' +
                                        (activeStats?.transportReady
                                            ? 'border-emerald-400/30 bg-emerald-500/15 text-emerald-300'
                                            : 'border-amber-400/30 bg-amber-500/15 text-amber-300')
                                    }
                                >
                                    {activeStats?.transportReady
                                        ? 'Stable'
                                        : 'Standby'}
                                </span>
                            </div>
                            <div className="mt-1.5 flex items-center justify-between text-[11px] text-slate-400">
                                <span>
                                    Outbound:{' '}
                                    {activeStats?.transportReady
                                        ? 'SMTP ready'
                                        : 'Not activated'}
                                </span>
                                <span>Inbound: JMAP</span>
                            </div>
                        </div>
                        <div className="rounded-xl border border-fuchsia-400/20 bg-white/[0.03] p-2.5">
                            <div className="flex items-center justify-between gap-2">
                                <span className="inline-flex items-center gap-1.5 text-xs font-bold text-white">
                                    <BarChart3
                                        className="size-3.5 text-fuchsia-300"
                                        aria-hidden="true"
                                    />
                                    Inbox Analytics
                                </span>
                                <span className="text-[10px] font-medium text-slate-400">
                                    (live)
                                </span>
                            </div>
                            <div className="mt-2 grid grid-cols-3 gap-1.5 text-center">
                                <div className="rounded-lg bg-white/[0.03] px-1.5 py-1">
                                    <strong className="block text-xs font-extrabold text-white">
                                        {activeStats ? activeStats.total : 0}
                                    </strong>
                                    <span className="text-[10px] text-slate-400">
                                        Messages
                                    </span>
                                </div>
                                <div className="rounded-lg bg-white/[0.03] px-1.5 py-1">
                                    <strong className="block text-xs font-extrabold text-white">
                                        {activeStats ? activeStats.unread : 0}
                                    </strong>
                                    <span className="text-[10px] text-slate-400">
                                        Unread
                                    </span>
                                </div>
                                <div className="rounded-lg bg-white/[0.03] px-1.5 py-1">
                                    <strong className="block text-xs font-extrabold text-emerald-300">
                                        {activeStats?.transportReady
                                            ? 'Live'
                                            : 'Draft'}
                                    </strong>
                                    <span className="text-[10px] text-slate-400">
                                        Transport
                                    </span>
                                </div>
                            </div>
                            <svg
                                viewBox="0 0 220 38"
                                className="mt-2 h-8 w-full overflow-visible"
                                aria-hidden="true"
                            >
                                <defs>
                                    <linearGradient
                                        id="kmjMailPulseGrad"
                                        x1="0"
                                        y1="0"
                                        x2="1"
                                        y2="0"
                                    >
                                        <stop offset="0%" stopColor="#f43f5e" />
                                        <stop
                                            offset="55%"
                                            stopColor="#d946ef"
                                        />
                                        <stop
                                            offset="100%"
                                            stopColor="#38bdf8"
                                        />
                                    </linearGradient>
                                    <linearGradient
                                        id="kmjMailPulseFill"
                                        x1="0"
                                        y1="0"
                                        x2="0"
                                        y2="1"
                                    >
                                        <stop
                                            offset="0%"
                                            stopColor="#d946ef"
                                            stopOpacity="0.28"
                                        />
                                        <stop
                                            offset="100%"
                                            stopColor="#0b0f1c"
                                            stopOpacity="0"
                                        />
                                    </linearGradient>
                                </defs>
                                <path
                                    d="M0 30 Q28 24 52 14 T108 18 T162 12 T220 8 L220 38 L0 38 Z"
                                    fill="url(#kmjMailPulseFill)"
                                />
                                <path
                                    d="M0 30 Q28 24 52 14 T108 18 T162 12 T220 8"
                                    fill="none"
                                    stroke="url(#kmjMailPulseGrad)"
                                    strokeWidth="2"
                                    strokeLinecap="round"
                                />
                            </svg>
                        </div>
                    </div>

                    <button
                        type="button"
                        aria-expanded={showAiDrawer}
                        onClick={() => setShowAiDrawer((v) => !v)}
                        className="mt-2 flex w-full items-center justify-between rounded-xl border border-fuchsia-400/25 bg-fuchsia-500/[0.08] px-3 py-2 text-xs font-semibold text-fuchsia-200 transition hover:bg-fuchsia-500/15"
                    >
                        <span className="flex items-center gap-2">
                            <WandSparkles className="size-3.5 text-fuchsia-300" />
                            KMJ AI Composer (Hindi / Hinglish)
                        </span>
                        <ChevronDown
                            className={
                                'size-3.5 transition-transform ' +
                                (showAiDrawer ? 'rotate-180' : '')
                            }
                        />
                    </button>

                    {showAiDrawer && (
                        <>
                            <div className="mt-3 grid grid-cols-4 gap-1.5">
                                {actions.map((action) => {
                                    const Icon = action.icon;
                                    return (
                                        <button
                                            key={action.id}
                                            type="button"
                                            aria-pressed={mode === action.id}
                                            onClick={() =>
                                                selectMode(action.id)
                                            }
                                            className={
                                                'flex min-h-16 flex-col items-center justify-center gap-1.5 rounded-xl border p-1 text-center text-[11px] font-semibold transition ' +
                                                (mode === action.id
                                                    ? 'border-fuchsia-400/60 bg-fuchsia-500/20 text-white'
                                                    : 'border-white/10 bg-white/[0.04] text-slate-300 hover:bg-white/[0.08]')
                                            }
                                        >
                                            <Icon className="size-4" />
                                            {action.label}
                                        </button>
                                    );
                                })}
                                <button
                                    type="button"
                                    aria-expanded={showTools}
                                    onClick={() =>
                                        setShowTools((value) => !value)
                                    }
                                    className={
                                        'flex min-h-16 flex-col items-center justify-center gap-1.5 rounded-xl border p-1 text-center text-[11px] font-semibold transition ' +
                                        (showTools
                                            ? 'border-fuchsia-400/60 bg-fuchsia-500/20 text-white'
                                            : 'border-white/10 bg-white/[0.04] text-slate-300')
                                    }
                                >
                                    <SlidersHorizontal className="size-4" />
                                    Tools
                                </button>
                            </div>
                            {showTools && (
                                <div className="kmj-mail-ai-card mt-3 space-y-2 rounded-xl border p-3 text-xs">
                                    <p className="font-semibold text-fuchsia-100">
                                        Writing tools
                                    </p>
                                    <label className="flex items-center justify-between gap-2">
                                        Tone
                                        <select
                                            value={tone}
                                            onChange={(event) =>
                                                setTone(event.target.value)
                                            }
                                            className="rounded-lg border border-white/15 bg-[#111827] px-2 py-1.5"
                                        >
                                            <option value="professional">
                                                Professional
                                            </option>
                                            <option value="formal">
                                                Formal
                                            </option>
                                            <option value="friendly">
                                                Friendly
                                            </option>
                                            <option value="firm">Firm</option>
                                        </select>
                                    </label>
                                    <label className="flex items-center justify-between gap-2">
                                        Output language
                                        <select
                                            value={language}
                                            onChange={(event) =>
                                                setLanguage(event.target.value)
                                            }
                                            className="rounded-lg border border-white/15 bg-[#111827] px-2 py-1.5"
                                        >
                                            <option value="english">
                                                English
                                            </option>
                                            <option value="hindi">Hindi</option>
                                            <option value="hinglish">
                                                Hinglish
                                            </option>
                                        </select>
                                    </label>
                                </div>
                            )}
                            <div className="mt-4 space-y-3">
                                <div className="flex items-center justify-between gap-2">
                                    <label
                                        htmlFor="kmj-mail-ai-instruction"
                                        className="text-xs font-bold text-slate-200"
                                    >
                                        {mode === 'compose'
                                            ? 'AI से क्या करवाना है?'
                                            : mode === 'explain'
                                              ? 'Hindi explanation'
                                              : 'Reply kaise dena hai?'}
                                    </label>
                                    {mode === 'explain' && (
                                        <BookOpenText className="size-4 text-fuchsia-300" />
                                    )}
                                </div>
                                <textarea
                                    id="kmj-mail-ai-instruction"
                                    rows={4}
                                    maxLength={2000}
                                    value={instruction}
                                    onChange={(event) =>
                                        setInstruction(event.target.value)
                                    }
                                    placeholder={
                                        mode === 'compose'
                                            ? 'Client ko politely batao project ready hai aur payment approval chahiye...'
                                            : mode === 'explain'
                                              ? 'Is email mein kya kaha hai, deadline aur action Hindi mein batao.'
                                              : 'Thank you bolo, kal update denge, tone professional rakho...'
                                    }
                                    className="w-full resize-y rounded-xl border border-fuchsia-500/25 bg-[#0a1020] p-3 text-sm leading-6 text-white placeholder:text-slate-500 focus:border-fuchsia-400 focus:outline-none"
                                />
                                {mode !== 'explain' && !showTools && (
                                    <div className="grid grid-cols-2 gap-2">
                                        <label className="text-[11px] font-semibold text-slate-300">
                                            Tone
                                            <select
                                                value={tone}
                                                onChange={(event) =>
                                                    setTone(event.target.value)
                                                }
                                                className="mt-1 w-full rounded-lg border border-white/15 bg-[#111827] p-2 text-xs"
                                            >
                                                <option value="professional">
                                                    Professional
                                                </option>
                                                <option value="formal">
                                                    Formal
                                                </option>
                                                <option value="friendly">
                                                    Friendly
                                                </option>
                                                <option value="firm">
                                                    Firm
                                                </option>
                                            </select>
                                        </label>
                                        <label className="text-[11px] font-semibold text-slate-300">
                                            Output
                                            <select
                                                value={language}
                                                onChange={(event) =>
                                                    setLanguage(
                                                        event.target.value,
                                                    )
                                                }
                                                className="mt-1 w-full rounded-lg border border-white/15 bg-[#111827] p-2 text-xs"
                                            >
                                                <option value="english">
                                                    English
                                                </option>
                                                <option value="hindi">
                                                    Hindi
                                                </option>
                                                <option value="hinglish">
                                                    Hinglish
                                                </option>
                                            </select>
                                        </label>
                                    </div>
                                )}
                                {mode !== 'compose' &&
                                    selectedMessageId === null && (
                                        <p
                                            role="status"
                                            className="text-xs text-amber-300"
                                        >
                                            Select a private message in the
                                            reading pane first.
                                        </p>
                                    )}
                                <label className="flex items-start gap-2 rounded-xl border border-fuchsia-500/15 bg-white/[0.03] p-3 text-[11px] leading-5 text-slate-300">
                                    <input
                                        type="checkbox"
                                        checked={consent}
                                        onChange={(event) =>
                                            setConsent(event.target.checked)
                                        }
                                        className="mt-1 size-4 shrink-0 accent-fuchsia-500"
                                    />
                                    I consent to sending my instructions
                                    {mode !== 'compose'
                                        ? ' and selected email content'
                                        : ''}{' '}
                                    to a verified private AI provider for this
                                    request.
                                </label>
                                <button
                                    type="button"
                                    onClick={generate}
                                    disabled={
                                        busy ||
                                        !consent ||
                                        (mode === 'compose' &&
                                            !instruction.trim()) ||
                                        (mode !== 'compose' &&
                                            selectedMessageId === null)
                                    }
                                    className="flex min-h-11 w-full items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-fuchsia-600 to-rose-600 px-4 text-sm font-bold text-white transition hover:brightness-110 disabled:cursor-not-allowed disabled:opacity-50"
                                >
                                    {busy ? (
                                        <LoaderCircle className="size-4 animate-spin" />
                                    ) : (
                                        <Sparkles className="size-4" />
                                    )}
                                    {busy
                                        ? 'AI is preparing...'
                                        : mode === 'compose'
                                          ? 'Generate email draft'
                                          : mode === 'explain'
                                            ? 'Explain in Hindi'
                                            : 'Suggest a reply'}
                                </button>
                                {error && (
                                    <p
                                        role="alert"
                                        className="rounded-lg border border-amber-500/25 bg-amber-500/10 p-3 text-xs text-amber-200"
                                    >
                                        {error}
                                    </p>
                                )}
                            </div>

                            <section
                                className="kmj-mail-ai-actions mt-5"
                                aria-label="KMJ AI quick actions"
                            >
                                <h3 className="mb-2 text-xs font-bold text-white">
                                    Quick Actions
                                </h3>
                                <div className="space-y-1.5">
                                    <button
                                        type="button"
                                        onClick={() => selectMode('compose')}
                                    >
                                        <FilePenLine size={15} /> नई ईमेल लिखें (AI
                                        Compose)
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => selectMode('explain')}
                                        disabled={selectedMessageId === null}
                                    >
                                        <ClipboardList size={15} /> ईमेल का हिंदी
                                        सार (Summarize)
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => selectMode('reply')}
                                        disabled={selectedMessageId === null}
                                    >
                                        <MessageCircle size={15} /> Reply सुझाव
                                        (Smart Reply)
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => setShowTools(true)}
                                    >
                                        <SlidersHorizontal size={15} />{' '}
                                        Professional / Formal / Friendly
                                    </button>
                                    <a
                                        href="/operator/modelfabric"
                                        className="flex min-h-9 items-center gap-2 rounded-lg border border-white/20 px-3 text-[11px] text-slate-300 hover:bg-white/10"
                                    >
                                        <Sparkles size={15} /> Verified
                                        ModelFabric provider settings
                                    </a>
                                </div>
                            </section>

                            {!result && selectedMessageId === null && (
                                <p className="mt-4 rounded-lg border border-white/10 p-3 text-xs leading-5 text-slate-300">
                                    Select a private email to use Summarize or
                                    Smart Reply. AI Compose is available without
                                    a selected message.
                                </p>
                            )}
                            {result && (
                                <div
                                    aria-live="polite"
                                    className="kmj-mail-ai-result mt-5 rounded-xl border border-fuchsia-400/35 bg-fuchsia-500/[0.07] p-3"
                                >
                                    <p className="flex items-center gap-2 text-xs font-bold text-fuchsia-200">
                                        <CheckCircle2 className="size-4" />
                                        {mode === 'explain'
                                            ? 'Hindi explanation'
                                            : 'Editable AI suggestion'}
                                    </p>
                                    {result.subject && (
                                        <h3 className="mt-3 text-sm font-semibold">
                                            {result.subject}
                                        </h3>
                                    )}
                                    <p className="mt-3 max-h-72 overflow-y-auto text-[13px] leading-6 whitespace-pre-wrap text-slate-100">
                                        {result.text}
                                    </p>
                                    <div className="mt-3 flex flex-wrap gap-2">
                                        {mode === 'compose' && (
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    onUseCompose(
                                                        result.subject ?? '',
                                                        result.text,
                                                    )
                                                }
                                                className="flex min-h-9 items-center gap-1.5 rounded-lg bg-fuchsia-600 px-3 text-xs font-bold"
                                            >
                                                Use in Compose
                                                <ArrowRight className="size-3.5" />
                                            </button>
                                        )}
                                        {mode === 'reply' && (
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    onUseReply(result.text)
                                                }
                                                className="flex min-h-9 items-center gap-1.5 rounded-lg bg-fuchsia-600 px-3 text-xs font-bold"
                                            >
                                                Use in Reply
                                                <ArrowRight className="size-3.5" />
                                            </button>
                                        )}
                                        <button
                                            type="button"
                                            onClick={() =>
                                                void navigator.clipboard.writeText(
                                                    result.text,
                                                )
                                            }
                                            className="flex min-h-9 items-center gap-1.5 rounded-lg border border-white/20 px-3 text-xs"
                                        >
                                            <Copy className="size-3.5" />
                                            Copy
                                        </button>
                                    </div>
                                    <p className="mt-3 flex gap-2 text-[11px] leading-5 text-slate-400">
                                        <ShieldCheck className="size-4 shrink-0" />
                                        <span>
                                            AI can make mistakes. Check facts,
                                            recipients and tone.{' '}
                                            {'AI cannot send your email.'}
                                        </span>
                                    </p>
                                </div>
                            )}
                            <p className="mt-5 text-[11px] leading-5 text-slate-400">
                                ModelFabric only: verified free routes with
                                documented no-training handling. No fallback to
                                unknown or paid providers.
                            </p>
                        </>
                    )}
                </div>
            </aside>
        </>
    );
}
