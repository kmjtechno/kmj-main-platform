import OperatorKristiLiveConsole from '@/components/operator-kristi-live-console';
import OperatorModuleNavigation from '@/components/operator-module-navigation';
import { Head, Link, router } from '@inertiajs/react';
import {
    CheckCircle2,
    Cpu,
    Lock,
    Play,
    RefreshCw,
    ShieldAlert,
    ShieldCheck,
    Sparkles,
    XCircle,
} from 'lucide-react';
import { useMemo, useState } from 'react';

type KristiCapabilityItem = {
    id: string;
    label: string;
    domain: string;
    tier: 'tier_a' | 'tier_b' | 'tier_c' | 'tier_d';
    mobile_visible: boolean;
    requires_exact_sha: boolean;
};

type FreeLlmProvider = {
    priority: number;
    id: string;
    name: string;
    tier: string;
    quota: string;
    privacy: string;
    sensitiveAllowed: boolean;
    configured: boolean;
    admittedModels?: number;
    statusLabel?: string;
    notes: string;
};

type SupremeTier = {
    id: string;
    label: string;
    ownerAction: string;
    summary: string;
};

type EcosystemProduct = {
    id: string;
    name: string;
    host: string;
    role: string;
};

type SupremeOrchestratorConfig = {
    version: string;
    mode: string;
    cycleIntervalMinutes: number;
    hourlyAutoRetryCap: number;
    escalationCooldownMinutes: number;
    tiers: SupremeTier[];
    ecosystemProducts: EcosystemProduct[];
};

type PolicyDecision = {
    allowed: boolean;
    action: string;
    reason: string;
    capability_id: string;
    tier: string | null;
    requires_passkey_approval: boolean;
};

type Props = {
    owner: {
        id: number;
        name: string;
        passkeyEnrolled: boolean;
    };
    policy: {
        adr: string;
        paidFallback: boolean;
        noFreeRouteStatus: string;
    };
    capabilities: KristiCapabilityItem[];
    freeLlmPool: FreeLlmProvider[];
    supremeOrchestrator: SupremeOrchestratorConfig;
};

const tierMeta: Record<
    KristiCapabilityItem['tier'],
    { label: string; tone: string; mode: string }
> = {
    tier_a: {
        label: 'Tier A · Read',
        tone: 'border-emerald-500/40 bg-emerald-500/15 text-emerald-300',
        mode: 'Autonomous',
    },
    tier_b: {
        label: 'Tier B · Stage',
        tone: 'border-sky-500/40 bg-sky-500/15 text-sky-300',
        mode: 'Autonomous',
    },
    tier_c: {
        label: 'Tier C · Critical',
        tone: 'border-amber-500/40 bg-amber-500/15 text-amber-300',
        mode: 'Passkey required',
    },
    tier_d: {
        label: 'Tier D · Blocked',
        tone: 'border-red-500/40 bg-red-500/15 text-red-300',
        mode: 'Diagnose only',
    },
};

