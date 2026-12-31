import { router } from '@inertiajs/react';
import {
    Activity,
    ArrowRight,
    Cpu,
    MessageSquare,
    Plus,
    RefreshCw,
    ShieldCheck,
    SlidersHorizontal,
} from 'lucide-react';
import { useState } from 'react';
import './routing-overview.css';

type Mode = 'chat' | 'coding';
type Destination =
    | 'providers'
    | 'models'
    | 'tokens'
    | 'playground'
    | 'activity';
type Connection = {
    id: string;
    name: string;
    enabled: boolean;
    health: string;
    models: string[];
    owner_pressure?: string;
    daily_request_cap: number | null;
    hourly_request_cap?: number | null;
    monthly_request_cap?: number | null;
    used_today: number;
    used_hourly?: number;
    used_monthly?: number;
    quota_observations?: {
        near_limit?: boolean;
        cooling_until: string | null;
        rate_limit_source?:
            | 'account_minute'
            | 'upstream_shared_pool'
            | 'unknown'
            | null;
        daily_remaining: number | null;
        tokens_remaining: number | null;
        requests_remaining: number | null;
        model: string;
    }[];
};
type Props = {
    providers: Connection[];
    mode: Mode;
    setMode: (m: Mode) => void;
    open: (tab: Destination) => void;
    status?: string | null;
    canManage: boolean;
    routeCount: number;
    nativeCount: number;
    tokenCount: number;
    requests: number;
    answers: number;
    providerCount: number;
    onSyncAll?: () => void;
    syncing?: boolean;
};

function rateLimitSourceLabel(
    source?: 'account_minute' | 'upstream_shared_pool' | 'unknown' | null,
): string | null {
    if (source === 'account_minute') {
        return 'Account minute limit';
    }
    if (source === 'upstream_shared_pool') {
        return 'Upstream shared pool';
    }
    if (source === 'unknown') {
        return 'Rate limit source unknown';
    }
    return null;
}

function quota(p: Connection) {
    const limits = [
        {
            window: 'Rolling hour',
            cap: p.hourly_request_cap,
            used: p.used_hourly,
        },
        { window: 'UTC day', cap: p.daily_request_cap, used: p.used_today },
        {
            window: 'UTC month',
            cap: p.monthly_request_cap,
            used: p.used_monthly,
        },
    ]
        .flatMap(({ window, cap, used }) =>
            typeof cap === 'number' && cap > 0 && typeof used === 'number'
                ? [{ window, cap, used, ratio: used / cap }]
                : [],
        )
        .sort((a, b) => b.ratio - a.ratio);
    const observations = p.quota_observations ?? [];
    const cooling = observations.some(
        (o) => o.cooling_until && Date.parse(o.cooling_until) > Date.now(),
    );
    const hard =
        p.owner_pressure?.endsWith('_cap_reached') ||
        limits.some((l) => l.used >= l.cap);
    const near =
        p.owner_pressure === 'near' ||
        observations.some((o) => o.near_limit) ||
        limits.some((l) => l.ratio >= 0.75);
    const state = !p.enabled
        ? 'Off'
        : hard
          ? 'Limit reached'
          : cooling
            ? 'Cooling down'
            : p.health !== 'ok'
              ? 'Check connection'
              : !p.models.length
                ? 'Discovery only'
                : near
                  ? 'Prefer backup'
                  : 'Connected';
    return {
        state,
        limits,
        observations,
        attention:
            state !== 'Connected' &&
            state !== 'Off' &&
            state !== 'Discovery only',
    };
}

