import {
    CheckCircle2,
    RefreshCw,
    Send,
    ShieldCheck,
    XCircle,
    Zap,
} from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';

type KristiApproval = {
    id: string;
    tier: string;
    action: string;
    target: string;
    diffSummary?: string;
    token?: string;
};

type KristiEcosystemItem = {
    id: string;
    name: string;
    status: string;
    detail?: string;
};

type KristiLiveState = {
    version?: string;
    aiReady?: boolean;
    configured?: boolean;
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
    approvals?: KristiApproval[];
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
    const [liveState, setLiveState] = useState<KristiLiveState | null>(null);
    const [bridgeReady, setBridgeReady] = useState(configured);
    const [loading, setLoading] = useState(false);
    const [statusErr, setStatusErr] = useState<string | null>(null);
    const [chatInput, setChatInput] = useState('');
    const [missionInput, setMissionInput] = useState('');
    const [sending, setSending] = useState(false);
    const [activeAction, setActiveAction] = useState<string | null>(null);
    const [messages, setMessages] = useState<ChatItem[]>([
        {
            role: 'assistant',
            text: 'Kristi AI Super Admin Console ready. Sab controls, missions aur approvals yahin Super Admin me secure proxy ke through chal rahe hain.',
        },
    ]);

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
                body: JSON.stringify({ text: trimmed }),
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
    ) {
        if (sending) {
            return;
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
            const data = (await res.json().catch(() => null)) as {
                message?: string;
                status?: string;
                error?: string;
            } | null;
            const summary =
                data?.message ??
                data?.status ??
                data?.error ??
                `HTTP ${res.status}`;
            setMessages((prev) => [
                ...prev.slice(-18),
                { role: 'assistant', text: `Power [${action}]: ${summary}` },
            ]);
            void loadState();
        } catch {
            setStatusErr(`Power action ${action} failed.`);
        } finally {
            setSending(false);
            setActiveAction(null);
        }
    }

    async function handleApproval(
        approval: KristiApproval,
        decision: 'approve' | 'reject',
    ) {
        try {
            const res = await fetch('/operator/kristi/live/approve', {
                method: 'POST',
                credentials: 'same-origin',
                headers: csrfHeaders(),
                body: JSON.stringify({
                    id: approval.id,
                    decision,
                    ...(approval.token ? { token: approval.token } : {}),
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

    return (
        <section
            aria-label="Live Kristi Super Admin Command Deck"
            className="bg-card flex flex-col gap-4 rounded-2xl border p-5"
        >
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p className="text-xs font-semibold tracking-wider text-emerald-400 uppercase">
                        Private Super Admin Bridge · Full Power · Zero Public
                        Exposure
                    </p>
                    <h2 className="mt-0.5 text-xl font-bold">
                        Live Kristi AI Command Deck{' '}
                        {liveState?.version ? `(${liveState.version})` : ''}
                    </h2>
                </div>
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
                                onClick={() => void runPowerAction(p.action)}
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
                                disabled={sending || !missionInput.trim()}
                                className="rounded-lg bg-emerald-600 px-3 py-1 text-xs font-semibold text-white transition hover:bg-emerald-500 disabled:opacity-50"
                            >
                                Queue Mission
                            </button>
                        </form>
                    </div>

                    <div className="grid gap-4 lg:grid-cols-3">
                        <div className="flex flex-col gap-3 rounded-xl border bg-black/20 p-3 lg:col-span-2">
                            <div className="flex max-h-64 flex-col gap-2 overflow-y-auto pr-1 text-sm">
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
                                    disabled={sending || !chatInput.trim()}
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
                                Tier-C Owner Approvals ({approvals.length})
                            </div>
                            {approvals.length === 0 ? (
                                <p className="text-muted-foreground text-xs">
                                    No pending Tier-C approvals right now.
                                </p>
                            ) : (
                                <div className="flex flex-col gap-2">
                                    {approvals.map((a) => (
                                        <div
                                            key={a.id}
                                            className="rounded-lg border border-amber-500/30 bg-amber-500/10 p-2.5 text-xs"
                                        >
                                            <div className="font-semibold text-amber-200">
                                                Tier {a.tier} · {a.action}
                                            </div>
                                            <div className="text-muted-foreground mt-0.5">
                                                {a.target}
                                            </div>
                                            {a.diffSummary && (
                                                <div className="mt-1 text-white/80">
                                                    {a.diffSummary}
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
                                    ))}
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
        </section>
    );
}