export default function OperatorKristi({
    owner,
    policy,
    capabilities,
    freeLlmPool,
    supremeOrchestrator,
}: Props) {
    const [tierFilter, setTierFilter] = useState<
        'all' | KristiCapabilityItem['tier']
    >('all');
    const [selectedCapability, setSelectedCapability] = useState(
        capabilities[0]?.id ?? 'revenue.read_summary',
    );
    const [freeAiRouteVerified, setFreeAiRouteVerified] = useState(true);
    const [targetSha, setTargetSha] = useState('');
    const [evaluating, setEvaluating] = useState(false);
    const [decision, setDecision] = useState<PolicyDecision | null>(null);
    const [evalError, setEvalError] = useState<string | null>(null);
    const [liveVersion, setLiveVersion] = useState<string | null>(null);

    const autonomousCount = useMemo(
        () =>
            capabilities.filter(
                (item) => item.tier === 'tier_a' || item.tier === 'tier_b',
            ).length,
        [capabilities],
    );
    const passkeyCount = useMemo(
        () => capabilities.filter((item) => item.tier === 'tier_c').length,
        [capabilities],
    );
    const blockedCount = useMemo(
        () => capabilities.filter((item) => item.tier === 'tier_d').length,
        [capabilities],
    );
    const connectedPoolCount = useMemo(
        () => freeLlmPool.filter((item) => item.configured).length,
        [freeLlmPool],
    );
    const modelFabricPoolModels = useMemo(() => {
        const mf = freeLlmPool.find(
            (item) =>
                item.id === 'modelfabric' &&
                typeof item.admittedModels === 'number',
        );
        return mf?.admittedModels;
    }, [freeLlmPool]);
    const filteredCapabilities = useMemo(
        () =>
            tierFilter === 'all'
                ? capabilities
                : capabilities.filter((item) => item.tier === tierFilter),
        [capabilities, tierFilter],
    );

    const selectedItem = capabilities.find(
        (item) => item.id === selectedCapability,
    );

    async function runPolicyEvaluation() {
        setEvaluating(true);
        setEvalError(null);
        setDecision(null);

        try {
            const csrfToken = document
                .querySelector('meta[name="csrf-token"]')
                ?.getAttribute('content');
            const payload: {
                capability_id: string;
                free_ai_route_verified: boolean;
                target_sha?: string;
            } = {
                capability_id: selectedCapability,
                free_ai_route_verified: freeAiRouteVerified,
            };
            const trimmedSha = targetSha.trim().toLowerCase();
            if (trimmedSha !== '') {
                payload.target_sha = trimmedSha;
            }

            const response = await fetch('/api/v1/owner/kristi/evaluate', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    ...(csrfToken ? { 'X-CSRF-TOKEN': csrfToken } : {}),
                },
                body: JSON.stringify(payload),
            });

            if (!response.ok) {
                const body = (await response.json().catch(() => null)) as {
                    message?: string;
                } | null;
                setEvalError(
                    body?.message ??
                        `Policy gate returned HTTP ${response.status}.`,
                );
                return;
            }

            const data = (await response.json()) as {
                decision?: PolicyDecision;
            };
            if (data.decision) {
                setDecision(data.decision);
            } else {
                setEvalError(
                    'Policy gate response did not include a decision.',
                );
            }
        } catch {
            setEvalError('Unable to reach /api/v1/owner/kristi/evaluate.');
        } finally {
            setEvaluating(false);
        }
    }

    return (
        <>
            <Head title="Kristi AI Control Center" />
            <div className="owner-admin-page kmj-admin-shell flex min-w-0 flex-1 flex-col gap-6 p-4 sm:p-6 lg:p-8">
                <OperatorModuleNavigation active="kristi" />

                <section className="owner-admin-hero kmj-admin-hero rounded-[1.65rem] p-6 sm:p-8">
                    <div className="flex flex-wrap items-start justify-between gap-4">
                        <div className="max-w-3xl">
                            <p className="inline-flex items-center gap-1.5 text-xs font-semibold tracking-wider text-red-400 uppercase">
                                <Sparkles className="h-3.5 w-3.5" />
                                Owner AI Control Plane · {policy.adr} ·{' '}
                                {liveVersion ?? supremeOrchestrator.version}
                            </p>
                            <h1 className="mt-1 text-3xl font-black tracking-tight sm:text-4xl">
                                Kristi AI Control Center
                            </h1>
                            <p className="text-muted-foreground mt-2 text-sm">
                                Central Super Admin governance for Kristi
                                Supreme Ecosystem Orchestrator, Passkey risk
                                gates, and the zero-card {freeLlmPool.length}
                                -tier Free Cloud LLM rotation pool. API keys
                                remain local on KMJ-elite and are never
                                displayed or transmitted here.
                            </p>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            <Link
                                href="/operator/modelfabric"
                                className="rounded-lg border border-white/20 bg-black/60 px-4 py-2 text-sm font-medium text-white backdrop-blur-sm transition hover:bg-black/75"
                            >
                                ModelFabric
                            </Link>
                            <Link
                                href="/operator/ops"
                                className="rounded-lg border border-white/20 bg-black/60 px-4 py-2 text-sm font-medium text-white backdrop-blur-sm transition hover:bg-black/75"
                            >
                                Operations
                            </Link>
                            <button
                                type="button"
                                onClick={() => router.reload()}
                                className="inline-flex items-center gap-1.5 rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white"
                            >
                                <RefreshCw className="h-4 w-4" />
                                Refresh
                            </button>
                        </div>
                    </div>
                </section>

                <OperatorKristiLiveConsole
                    configured
                    poolModelCount={modelFabricPoolModels}
                    poolReadyProviders={connectedPoolCount}
                    poolTotalProviders={freeLlmPool.length}
                    onVersionDetected={setLiveVersion}
                />

                <section
                    aria-label="Kristi governance summary"
                    className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4"
                >
                    <div className="bg-card rounded-2xl border p-5">
                        <div className="text-muted-foreground flex items-center gap-2 text-xs font-semibold uppercase">
                            <ShieldCheck className="h-4 w-4 text-emerald-400" />
                            Owner Passkey
                        </div>
                        <div className="mt-2 text-2xl font-black">
                            {owner.passkeyEnrolled ? 'Enrolled' : 'Missing'}
                        </div>
                        <p className="text-muted-foreground mt-1 text-xs">
                            Signed in as {owner.name}
                        </p>
                    </div>
                    <div className="bg-card rounded-2xl border p-5">
                        <div className="text-muted-foreground flex items-center gap-2 text-xs font-semibold uppercase">
                            <Lock className="h-4 w-4 text-sky-400" />
                            Paid Fallback
                        </div>
                        <div className="mt-2 text-2xl font-black">
                            {policy.paidFallback ? 'ON' : 'OFF (Zero-Cost)'}
                        </div>
                        <p className="text-muted-foreground mt-1 text-xs">
                            Fails closed as {policy.noFreeRouteStatus}
                        </p>
                    </div>
                    <div className="bg-card rounded-2xl border p-5">
                        <div className="text-muted-foreground flex items-center gap-2 text-xs font-semibold uppercase">
                            <Sparkles className="h-4 w-4 text-violet-400" />
                            Capabilities
                        </div>
                        <div className="mt-2 text-2xl font-black">
                            {capabilities.length}
                        </div>
                        <p className="text-muted-foreground mt-1 text-xs">
                            {autonomousCount} autonomous · {passkeyCount}{' '}
                            passkey · {blockedCount} blocked
                        </p>
                    </div>
                    <div className="bg-card rounded-2xl border p-5">
                        <div className="text-muted-foreground flex items-center gap-2 text-xs font-semibold uppercase">
                            <Cpu className="h-4 w-4 text-amber-400" />
                            Free LLM Pool
                        </div>
                        <div className="mt-2 text-2xl font-black">
                            {connectedPoolCount}/{freeLlmPool.length} Ready
                        </div>
                        <p className="text-muted-foreground mt-1 text-xs">
                            Synced with ModelFabric + local fallback
                        </p>
                    </div>
                </section>

                <section
                    aria-label="Supreme Ecosystem Orchestrator"
                    className="bg-card min-w-0 space-y-5 rounded-2xl border p-5 sm:p-6"
                >
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="flex items-center gap-2">
                            <Sparkles className="h-5 w-5 text-red-400" />
                            <h2 className="text-lg font-bold">
                                Supreme Ecosystem Orchestrator (
                                {supremeOrchestrator.version})
                            </h2>
                        </div>
                        <span className="rounded-full border border-sky-500/40 bg-sky-500/15 px-3 py-1 font-mono text-xs font-semibold text-sky-300">
                            {supremeOrchestrator.mode} ·{' '}
                            {supremeOrchestrator.cycleIntervalMinutes}m cycle
                        </span>
                    </div>
                    <p className="text-muted-foreground text-xs leading-relaxed">
                        Kristi runs a bounded Tier-A/B observation and
                        self-healing loop every{' '}
                        {supremeOrchestrator.cycleIntervalMinutes} minutes (max{' '}
                        {supremeOrchestrator.hourlyAutoRetryCap}{' '}
                        auto-retries/hr,{' '}
                        {supremeOrchestrator.escalationCooldownMinutes}m alert
                        cooldown), escalating only exception-level Tier-C
                        decisions to the owner.
                    </p>
                    <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-4">
                        {supremeOrchestrator.tiers.map((tier) => (
                            <div
                                key={tier.id}
                                className="bg-background/60 rounded-xl border p-4"
                            >
                                <div className="flex items-center justify-between gap-2">
                                    <span className="text-xs font-bold">
                                        {tier.label}
                                    </span>
                                    <span className="text-muted-foreground font-mono text-[11px]">
                                        {tier.ownerAction}
                                    </span>
                                </div>
                                <p className="text-muted-foreground mt-2 text-xs leading-relaxed">
                                    {tier.summary}
                                </p>
                            </div>
                        ))}
                    </div>
                    <div>
                        <h3 className="text-muted-foreground mb-3 text-xs font-semibold tracking-wider uppercase">
                            Managed KMJ Ecosystem Products (
                            {supremeOrchestrator.ecosystemProducts.length})
                        </h3>
                        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                            {supremeOrchestrator.ecosystemProducts.map(
                                (prod) => (
                                    <div
                                        key={prod.id}
                                        className="bg-background/60 rounded-xl border p-3.5"
                                    >
                                        <div className="text-sm font-semibold">
                                            {prod.name}
                                        </div>
                                        <div className="text-muted-foreground mt-0.5 font-mono text-[11px]">
                                            {prod.host}
                                        </div>
                                        <p className="text-muted-foreground mt-1.5 text-xs">
                                            {prod.role}
                                        </p>
                                    </div>
                                ),
                            )}
                        </div>
                    </div>
                </section>

                <section className="bg-card min-w-0 space-y-4 rounded-2xl border p-5 sm:p-6">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="flex items-center gap-2">
                            <Cpu className="h-5 w-5 text-red-400" />
                            <h2 className="text-lg font-bold">
                                {freeLlmPool.length}-Tier Free Cloud LLM
                                Auto-Rotation Pool
                            </h2>
                        </div>
                        <span className="rounded-full border border-emerald-500/40 bg-emerald-500/15 px-3 py-1 text-xs font-semibold text-emerald-300">
                            Zero Credit Card Policy
                        </span>
                    </div>
                    <p className="text-muted-foreground text-xs leading-relaxed">
                        Priority rotation order used by Kristi{' '}
                        {supremeOrchestrator.version}+ planner on KMJ-elite,
                        synced live with connected ModelFabric providers.
                        Requests hitting HTTP 429 automatically cool down and
                        fail over to the next tier. Requests marked sensitive
                        automatically skip training-enabled free APIs
                        (OpenRouter, Gemini AI Studio, NVIDIA NIM, Cerebras,
                        Mistral, Cohere, Hugging Face, Kilo).
                    </p>
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead className="text-muted-foreground border-b text-xs uppercase">
                                <tr>
                                    <th className="p-3">#</th>
                                    <th className="p-3">Provider</th>
                                    <th className="p-3">Tier</th>
                                    <th className="p-3">Status</th>
                                    <th className="p-3">Free Quota</th>
                                    <th className="p-3">Privacy</th>
                                    <th className="p-3">Notes</th>
                                </tr>
                            </thead>
                            <tbody>
                                {freeLlmPool.map((provider) => {
                                    const admitted =
                                        provider.admittedModels ?? 0;
                                    const statusTone =
                                        admitted > 0
                                            ? 'border-emerald-500/40 bg-emerald-500/15 text-emerald-300'
                                            : provider.configured
                                              ? 'border-amber-500/40 bg-amber-500/15 text-amber-300'
                                              : 'border-white/15 bg-white/5 text-muted-foreground';

                                    return (
                                        <tr
                                            key={provider.id}
                                            className="border-b last:border-0"
                                        >
                                            <td className="p-3 font-mono text-xs">
                                                {provider.priority}
                                            </td>
                                            <td className="p-3">
                                                <div className="font-semibold">
                                                    {provider.name}
                                                </div>
                                                <div className="text-muted-foreground font-mono text-xs">
                                                    {provider.id}
                                                </div>
                                            </td>
                                            <td className="p-3 text-xs">
                                                {provider.tier}
                                            </td>
                                            <td className="p-3">
                                                <span
                                                    className={`inline-flex rounded-full border px-2.5 py-0.5 text-xs font-semibold ${statusTone}`}
                                                >
                                                    {provider.statusLabel ??
                                                        (provider.configured
                                                            ? 'Connected'
                                                            : 'Not connected')}
                                                </span>
                                            </td>
                                            <td className="p-3 text-xs">
                                                {provider.quota}
                                            </td>
                                            <td className="p-3">
                                                <span
                                                    className={`inline-flex rounded-full border px-2.5 py-0.5 text-xs font-semibold ${
                                                        provider.sensitiveAllowed
                                                            ? 'border-emerald-500/40 bg-emerald-500/15 text-emerald-300'
                                                            : 'border-amber-500/40 bg-amber-500/15 text-amber-300'
                                                    }`}
                                                >
                                                    {provider.privacy}
                                                </span>
                                            </td>
                                            <td className="text-muted-foreground p-3 text-xs">
                                                {provider.notes}
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                </section>

                <section className="grid gap-6 xl:grid-cols-5">
                    <div className="bg-card space-y-4 rounded-2xl border p-5 sm:p-6 xl:col-span-3">
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <div className="flex items-center gap-2">
                                <ShieldCheck className="h-5 w-5 text-red-400" />
                                <h2 className="text-lg font-bold">
                                    Governed Capability Matrix (
                                    {filteredCapabilities.length})
                                </h2>
                            </div>
                            <select
                                aria-label="Filter capabilities by risk tier"
                                value={tierFilter}
                                onChange={(e) =>
                                    setTierFilter(
                                        e.target.value as
                                            | 'all'
                                            | KristiCapabilityItem['tier'],
                                    )
                                }
                                className="bg-background rounded-lg border px-3 py-1.5 text-sm"
                            >
                                <option value="all">All tiers</option>
                                <option value="tier_a">Tier A · Read</option>
                                <option value="tier_b">Tier B · Stage</option>
                                <option value="tier_c">
                                    Tier C · Critical
                                </option>
                                <option value="tier_d">Tier D · Blocked</option>
                            </select>
                        </div>

                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-sm">
                                <thead className="text-muted-foreground border-b text-xs uppercase">
                                    <tr>
                                        <th className="p-3">Capability</th>
                                        <th className="p-3">Domain</th>
                                        <th className="p-3">Risk Tier</th>
                                        <th className="p-3">Exact SHA</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {filteredCapabilities.map((cap) => (
                                        <tr
                                            key={cap.id}
                                            className="border-b last:border-0"
                                        >
                                            <td className="p-3">
                                                <div className="font-semibold">
                                                    {cap.label}
                                                </div>
                                                <div className="text-muted-foreground font-mono text-xs">
                                                    {cap.id}
                                                </div>
                                            </td>
                                            <td className="p-3 text-xs capitalize">
                                                {cap.domain}
                                            </td>
                                            <td className="p-3">
                                                <span
                                                    className={`inline-flex rounded-full border px-2.5 py-0.5 text-xs font-semibold ${tierMeta[cap.tier].tone}`}
                                                >
                                                    {tierMeta[cap.tier].label}
                                                </span>
                                            </td>
                                            <td className="p-3 text-xs">
                                                {cap.requires_exact_sha ? (
                                                    <span className="inline-flex rounded-full border border-amber-500/40 bg-amber-500/15 px-2.5 py-0.5 font-semibold text-amber-300">
                                                        Required
                                                    </span>
                                                ) : (
                                                    <span className="text-muted-foreground">
                                                        Optional
                                                    </span>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div className="bg-card space-y-4 rounded-2xl border p-5 sm:p-6 xl:col-span-2">
                        <div className="flex items-center gap-2">
                            <ShieldAlert className="h-5 w-5 text-amber-400" />
                            <h2 className="text-lg font-bold">
                                Live Policy Gate Evaluator
                            </h2>
                        </div>
                        <p className="text-muted-foreground text-xs leading-relaxed">
                            Tests the live ADR-005 / ADR-009 gate via{' '}
                            <code className="font-mono">
                                /api/v1/owner/kristi/evaluate
                            </code>{' '}
                            without executing any external action.
                        </p>

                        <div className="space-y-3">
                            <label className="block space-y-1">
                                <span className="text-xs font-semibold">
                                    Capability
                                </span>
                                <select
                                    value={selectedCapability}
                                    onChange={(e) =>
                                        setSelectedCapability(e.target.value)
                                    }
                                    className="bg-background w-full rounded-lg border px-3 py-2 text-sm"
                                >
                                    {capabilities.map((cap) => (
                                        <option key={cap.id} value={cap.id}>
                                            {cap.id} ({cap.tier})
                                        </option>
                                    ))}
                                </select>
                            </label>

                            <div className="bg-background/60 flex items-center justify-between gap-3 rounded-xl border px-3.5 py-2.5">
                                <span
                                    id="kristi-free-route-label"
                                    className="text-xs font-medium"
                                >
                                    Free AI route verified (zero-cost tier
                                    active)
                                </span>
                                <button
                                    type="button"
                                    role="switch"
                                    aria-checked={freeAiRouteVerified}
                                    aria-labelledby="kristi-free-route-label"
                                    onClick={() =>
                                        setFreeAiRouteVerified((prev) => !prev)
                                    }
                                    className={`relative inline-flex h-6 w-11 shrink-0 cursor-pointer items-center rounded-full border transition-colors ${
                                        freeAiRouteVerified
                                            ? 'border-emerald-500/60 bg-emerald-500/30'
                                            : 'border-white/15 bg-white/10'
                                    }`}
                                >
                                    <span
                                        className={`inline-block h-4 w-4 rounded-full bg-white shadow-sm transition-transform ${
                                            freeAiRouteVerified
                                                ? 'translate-x-5'
                                                : 'translate-x-1'
                                        }`}
                                    />
                                </button>
                            </div>

                            <label className="block space-y-1">
                                <span className="text-xs font-semibold">
                                    Target Commit SHA{' '}
                                    {selectedItem?.requires_exact_sha
                                        ? '(40-hex required)'
                                        : '(optional)'}
                                </span>
                                <input
                                    type="text"
                                    value={targetSha}
                                    onChange={(e) =>
                                        setTargetSha(e.target.value)
                                    }
                                    placeholder="e.g. 190b39900034a92b2a0137bba5a7d1fb455bc463"
                                    className="bg-background w-full rounded-lg border px-3 py-2 font-mono text-xs"
                                />
                            </label>

                            <button
                                type="button"
                                disabled={evaluating}
                                onClick={runPolicyEvaluation}
                                className="inline-flex w-full items-center justify-center gap-2 rounded-lg bg-red-600 px-4 py-2.5 text-sm font-semibold text-white disabled:opacity-60"
                            >
                                <Play className="h-4 w-4" />
                                {evaluating
                                    ? 'Evaluating gate...'
                                    : 'Evaluate Policy Gate'}
                            </button>
                        </div>

                        {evalError && (
                            <div
                                role="alert"
                                className="rounded-xl border border-red-500/40 bg-red-500/15 p-3 text-xs text-red-200"
                            >
                                {evalError}
                            </div>
                        )}

                        {decision && (
                            <div
                                role="status"
                                className={`space-y-2 rounded-xl border p-4 text-xs ${
                                    decision.allowed
                                        ? 'border-emerald-500/40 bg-emerald-500/15 text-emerald-200'
                                        : 'border-amber-500/40 bg-amber-500/15 text-amber-200'
                                }`}
                            >
                                <div className="flex items-center gap-2 font-bold">
                                    {decision.allowed ? (
                                        <CheckCircle2 className="h-4 w-4" />
                                    ) : (
                                        <XCircle className="h-4 w-4" />
                                    )}
                                    {decision.allowed
                                        ? 'ALLOWED'
                                        : 'BLOCKED / APPROVAL REQUIRED'}
                                </div>
                                <dl className="grid grid-cols-2 gap-1 font-mono text-[11px]">
                                    <dt className="opacity-75">action</dt>
                                    <dd>{decision.action}</dd>
                                    <dt className="opacity-75">reason</dt>
                                    <dd>{decision.reason}</dd>
                                    <dt className="opacity-75">tier</dt>
                                    <dd>{decision.tier ?? 'n/a'}</dd>
                                    <dt className="opacity-75">passkey</dt>
                                    <dd>
                                        {decision.requires_passkey_approval
                                            ? 'required'
                                            : 'no'}
                                    </dd>
                                </dl>
                            </div>
                        )}

                        {!decision && !evalError && selectedItem && (
                            <div className="bg-background/60 space-y-2 rounded-xl border p-4 text-xs">
                                <div className="flex items-center justify-between gap-2">
                                    <span className="text-muted-foreground font-semibold tracking-wider uppercase">
                                        Selected Gate Preview
                                    </span>
                                    <span
                                        className={`inline-flex rounded-full border px-2 py-0.5 text-[11px] font-semibold ${tierMeta[selectedItem.tier].tone}`}
                                    >
                                        {tierMeta[selectedItem.tier].mode}
                                    </span>
                                </div>
                                <p className="text-muted-foreground leading-relaxed">
                                    {selectedItem.label}
                                </p>
                                <dl className="grid grid-cols-2 gap-1.5 border-t pt-2 font-mono text-[11px]">
                                    <dt className="text-muted-foreground">
                                        domain
                                    </dt>
                                    <dd className="capitalize">
                                        {selectedItem.domain}
                                    </dd>
                                    <dt className="text-muted-foreground">
                                        exact_sha
                                    </dt>
                                    <dd>
                                        {selectedItem.requires_exact_sha
                                            ? 'required (40-hex)'
                                            : 'optional'}
                                    </dd>
                                    <dt className="text-muted-foreground">
                                        free_route
                                    </dt>
                                    <dd>
                                        {freeAiRouteVerified
                                            ? 'verified'
                                            : 'unverified (fail-closed)'}
                                    </dd>
                                </dl>
                            </div>
                        )}
                    </div>
                </section>
            </div>
        </>
    );
}