export default function RoutingOverview({
    providers,
    mode,
    setMode,
    open,
    status,
    canManage,
    routeCount,
    nativeCount,
    tokenCount,
    requests,
    answers,
    providerCount,
    onSyncAll,
    syncing,
}: Props) {
    const [localSyncing, setLocalSyncing] = useState(false);
    const isSyncing = syncing ?? localSyncing;
    const handleSyncAll = () => {
        if (!canManage || isSyncing) {
            return;
        }
        if (onSyncAll) {
            onSyncAll();
            return;
        }
        router.post(
            '/operator/modelfabric/sync-all',
            {},
            {
                preserveScroll: true,
                onStart: () => setLocalSyncing(true),
                onFinish: () => setLocalSyncing(false),
            },
        );
    };

    const coding = mode === 'coding';
    const rows = providers
        .map((p) => ({ p, ...quota(p) }))
        .sort((a, b) => Number(b.attention) - Number(a.attention));
    const alerts = rows.filter((r) => r.attention).length;
    const routeMissing = coding ? nativeCount === 0 : routeCount === 0;
    const connect = !providers.some((p) => p.enabled && p.health === 'ok');
    const task: Destination = connect
        ? 'providers'
        : routeMissing
          ? 'models'
          : !tokenCount
            ? 'tokens'
            : alerts
              ? 'providers'
              : coding
                ? 'activity'
                : 'playground';
    const action = {
        providers: connect ? 'Connect a provider' : 'Review connections',
        models: 'Verify models',
        tokens: 'Create token',
        activity: 'View activity',
        playground: 'Test chat',
    }[task];
    const heading = connect
        ? 'Set up a provider'
        : routeMissing
          ? coding
              ? 'No native coding candidate'
              : 'Verify a free chat model'
          : !tokenCount
            ? 'Create a dedicated token'
            : alerts
              ? 'Review provider limits'
              : coding
                ? 'Check the coding worker'
                : 'Try a test message';
    const hint = connect
        ? 'Choose a provider and sign in. Catalog checks do not send prompts.'
        : routeMissing
          ? coding
              ? 'Native coding requires an attested no-training provider (OpenRouter or Groq), free pricing and documented data protection. A chat connection alone cannot unlock it.'
              : 'Only approved models can receive requests. Review the provider’s pricing and data policy.'
          : !tokenCount
            ? 'Use a separate token for each purpose. Never paste a private key into chat.'
            : alerts
              ? 'New requests prefer eligible alternatives when a limit is near. A single route can still be rate limited.'
              : coding
                ? 'Catalog matches still need live admission, source consent and a successful worker task.'
                : 'Use a public sample first. Check Activity for the actual response.';
    const answerPct =
        requests > 0 ? Math.round((answers / requests) * 100) : null;
    return (
        <div className="mf-home">
            <header className="owner-admin-hero">
                <div>
                    <small>KMJ TECHNO / AI</small>
                    <h1>ModelFabric</h1>
                </div>
                <span className="mf-policy">
                    <ShieldCheck size={16} /> Paid fallback off
                </span>
            </header>
            {status && <p role="status">{status}</p>}
            <section className="mf-guide">
                <div
                    className="mf-switch"
                    role="group"
                    aria-label="Choose a task"
                >
                    {(['chat', 'coding'] as const).map((m) => (
                        <button
                            type="button"
                            key={m}
                            aria-pressed={mode === m}
                            onClick={() => setMode(m)}
                        >
                            {m === 'chat' ? (
                                <MessageSquare size={16} />
                            ) : (
                                <Cpu size={16} />
                            )}
                            {m === 'chat' ? 'Chat' : 'Private coding'}
                        </button>
                    ))}
                </div>
                <div aria-live="polite">
                    <h2>{heading}</h2>
                    <p>{hint}</p>
                </div>
                <div
                    style={{
                        display: 'flex',
                        flexWrap: 'wrap',
                        gap: 10,
                        alignItems: 'center',
                    }}
                >
                    {canManage &&
                    coding &&
                    !routeMissing &&
                    tokenCount > 0 &&
                    !alerts ? (
                        <a
                            className="mf-primary"
                            href="/services/kmj-codebridge"
                        >
                            Open CodeBridge <ArrowRight size={16} />
                        </a>
                    ) : (
                        <button
                            type="button"
                            className="mf-primary"
                            onClick={() => open(canManage ? task : 'activity')}
                        >
                            {canManage ? action : 'View activity'}{' '}
                            <ArrowRight size={16} />
                        </button>
                    )}
                    {canManage && providers.length > 0 && (
                        <button
                            type="button"
                            disabled={isSyncing}
                            data-testid="modelfabric-overview-sync-all"
                            onClick={handleSyncAll}
                        >
                            <RefreshCw
                                size={15}
                                className={isSyncing ? 'animate-spin' : ''}
                            />
                            {isSyncing
                                ? 'Syncing providers…'
                                : 'Sync & auto-admit all'}
                        </button>
                    )}
                </div>
                <div className="mf-metrics">
                    <div>
                        <strong>{coding ? nativeCount : routeCount}</strong>
                        {coding ? 'Coding candidates' : 'Chat routes'}
                    </div>
                    <div>
                        <strong>{tokenCount}</strong>
                        {coding ? 'Coding tokens' : 'Chat tokens'}
                    </div>
                    <div>
                        <button
                            type="button"
                            onClick={() => open('activity')}
                            style={{
                                background: 'transparent',
                                border: 'none',
                                padding: 0,
                                minHeight: 'auto',
                                textAlign: 'left',
                                display: 'block',
                                color: 'inherit',
                            }}
                        >
                            <strong>
                                {answers} / {requests}
                            </strong>
                            Answered · all tasks · 24h
                            {answerPct !== null ? ` (${answerPct}%)` : ''} →
                            View Activity
                        </button>
                    </div>
                </div>
            </section>
            <nav aria-label="ModelFabric tools">
                {(
                    [
                        'providers',
                        'models',
                        'tokens',
                        'playground',
                        'activity',
                    ] as const
                ).map((t) => (
                    <button type="button" key={t} onClick={() => open(t)}>
                        {t === 'providers' ? (
                            <SlidersHorizontal size={15} />
                        ) : t === 'activity' ? (
                            <Activity size={15} />
                        ) : null}
                        {
                            {
                                providers: 'Providers',
                                models: 'Models',
                                tokens: 'API tokens',
                                playground: 'Test chat',
                                activity: 'Activity',
                            }[t]
                        }
                    </button>
                ))}
            </nav>
            <section className="mf-quotas">
                <div className="mf-row">
                    <div>
                        <h2>Provider limits</h2>
                        <p>
                            {alerts
                                ? alerts +
                                  (alerts === 1
                                      ? ' needs attention'
                                      : ' need attention')
                                : 'Owner caps and reported balances'}
                        </p>
                    </div>
                    {canManage && (
                        <button type="button" onClick={() => open('providers')}>
                            <Plus size={16} /> Add provider
                        </button>
                    )}
                </div>
                {!rows.length && (
                    <p>
                        Choose from {providerCount} connections. Some support
                        discovery only.
                    </p>
                )}
                {rows.map(({ p, state, limits, attention, observations }) => (
                    <details key={p.id}>
                        <summary>
                            <span className="mf-name">{p.name}</span>
                            <span
                                className={
                                    attention
                                        ? 'mf-warn'
                                        : state === 'Discovery only'
                                          ? 'mf-meter'
                                          : 'mf-note'
                                }
                            >
                                {state}
                            </span>
                            {limits[0] ? (
                                <span className="mf-meter">
                                    <progress
                                        aria-label={
                                            p.name + ' ' + limits[0].window
                                        }
                                        value={Math.min(
                                            limits[0].used,
                                            limits[0].cap,
                                        )}
                                        max={limits[0].cap}
                                    />
                                    {limits[0].used} / {limits[0].cap} ·{' '}
                                    {limits[0].window}
                                </span>
                            ) : (
                                <span className="mf-meter">No owner cap</span>
                            )}
                        </summary>
                        <div className="mf-body">
                            {limits.map((l) => (
                                <p key={l.window}>
                                    {l.window} · {l.used} used ·{' '}
                                    {Math.max(l.cap - l.used, 0)} left under
                                    your cap
                                </p>
                            ))}
                            {observations.some(
                                (o) =>
                                    o.daily_remaining != null ||
                                    o.tokens_remaining != null ||
                                    o.requests_remaining != null,
                            ) ? (
                                observations.map((o) => (
                                    <p key={o.model}>
                                        {o.model} · Daily requests left{' '}
                                        {o.daily_remaining ?? 'unknown'} ·
                                        Window requests left{' '}
                                        {o.requests_remaining ?? 'unknown'} ·
                                        Tokens left{' '}
                                        {o.tokens_remaining ?? 'unknown'}
                                    </p>
                                ))
                            ) : (
                                <p>
                                    Provider balance unknown. Your own cap does
                                    not guarantee availability.
                                </p>
                            )}
                            {observations
                                .filter(
                                    (o) =>
                                        rateLimitSourceLabel(
                                            o.rate_limit_source,
                                        ) !== null,
                                )
                                .map((o) => (
                                    <p key={`${o.model}-429-source`}>
                                        Last 429 source ·{' '}
                                        {rateLimitSourceLabel(
                                            o.rate_limit_source,
                                        )}
                                    </p>
                                ))}
                            {canManage && (
                                <button
                                    type="button"
                                    onClick={() => open('providers')}
                                >
                                    Manage connections
                                </button>
                            )}
                        </div>
                    </details>
                ))}
                <p className="mf-caption">
                    Routing checks each request. At 75% of an owner cap or
                    per-model daily cap, or earlier during a burst, eligible
                    alternatives get priority. Hard caps still apply.
                </p>
            </section>
        </div>
    );
}
