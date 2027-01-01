import {
    Activity,
    Brain,
    CheckCircle2,
    Clock,
    Cpu,
    FolderGit2,
    Plus,
    RefreshCw,
    Send,
    ShieldCheck,
    Trash2,
    Volume2,
    VolumeX,
    XCircle,
    Zap,
} from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';

type KristiApproval = {
    id: string;
    tier: string;
    action: string;
    target: string;
    diff_summary?: string;
    diffSummary?: string;
    expires_ms?: number;
    sig?: string;
    token?: string;
};

type KristiEcosystemItem = {
    id: string;
    name: string;
    status: string;
    detail?: string;
};

type KristiJob = {
    id: string;
    state: string;
    attempt?: number;
    result?: string | null;
};

type KristiReceipt = {
    id: number;
    approval_id?: string | null;
    tier: string;
    action: string;
    target: string;
    status: string;
    ts_ms: number;
};

type KristiMemoryItem = {
    id: number;
    kind: string;
    title: string;
    body: string;
    importance?: number;
    created_ms?: number;
};

type KristiRoutine = {
    id: string;
    name: string;
    action: string;
    interval_min: number;
    enabled: number;
    run_count?: number;
};

type KristiFleetRepo = {
    id: string;
    repo: string;
    host: string;
    stack: string;
    githubBridge?: boolean;
};

type KristiBlueprint = {
    id: string;
    label?: string;
    stack?: string;
};

type KristiLiveState = {
    version?: string;
    aiReady?: boolean;
    configured?: boolean;
    mutedUntil?: number;
    host?: {
        hostname?: string;
        load1m?: number;
        memUsedPct?: number;
        diskUsedPct?: number | null;
    };
    modelFabric?: {
        ok?: boolean;
        readyModels?: number;
        authAlerts?: number;
        expiringTokens?: number;
    } | null;
    briefing?: {
        headline?: string;
        health?: string;
    };
    jobs?: KristiJob[];
    approvals?: KristiApproval[];
    receipts?: KristiReceipt[];
    memories?: KristiMemoryItem[];
    routines?: KristiRoutine[];
    devEngine?: {
        fleet?: KristiFleetRepo[];
        blueprints?: KristiBlueprint[];
    };
    ecosystem?: {
        healthyCount?: number;
        totalCount?: number;
        items?: KristiEcosystemItem[];
    };
};

type ChatItem = {
    role: 'owner' | 'assistant';
    text: string;
};

type ConsoleTab = 'command' | 'missions' | 'memory' | 'audit';

const QUICK_COMMANDS = [
    { label: 'Briefing', cmd: 'briefing' },
    { label: 'ModelFabric', cmd: 'modelfabric status' },
    { label: 'Ecosystem', cmd: 'ecosystem status' },
    { label: 'SEO & GEO', cmd: 'seo check' },
    { label: 'Server', cmd: 'server health' },
    { label: 'SSL', cmd: 'ssl check' },
    { label: 'Services', cmd: 'services check' },
];

const POWER_ACTIONS = [
    { label: 'Supreme Cycle', action: 'supreme.cycle' },
    { label: 'Ecosystem Scan', action: 'ecosystem.scan' },
    { label: 'SEO/GEO Audit', action: 'growth.audit' },
    { label: 'Dream Consolidate', action: 'dream' },
    { label: 'Push Briefing', action: 'briefing.push' },
];

const ROUTINE_ACTIONS = [
    { value: 'ecosystem.scan', label: 'Ecosystem Scan (8 products)' },
    { value: 'supreme.cycle', label: 'Supreme Cycle (Observe + Heal)' },
    { value: 'briefing.full', label: 'Full Live Briefing' },
    { value: 'dev.ci_watch', label: 'CI Watch' },
    { value: 'growth.audit', label: 'SEO / GEO Audit' },
    { value: 'dream.consolidate', label: 'Dream Consolidation' },
    { value: 'host.vitals', label: 'Host Vitals' },
    { value: 'site.health', label: 'Site Health' },
    { value: 'ssl.health', label: 'SSL Check' },
    { value: 'services.health', label: 'Services Health' },
];

const DEFAULT_BLUEPRINTS: KristiBlueprint[] = [
    { id: 'node24-zero-dep-service', label: 'Node 24 Zero-Dep Service' },
    { id: 'laravel-inertia-app', label: 'Laravel + Inertia App' },
    { id: 'python-fastapi-service', label: 'Python FastAPI Service' },
    { id: 'rust-cli-tool', label: 'Rust CLI / Agent Tool' },
];

function csrfHeaders(): Record<string, string> {
    const token = document
        .querySelector('meta[name="csrf-token"]')
        ?.getAttribute('content');

    return {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        ...(token ? { 'X-CSRF-TOKEN': token } : {}),
    };
}

function ecosystemTone(status: string): {
    text: string;
    border: string;
    dot: string;
} {
    const normalized = status.toLowerCase();
    if (normalized === 'online' || normalized === 'healthy') {
        return {
            text: 'text-emerald-400',
            border: 'border-emerald-500/25',
            dot: 'bg-emerald-400',
        };
    }
    if (normalized === 'tracked') {
        return {
            text: 'text-sky-300',
            border: 'border-sky-500/20',
            dot: 'bg-sky-300',
        };
    }
    return {
        text: 'text-red-400',
        border: 'border-red-500/35',
        dot: 'bg-red-400',
    };
}

function formatPowerOutcome(
    action: string,
    data: Record<string, unknown> | null,
    status: number,
): string {
    if (!data) {
        return `HTTP ${status}`;
    }
    if (typeof data.error === 'string' && data.error) {
        return data.error;
    }
    if (typeof data.message === 'string' && data.message) {
        return data.message;
    }
    if (action === 'ecosystem.scan' && data.ecosystem) {
        const eco = data.ecosystem as {
            healthyCount?: number;
            totalCount?: number;
        };
        return `Ecosystem ${eco.healthyCount ?? 0}/${eco.totalCount ?? 8} healthy`;
    }
    if (action === 'supreme.cycle' && data.cycle) {
        const c = data.cycle as {
            healthScore?: number;
            autoHealed?: unknown[];
            escalations?: unknown[];
        };
        return `Health ${c.healthScore ?? 0}/100 · ${c.autoHealed?.length ?? 0} auto-healed · ${c.escalations?.length ?? 0} escalations`;
    }
    if (action === 'growth.audit' && data.audit) {
        const a = data.audit as { seoScore?: number; geoScore?: number };
        return `SEO ${a.seoScore ?? 0}/100 · GEO ${a.geoScore ?? 0}/100`;
    }
    if (action === 'briefing.push' && typeof data.headline === 'string') {
        const sent =
            typeof data.sent === 'number' || typeof data.sent === 'string'
                ? data.sent
                : 0;
        return `${data.headline} (pushed: ${sent})`;
    }
    if (action === 'dream' && typeof data.eventsProcessed === 'number') {
        return `Consolidated ${data.eventsProcessed} events`;
    }
    if (action === 'mission.add' && typeof data.id === 'string') {
        return `Queued mission ${data.id}`;
    }
    if (action === 'dev.plan' && typeof data.jobId === 'string') {
        return `Dev mission ${data.jobId} queued`;
    }
    if (action === 'factory.propose' && data.plan) {
        const plan = data.plan as { repository?: string; blueprint?: string };
        return `Proposed ${plan.repository ?? 'new repo'} (${plan.blueprint ?? 'blueprint'}) — ready in Tier-C Approvals`;
    }
    if (
        action === 'memory.save' &&
        (typeof data.id === 'number' || typeof data.id === 'string')
    ) {
        return `Saved memory #${data.id}`;
    }
    if (action === 'routine.add' && data.routine) {
        const r = data.routine as { name?: string; interval_min?: number };
        return `Routine "${r.name ?? 'routine'}" active every ${r.interval_min ?? 60}m`;
    }
    if (typeof data.status === 'string') {
        return data.status;
    }
    return data.ok ? 'Completed' : `HTTP ${status}`;
}

export default function OperatorKristiLiveConsole({
    configured,
    poolModelCount,
    poolReadyProviders,
    poolTotalProviders,
    onVersionDetected,
}: {
    configured: boolean;
    poolModelCount?: number;
    poolReadyProviders?: number;
    poolTotalProviders?: number;
    onVersionDetected?: (version: string) => void;
}) {
    const [activeTab, setActiveTab] = useState<ConsoleTab>('command');
    const [liveState, setLiveState] = useState<KristiLiveState | null>(null);
    const [bridgeReady, setBridgeReady] = useState(configured);
    const [loading, setLoading] = useState(false);
    const [statusErr, setStatusErr] = useState<string | null>(null);
    const [chatInput, setChatInput] = useState('');
    const [missionInput, setMissionInput] = useState('');
    const [devRepo, setDevRepo] = useState('kmj-main-platform');
    const [devGoal, setDevGoal] = useState('');
    const [factoryName, setFactoryName] = useState('');
    const [factoryBlueprint, setFactoryBlueprint] = useState(
        'node24-zero-dep-service',
    );
    const [factoryDesc, setFactoryDesc] = useState('');
    const [memTitle, setMemTitle] = useState('');
    const [memBody, setMemBody] = useState('');
    const [memQuery, setMemQuery] = useState('');
    const [memHits, setMemHits] = useState<KristiMemoryItem[] | null>(null);
    const [routineName, setRoutineName] = useState('');
    const [routineAction, setRoutineAction] = useState('ecosystem.scan');
    const [routineInterval, setRoutineInterval] = useState('60');
    const [sending, setSending] = useState(false);
    const [activeAction, setActiveAction] = useState<string | null>(null);
    const [messages, setMessages] = useState<ChatItem[]>([
        {
            role: 'assistant',
            text: 'Kristi AI Super Admin App ready. Live chat, missions, multi-repo dev planner, memory, routines aur 1-tap Tier-C approvals yahin Super Admin me secure proxy ke through chal rahe hain.',
        },
    ]);
    const chatEndRef = useRef<HTMLDivElement | null>(null);

    useEffect(() => {
        chatEndRef.current?.scrollIntoView({ behavior: 'smooth' });
    }, [messages]);

    const loadState = useCallback(async () => {
        if (!configured) {
            return;
        }
        setLoading(true);
        setStatusErr(null);
        try {
            const res = await fetch('/operator/kristi/live/state', {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            });
            const data = (await res.json().catch(() => null)) as
                | (KristiLiveState & { error?: string })
                | null;
            if (data && data.configured === false) {
                setBridgeReady(false);
                return;
            }
            if (!res.ok || !data) {
                setStatusErr(data?.error ?? `HTTP ${res.status}`);
                return;
            }
            setBridgeReady(true);
            setLiveState(data);
            if (data.version && onVersionDetected) {
                onVersionDetected(data.version);
            }
        } catch {
            setStatusErr('Kristi daemon unreachable.');
        } finally {
            setLoading(false);
        }
    }, [configured, onVersionDetected]);

    useEffect(() => {
        void loadState();
    }, [loadState]);

    async function sendCommand(text: string) {
        const trimmed = text.trim();
        if (!trimmed || sending) {
            return;
        }
        setSending(true);
        const history = messages.slice(-4).map((m) => ({
            role: m.role === 'owner' ? 'user' : 'assistant',
            content: m.text.slice(0, 400),
        }));
        setMessages((prev) => [
            ...prev.slice(-18),
            { role: 'owner', text: trimmed },
        ]);
        setChatInput('');
        try {
            const res = await fetch('/operator/kristi/live/chat', {
                method: 'POST',
                credentials: 'same-origin',
                headers: csrfHeaders(),
                body: JSON.stringify({ text: trimmed, history }),
            });
            const data = (await res.json().catch(() => null)) as {
                reply?: string;
                text?: string;
                error?: string;
            } | null;
            const reply =
                data?.reply ??
                data?.text ??
                data?.error ??
                `HTTP ${res.status}`;
            setMessages((prev) => [
                ...prev.slice(-18),
                { role: 'assistant', text: reply },
            ]);
            void loadState();
        } catch {
            setMessages((prev) => [
                ...prev.slice(-18),
                { role: 'assistant', text: 'Kristi bridge request failed.' },
            ]);
        } finally {
            setSending(false);
        }
    }

    async function runPowerAction(
        action: string,
        payload: Record<string, unknown> = {},
    ): Promise<Record<string, unknown> | null> {
        if (sending) {
            return null;
        }
        setSending(true);
        setActiveAction(action);
        try {
            const res = await fetch('/operator/kristi/live/action', {
                method: 'POST',
                credentials: 'same-origin',
                headers: csrfHeaders(),
                body: JSON.stringify({ action, payload }),
            });
            const data = (await res.json().catch(() => null)) as Record<
                string,
                unknown
            > | null;
            const summary = formatPowerOutcome(action, data, res.status);
            setMessages((prev) => [
                ...prev.slice(-18),
                { role: 'assistant', text: `Power [${action}]: ${summary}` },
            ]);
            void loadState();
            return data;
        } catch {
            setStatusErr(`Power action ${action} failed.`);
            return null;
        } finally {
            setSending(false);
            setActiveAction(null);
        }
    }

    async function handleApproval(
        approval: KristiApproval,
        decision: 'approve' | 'reject',
    ) {
        const sig = approval.sig ?? approval.token;
        try {
            const res = await fetch('/operator/kristi/live/approve', {
                method: 'POST',
                credentials: 'same-origin',
                headers: csrfHeaders(),
                body: JSON.stringify({
                    id: approval.id,
                    decision,
                    ...(sig ? { sig, token: sig } : {}),
                }),
            });
            const data = (await res.json().catch(() => null)) as {
                message?: string;
                detail?: string;
                status?: string;
                error?: string;
            } | null;
            const outcome =
                data?.message ??
                data?.detail ??
                data?.status ??
                data?.error ??
                `HTTP ${res.status}`;
            setMessages((prev) => [
                ...prev.slice(-18),
                {
                    role: 'assistant',
                    text: `Approval ${approval.action}: ${outcome}`,
                },
            ]);
            void loadState();
        } catch {
            setStatusErr('Failed to submit approval decision.');
        }
    }

    const approvals = liveState?.approvals ?? [];
    const ecoItems = liveState?.ecosystem?.items ?? [];
    const jobs = liveState?.jobs ?? [];
    const receipts = liveState?.receipts ?? [];
    const memories = liveState?.memories ?? [];
    const routines = liveState?.routines ?? [];
    const fleet = liveState?.devEngine?.fleet ?? [];
    const blueprints =
        liveState?.devEngine?.blueprints &&
        liveState.devEngine.blueprints.length > 0
            ? liveState.devEngine.blueprints
            : DEFAULT_BLUEPRINTS;
    const isMuted = Boolean(
        liveState?.mutedUntil && liveState.mutedUntil > Date.now(),
    );

    const tabs: { id: ConsoleTab; label: string; badge?: number }[] = [
        { id: 'command', label: 'Command & Chat', badge: approvals.length },
        { id: 'missions', label: 'Missions & Dev Fleet', badge: jobs.length },
        {
            id: 'memory',
            label: 'Memory & Routines',
            badge: routines.length,
        },
        { id: 'audit', label: 'Receipts & Alerts', badge: receipts.length },
    ];

    return (
        <section
            aria-label="Live Kristi Super Admin Command Deck"
            className="bg-card flex flex-col gap-4 rounded-2xl border p-5"
        >
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p className="text-xs font-semibold tracking-wider text-emerald-400 uppercase">
                        Private Super Admin App · Full Power · Zero Public
                        Exposure
                    </p>
                    <h2 className="mt-0.5 text-xl font-bold">
                        Live Kristi AI Command Deck{' '}
                        {liveState?.version ? `(${liveState.version})` : ''}
                    </h2>
                    {liveState?.briefing?.headline && (
                        <p className="text-muted-foreground mt-0.5 text-xs">
                            {liveState.briefing.headline}
                        </p>
                    )}
                </div>
                <div className="flex items-center gap-2">
                    <button
                        type="button"
                        disabled={sending || !bridgeReady}
                        onClick={() =>
                            void runPowerAction('mute', {
                                minutes: isMuted ? 0 : 60,
                            })
                        }
                        className="inline-flex items-center gap-1.5 rounded-lg border px-3 py-1.5 text-xs font-semibold transition hover:bg-white/5 disabled:opacity-50"
                    >
                        {isMuted ? (
                            <VolumeX className="h-3.5 w-3.5 text-amber-300" />
                        ) : (
                            <Volume2 className="h-3.5 w-3.5 text-emerald-400" />
                        )}
                        {isMuted ? 'Unmute Alerts' : 'Mute 60m'}
                    </button>
                    <button
                        type="button"
                        disabled={loading || !configured}
                        onClick={() => void loadState()}
                        className="inline-flex items-center gap-1.5 rounded-lg border px-3 py-1.5 text-xs font-semibold transition hover:bg-white/5 disabled:opacity-50"
                    >
                        <RefreshCw
                            className={`h-3.5 w-3.5 ${loading ? 'animate-spin' : ''}`}
                        />
                        Sync Live State
                    </button>
                </div>
            </div>

            {!bridgeReady ? (
                <div className="rounded-xl border border-amber-500/30 bg-amber-500/10 p-4 text-sm text-amber-200">
                    Kristi loopback bridge is armed and fail-closed. Set{' '}
                    <code className="font-mono">KRISTI_DAEMON_TOKEN</code> in
                    KMJ-elite <code className="font-mono">.env</code> to stream
                    live Kristi state, chat, power actions, and 1-tap approvals
                    inside Super Admin.
                </div>
            ) : (
                <>
                    {statusErr && (
                        <div className="rounded-xl border border-red-500/40 bg-red-500/10 px-3 py-2 text-xs text-red-300">
                            Bridge warning: {statusErr}
                        </div>
                    )}

                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <div className="rounded-xl border bg-black/20 p-3">
                            <div className="text-muted-foreground text-xs uppercase">
                                Host Vitals
                            </div>
                            <div className="mt-1 text-lg font-bold">
                                RAM {liveState?.host?.memUsedPct ?? '-'}% · CPU{' '}
                                {liveState?.host?.load1m ?? '-'}
                            </div>
                        </div>
                        <div className="rounded-xl border bg-black/20 p-3">
                            <div className="text-muted-foreground text-xs uppercase">
                                ModelFabric v3
                            </div>
                            <div className="mt-1 text-lg font-bold">
                                {typeof poolModelCount === 'number' &&
                                poolModelCount > 0
                                    ? `${poolModelCount} ready`
                                    : liveState?.modelFabric?.ok
                                      ? `${liveState.modelFabric.readyModels ?? 0} ${(liveState.modelFabric.readyModels ?? 0) === 1 ? 'model' : 'models'}`
                                      : liveState?.aiReady
                                        ? 'Cloud Ready'
                                        : 'Standby'}
                            </div>
                            {typeof poolReadyProviders === 'number' &&
                                typeof poolTotalProviders === 'number' &&
                                poolTotalProviders > 0 && (
                                    <div className="text-muted-foreground mt-0.5 text-[11px]">
                                        {poolReadyProviders}/
                                        {poolTotalProviders} providers healthy
                                    </div>
                                )}
                        </div>
                        <div className="rounded-xl border bg-black/20 p-3">
                            <div className="text-muted-foreground text-xs uppercase">
                                Pending Approvals
                            </div>
                            <div className="mt-1 text-lg font-bold">
                                {approvals.length}
                            </div>
                        </div>
                        <div className="rounded-xl border bg-black/20 p-3">
                            <div className="text-muted-foreground text-xs uppercase">
                                Ecosystem Health
                            </div>
                            <div className="mt-1 text-lg font-bold">
                                {liveState?.ecosystem?.healthyCount ?? '-'} /{' '}
                                {liveState?.ecosystem?.totalCount ?? 8}
                            </div>
                        </div>
                    </div>

                    <div
                        role="tablist"
                        aria-label="Kristi Super Admin App Sections"
                        className="flex flex-wrap gap-2 border-b border-white/10 pb-2"
                    >
                        {tabs.map((tab) => (
                            <button
                                key={tab.id}
                                type="button"
                                role="tab"
                                aria-selected={activeTab === tab.id}
                                onClick={() => setActiveTab(tab.id)}
                                className={`inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-semibold transition ${
                                    activeTab === tab.id
                                        ? 'bg-red-600 text-white'
                                        : 'border border-white/10 bg-white/5 text-white/80 hover:bg-white/10'
                                }`}
                            >
                                {tab.label}
                                {typeof tab.badge === 'number' &&
                                    tab.badge > 0 && (
                                        <span className="rounded-full bg-black/30 px-1.5 py-0.5 text-[10px]">
                                            {tab.badge}
                                        </span>
                                    )}
                            </button>
                        ))}
                    </div>

                    {activeTab === 'command' && (
                        <>
                            <div className="flex flex-wrap gap-2">
                                {QUICK_COMMANDS.map((q) => (
                                    <button
                                        key={q.cmd}
                                        type="button"
                                        disabled={sending}
                                        onClick={() => void sendCommand(q.cmd)}
                                        className="rounded-full border border-white/15 bg-white/5 px-3 py-1 text-xs font-medium transition hover:border-red-500/50 hover:bg-red-500/15 disabled:opacity-50"
                                    >
                                        {q.label}
                                    </button>
                                ))}
                            </div>

                            <div className="flex flex-wrap items-center gap-2 rounded-xl border border-emerald-500/25 bg-emerald-500/5 p-3">
                                <span className="inline-flex items-center gap-1 text-xs font-semibold text-emerald-300 uppercase">
                                    <Zap className="h-3.5 w-3.5" />
                                    Full Power
                                </span>
                                {POWER_ACTIONS.map((p) => (
                                    <button
                                        key={p.action}
                                        type="button"
                                        disabled={sending}
                                        onClick={() =>
                                            void runPowerAction(p.action)
                                        }
                                        className="inline-flex items-center gap-1 rounded-lg border border-emerald-500/35 bg-emerald-500/10 px-2.5 py-1 text-xs font-semibold text-emerald-200 transition hover:bg-emerald-500/20 disabled:opacity-50"
                                    >
                                        {activeAction === p.action && (
                                            <RefreshCw className="h-3 w-3 animate-spin" />
                                        )}
                                        {p.label}
                                    </button>
                                ))}
                                <form
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        const goal = missionInput.trim();
                                        if (!goal) {
                                            return;
                                        }
                                        setMissionInput('');
                                        void runPowerAction('mission.add', {
                                            input: goal,
                                        });
                                    }}
                                    className="flex min-w-60 flex-1 gap-2"
                                >
                                    <input
                                        type="text"
                                        value={missionInput}
                                        onChange={(e) =>
                                            setMissionInput(e.target.value)
                                        }
                                        placeholder="Queue autonomous mission (any repo or task)..."
                                        className="flex-1 rounded-lg border border-white/15 bg-black/40 px-2.5 py-1 text-xs focus:border-emerald-500 focus:outline-none"
                                    />
                                    <button
                                        type="submit"
                                        disabled={
                                            sending || !missionInput.trim()
                                        }
                                        className="rounded-lg bg-emerald-600 px-3 py-1 text-xs font-semibold text-white transition hover:bg-emerald-500 disabled:opacity-50"
                                    >
                                        Queue Mission
                                    </button>
                                </form>
                            </div>

                            <div className="grid gap-4 lg:grid-cols-3">
                                <div className="flex flex-col gap-3 rounded-xl border bg-black/20 p-3 lg:col-span-2">
                                    <div className="flex max-h-72 flex-col gap-2 overflow-y-auto pr-1 text-sm">
                                        {messages.map((m, idx) => (
                                            <div
                                                key={idx}
                                                className={`max-w-[92%] rounded-xl px-3 py-2 whitespace-pre-wrap ${
                                                    m.role === 'owner'
                                                        ? 'self-end border border-red-500/40 bg-red-500/15'
                                                        : 'self-start border border-white/10 bg-white/5'
                                                }`}
                                            >
                                                {m.text}
                                            </div>
                                        ))}
                                        <div ref={chatEndRef} />
                                    </div>

                                    <form
                                        onSubmit={(e) => {
                                            e.preventDefault();
                                            void sendCommand(chatInput);
                                        }}
                                        className="flex gap-2"
                                    >
                                        <input
                                            type="text"
                                            value={chatInput}
                                            onChange={(e) =>
                                                setChatInput(e.target.value)
                                            }
                                            placeholder="Kristi ko Super Admin se command do..."
                                            className="flex-1 rounded-lg border border-white/15 bg-black/40 px-3 py-2 text-sm focus:border-red-500 focus:outline-none"
                                        />
                                        <button
                                            type="submit"
                                            disabled={
                                                sending || !chatInput.trim()
                                            }
                                            className="inline-flex items-center gap-1.5 rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-red-500 disabled:opacity-50"
                                        >
                                            <Send className="h-4 w-4" />
                                            Send
                                        </button>
                                    </form>
                                </div>

                                <div className="flex flex-col gap-2 rounded-xl border bg-black/20 p-3">
                                    <div className="flex items-center gap-1.5 text-xs font-semibold uppercase">
                                        <ShieldCheck className="h-4 w-4 text-emerald-400" />
                                        Tier-C Owner Approvals (
                                        {approvals.length})
                                    </div>
                                    {approvals.length === 0 ? (
                                        <p className="text-muted-foreground text-xs">
                                            No pending Tier-C approvals right
                                            now.
                                        </p>
                                    ) : (
                                        <div className="flex max-h-72 flex-col gap-2 overflow-y-auto pr-1">
                                            {approvals.map((a) => {
                                                const summary =
                                                    a.diff_summary ??
                                                    a.diffSummary;
                                                return (
                                                    <div
                                                        key={a.id}
                                                        className="rounded-lg border border-amber-500/30 bg-amber-500/10 p-2.5 text-xs"
                                                    >
                                                        <div className="font-semibold text-amber-200">
                                                            Tier {a.tier} ·{' '}
                                                            {a.action}
                                                        </div>
                                                        <div className="text-muted-foreground mt-0.5">
                                                            {a.target}
                                                        </div>
                                                        {summary && (
                                                            <div className="mt-1 text-white/80">
                                                                {summary}
                                                            </div>
                                                        )}
                                                        <div className="mt-2 flex gap-2">
                                                            <button
                                                                type="button"
                                                                onClick={() =>
                                                                    void handleApproval(
                                                                        a,
                                                                        'approve',
                                                                    )
                                                                }
                                                                className="inline-flex items-center gap-1 rounded bg-emerald-600 px-2.5 py-1 font-semibold text-white"
                                                            >
                                                                <CheckCircle2 className="h-3.5 w-3.5" />
                                                                Approve
                                                            </button>
                                                            <button
                                                                type="button"
                                                                onClick={() =>
                                                                    void handleApproval(
                                                                        a,
                                                                        'reject',
                                                                    )
                                                                }
                                                                className="inline-flex items-center gap-1 rounded border border-red-500/40 bg-red-500/15 px-2.5 py-1 font-semibold text-red-200"
                                                            >
                                                                <XCircle className="h-3.5 w-3.5" />
                                                                Reject
                                                            </button>
                                                        </div>
                                                    </div>
                                                );
                                            })}
                                        </div>
                                    )}
                                </div>
                            </div>

                            {ecoItems.length > 0 && (
                                <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                                    {ecoItems.map((item) => {
                                        const tone = ecosystemTone(item.status);
                                        return (
                                            <div
                                                key={item.id}
                                                className={`rounded-lg border bg-black/20 px-3 py-2 text-xs ${tone.border}`}
                                            >
                                                <div className="flex items-center justify-between gap-2">
                                                    <span className="inline-flex items-center gap-1.5 font-semibold">
                                                        <span
                                                            className={`h-1.5 w-1.5 rounded-full ${tone.dot}`}
                                                        />
                                                        {item.name}
                                                    </span>
                                                    <span
                                                        className={`font-bold uppercase ${tone.text}`}
                                                    >
                                                        {item.status}
                                                    </span>
                                                </div>
                                                {item.detail && (
                                                    <div className="text-muted-foreground mt-0.5 truncate">
                                                        {item.detail}
                                                    </div>
                                                )}
                                            </div>
                                        );
                                    })}
                                </div>
                            )}
                        </>
                    )}

                    {activeTab === 'missions' && (
                        <div className="grid gap-4 lg:grid-cols-2">
                            <div className="flex flex-col gap-3 rounded-xl border bg-black/20 p-4">
                                <div className="flex items-center gap-2 text-xs font-semibold uppercase">
                                    <FolderGit2 className="h-4 w-4 text-emerald-400" />
                                    Multi-Repo Dev Mission Planner
                                </div>
                                <form
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        if (!devGoal.trim()) {
                                            return;
                                        }
                                        const goal = devGoal.trim();
                                        setDevGoal('');
                                        void runPowerAction('dev.plan', {
                                            repo: devRepo,
                                            goal,
                                        });
                                    }}
                                    className="flex flex-col gap-2"
                                >
                                    <select
                                        value={devRepo}
                                        onChange={(e) =>
                                            setDevRepo(e.target.value)
                                        }
                                        aria-label="Target KMJ repository"
                                        className="rounded-lg border border-white/15 bg-black/40 px-3 py-2 text-xs"
                                    >
                                        {(fleet.length > 0
                                            ? fleet
                                            : [
                                                  {
                                                      id: 'kmj-main-platform',
                                                      repo: 'kmjtechno/kmj-main-platform',
                                                      host: 'KMJ-elite',
                                                      stack: 'laravel',
                                                  },
                                              ]
                                        ).map((r) => (
                                            <option key={r.id} value={r.id}>
                                                {r.id} ({r.host} · {r.stack})
                                            </option>
                                        ))}
                                    </select>
                                    <input
                                        type="text"
                                        value={devGoal}
                                        onChange={(e) =>
                                            setDevGoal(e.target.value)
                                        }
                                        placeholder="Describe feature, audit, or bugfix mission..."
                                        className="rounded-lg border border-white/15 bg-black/40 px-3 py-2 text-xs"
                                    />
                                    <button
                                        type="submit"
                                        disabled={sending || !devGoal.trim()}
                                        className="inline-flex items-center justify-center gap-1.5 rounded-lg bg-emerald-600 px-3 py-2 text-xs font-semibold text-white hover:bg-emerald-500 disabled:opacity-50"
                                    >
                                        <Cpu className="h-3.5 w-3.5" />
                                        Launch Repo Mission
                                    </button>
                                </form>

                                <div className="mt-2 border-t border-white/10 pt-3">
                                    <div className="mb-2 flex items-center gap-2 text-xs font-semibold uppercase">
                                        <Plus className="h-4 w-4 text-sky-400" />
                                        Project Factory (New Repo Proposal)
                                    </div>
                                    <form
                                        onSubmit={(e) => {
                                            e.preventDefault();
                                            if (!factoryName.trim()) {
                                                return;
                                            }
                                            const name = factoryName.trim();
                                            const description =
                                                factoryDesc.trim();
                                            setFactoryName('');
                                            setFactoryDesc('');
                                            void runPowerAction(
                                                'factory.propose',
                                                {
                                                    name,
                                                    blueprint: factoryBlueprint,
                                                    description,
                                                },
                                            );
                                        }}
                                        className="flex flex-col gap-2"
                                    >
                                        <div className="grid gap-2 sm:grid-cols-2">
                                            <input
                                                type="text"
                                                value={factoryName}
                                                onChange={(e) =>
                                                    setFactoryName(
                                                        e.target.value,
                                                    )
                                                }
                                                placeholder="Project slug (e.g. kmj-billing-agent)"
                                                className="rounded-lg border border-white/15 bg-black/40 px-3 py-1.5 text-xs"
                                            />
                                            <select
                                                value={factoryBlueprint}
                                                onChange={(e) =>
                                                    setFactoryBlueprint(
                                                        e.target.value,
                                                    )
                                                }
                                                aria-label="Project blueprint"
                                                className="rounded-lg border border-white/15 bg-black/40 px-3 py-1.5 text-xs"
                                            >
                                                {blueprints.map((bp) => (
                                                    <option
                                                        key={bp.id}
                                                        value={bp.id}
                                                    >
                                                        {bp.label ?? bp.id}
                                                    </option>
                                                ))}
                                            </select>
                                        </div>
                                        <input
                                            type="text"
                                            value={factoryDesc}
                                            onChange={(e) =>
                                                setFactoryDesc(e.target.value)
                                            }
                                            placeholder="Short project description..."
                                            className="rounded-lg border border-white/15 bg-black/40 px-3 py-1.5 text-xs"
                                        />
                                        <button
                                            type="submit"
                                            disabled={
                                                sending || !factoryName.trim()
                                            }
                                            className="rounded-lg border border-sky-500/40 bg-sky-500/15 px-3 py-1.5 text-xs font-semibold text-sky-200 hover:bg-sky-500/25 disabled:opacity-50"
                                        >
                                            Propose Scaffold (Tier-C Gate)
                                        </button>
                                    </form>
                                </div>
                            </div>

                            <div className="flex flex-col gap-2 rounded-xl border bg-black/20 p-4">
                                <div className="flex items-center gap-2 text-xs font-semibold uppercase">
                                    <Activity className="h-4 w-4 text-emerald-400" />
                                    Live Mission Queue ({jobs.length})
                                </div>
                                {jobs.length === 0 ? (
                                    <p className="text-muted-foreground text-xs">
                                        No missions in queue yet.
                                    </p>
                                ) : (
                                    <div className="flex max-h-80 flex-col gap-2 overflow-y-auto pr-1">
                                        {jobs.map((job) => (
                                            <div
                                                key={job.id}
                                                className="rounded-lg border border-white/10 bg-black/30 p-2.5 text-xs"
                                            >
                                                <div className="flex items-center justify-between gap-2">
                                                    <span className="font-mono font-semibold">
                                                        {job.id}
                                                    </span>
                                                    <span className="rounded bg-white/10 px-1.5 py-0.5 text-[10px] font-bold uppercase">
                                                        {job.state}
                                                    </span>
                                                </div>
                                                {job.result && (
                                                    <p className="text-muted-foreground mt-1 line-clamp-2">
                                                        {job.result}
                                                    </p>
                                                )}
                                                {(job.state === 'held' ||
                                                    job.state === 'failed' ||
                                                    job.state ===
                                                        'blocked') && (
                                                    <button
                                                        type="button"
                                                        disabled={sending}
                                                        onClick={() =>
                                                            void runPowerAction(
                                                                'mission.resume',
                                                                { id: job.id },
                                                            )
                                                        }
                                                        className="mt-2 rounded bg-emerald-600/80 px-2 py-0.5 text-[11px] font-semibold text-white"
                                                    >
                                                        Resume Mission
                                                    </button>
                                                )}
                                            </div>
                                        ))}
                                    </div>
                                )}
                            </div>
                        </div>
                    )}

                    {activeTab === 'memory' && (
                        <div className="grid gap-4 lg:grid-cols-2">
                            <div className="flex flex-col gap-3 rounded-xl border bg-black/20 p-4">
                                <div className="flex items-center gap-2 text-xs font-semibold uppercase">
                                    <Brain className="h-4 w-4 text-purple-400" />
                                    Kristi Memory ({memories.length})
                                </div>
                                <form
                                    onSubmit={async (e) => {
                                        e.preventDefault();
                                        if (!memQuery.trim()) {
                                            setMemHits(null);
                                            return;
                                        }
                                        const res = await runPowerAction(
                                            'memory.search',
                                            { query: memQuery.trim() },
                                        );
                                        const hits = Array.isArray(res?.hits)
                                            ? (res.hits as KristiMemoryItem[])
                                            : [];
                                        setMemHits(hits);
                                    }}
                                    className="flex gap-2"
                                >
                                    <input
                                        type="text"
                                        value={memQuery}
                                        onChange={(e) =>
                                            setMemQuery(e.target.value)
                                        }
                                        placeholder="Search Kristi memory..."
                                        className="flex-1 rounded-lg border border-white/15 bg-black/40 px-3 py-1.5 text-xs"
                                    />
                                    <button
                                        type="submit"
                                        disabled={sending}
                                        className="rounded-lg border border-white/15 bg-white/10 px-3 py-1.5 text-xs font-semibold"
                                    >
                                        Search
                                    </button>
                                </form>

                                <form
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        if (
                                            !memTitle.trim() ||
                                            !memBody.trim()
                                        ) {
                                            return;
                                        }
                                        const title = memTitle.trim();
                                        const body = memBody.trim();
                                        setMemTitle('');
                                        setMemBody('');
                                        void runPowerAction('memory.save', {
                                            title,
                                            body,
                                        });
                                    }}
                                    className="flex flex-col gap-2 border-t border-white/10 pt-2"
                                >
                                    <input
                                        type="text"
                                        value={memTitle}
                                        onChange={(e) =>
                                            setMemTitle(e.target.value)
                                        }
                                        placeholder="New memory title..."
                                        className="rounded-lg border border-white/15 bg-black/40 px-3 py-1.5 text-xs"
                                    />
                                    <input
                                        type="text"
                                        value={memBody}
                                        onChange={(e) =>
                                            setMemBody(e.target.value)
                                        }
                                        placeholder="Verified rule, fact, or preference..."
                                        className="rounded-lg border border-white/15 bg-black/40 px-3 py-1.5 text-xs"
                                    />
                                    <button
                                        type="submit"
                                        disabled={
                                            sending ||
                                            !memTitle.trim() ||
                                            !memBody.trim()
                                        }
                                        className="rounded-lg bg-purple-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-purple-500 disabled:opacity-50"
                                    >
                                        Save to Kristi Brain
                                    </button>
                                </form>

                                <div className="flex max-h-56 flex-col gap-2 overflow-y-auto pr-1">
                                    {(memHits ?? memories).map((m) => (
                                        <div
                                            key={m.id}
                                            className="flex items-start justify-between gap-2 rounded-lg border border-white/10 bg-black/30 p-2 text-xs"
                                        >
                                            <div className="min-w-0">
                                                <div className="font-semibold">
                                                    {m.title}
                                                </div>
                                                <div className="text-muted-foreground mt-0.5 line-clamp-2">
                                                    {m.body}
                                                </div>
                                            </div>
                                            <button
                                                type="button"
                                                disabled={sending}
                                                aria-label={`Delete memory ${m.title}`}
                                                onClick={() =>
                                                    void runPowerAction(
                                                        'memory.delete',
                                                        { id: String(m.id) },
                                                    )
                                                }
                                                className="text-red-300 hover:text-red-200 disabled:opacity-50"
                                            >
                                                <Trash2 className="h-3.5 w-3.5" />
                                            </button>
                                        </div>
                                    ))}
                                </div>
                            </div>

                            <div className="flex flex-col gap-3 rounded-xl border bg-black/20 p-4">
                                <div className="flex items-center gap-2 text-xs font-semibold uppercase">
                                    <Clock className="h-4 w-4 text-emerald-400" />
                                    Autonomous Routines ({routines.length})
                                </div>
                                <form
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        if (!routineName.trim()) {
                                            return;
                                        }
                                        const name = routineName.trim();
                                        setRoutineName('');
                                        void runPowerAction('routine.add', {
                                            name,
                                            action: routineAction,
                                            intervalMin: Math.max(
                                                5,
                                                Number(routineInterval) || 60,
                                            ),
                                        });
                                    }}
                                    className="flex flex-col gap-2"
                                >
                                    <input
                                        type="text"
                                        value={routineName}
                                        onChange={(e) =>
                                            setRoutineName(e.target.value)
                                        }
                                        placeholder="Routine name (e.g. Hourly Ecosystem Pulse)"
                                        className="rounded-lg border border-white/15 bg-black/40 px-3 py-1.5 text-xs"
                                    />
                                    <div className="grid gap-2 sm:grid-cols-2">
                                        <select
                                            value={routineAction}
                                            onChange={(e) =>
                                                setRoutineAction(e.target.value)
                                            }
                                            aria-label="Routine allowlisted action"
                                            className="rounded-lg border border-white/15 bg-black/40 px-3 py-1.5 text-xs"
                                        >
                                            {ROUTINE_ACTIONS.map((a) => (
                                                <option
                                                    key={a.value}
                                                    value={a.value}
                                                >
                                                    {a.label}
                                                </option>
                                            ))}
                                        </select>
                                        <input
                                            type="number"
                                            min={5}
                                            max={1440}
                                            value={routineInterval}
                                            onChange={(e) =>
                                                setRoutineInterval(
                                                    e.target.value,
                                                )
                                            }
                                            placeholder="Interval (min)"
                                            className="rounded-lg border border-white/15 bg-black/40 px-3 py-1.5 text-xs"
                                        />
                                    </div>
                                    <button
                                        type="submit"
                                        disabled={
                                            sending || !routineName.trim()
                                        }
                                        className="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-500 disabled:opacity-50"
                                    >
                                        Add Autonomous Routine
                                    </button>
                                </form>

                                <div className="flex max-h-60 flex-col gap-2 overflow-y-auto pr-1">
                                    {routines.length === 0 ? (
                                        <p className="text-muted-foreground text-xs">
                                            No custom routines added yet.
                                        </p>
                                    ) : (
                                        routines.map((r) => (
                                            <div
                                                key={r.id}
                                                className="flex items-center justify-between gap-2 rounded-lg border border-white/10 bg-black/30 p-2 text-xs"
                                            >
                                                <div className="min-w-0">
                                                    <div className="font-semibold">
                                                        {r.name}
                                                    </div>
                                                    <div className="text-muted-foreground">
                                                        {r.action} · every{' '}
                                                        {r.interval_min}m ·{' '}
                                                        {r.run_count ?? 0} runs
                                                    </div>
                                                </div>
                                                <div className="flex items-center gap-1.5">
                                                    <button
                                                        type="button"
                                                        disabled={sending}
                                                        onClick={() =>
                                                            void runPowerAction(
                                                                'routine.toggle',
                                                                {
                                                                    id: r.id,
                                                                    enabled:
                                                                        !r.enabled,
                                                                },
                                                            )
                                                        }
                                                        className={`rounded px-2 py-0.5 text-[10px] font-bold uppercase ${
                                                            r.enabled
                                                                ? 'bg-emerald-600/30 text-emerald-300'
                                                                : 'bg-white/10 text-white/60'
                                                        }`}
                                                    >
                                                        {r.enabled
                                                            ? 'ON'
                                                            : 'OFF'}
                                                    </button>
                                                    <button
                                                        type="button"
                                                        disabled={sending}
                                                        aria-label={`Remove routine ${r.name}`}
                                                        onClick={() =>
                                                            void runPowerAction(
                                                                'routine.remove',
                                                                { id: r.id },
                                                            )
                                                        }
                                                        className="text-red-300 hover:text-red-200"
                                                    >
                                                        <Trash2 className="h-3.5 w-3.5" />
                                                    </button>
                                                </div>
                                            </div>
                                        ))
                                    )}
                                </div>
                            </div>
                        </div>
                    )}

                    {activeTab === 'audit' && (
                        <div className="flex flex-col gap-3 rounded-xl border bg-black/20 p-4">
                            <div className="flex items-center justify-between gap-2">
                                <div className="flex items-center gap-2 text-xs font-semibold uppercase">
                                    <ShieldCheck className="h-4 w-4 text-emerald-400" />
                                    Executed Action Receipts ({receipts.length})
                                </div>
                                <span className="text-muted-foreground text-xs">
                                    Tamper-evident SQLite governance log
                                </span>
                            </div>
                            {receipts.length === 0 ? (
                                <p className="text-muted-foreground text-xs">
                                    No executed Tier-C/B receipts recorded yet.
                                </p>
                            ) : (
                                <div className="flex max-h-72 flex-col gap-1.5 overflow-y-auto pr-1 text-xs">
                                    {receipts.map((rec) => (
                                        <div
                                            key={rec.id}
                                            className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-white/10 bg-black/30 px-3 py-2"
                                        >
                                            <div>
                                                <span className="font-semibold">
                                                    Tier {rec.tier} ·{' '}
                                                    {rec.action}
                                                </span>{' '}
                                                <span className="text-muted-foreground">
                                                    → {rec.target}
                                                </span>
                                            </div>
                                            <span className="rounded bg-emerald-500/15 px-2 py-0.5 text-[10px] font-bold text-emerald-300 uppercase">
                                                {rec.status}
                                            </span>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </div>
                    )}
                </>
            )}
        </section>
    );
}
