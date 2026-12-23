import {
    operations,
    OwnerSections,
    useOwnerSection,
} from '@/components/owner-sections';
import { formatIstStamp } from '@/lib/format-ist-date-time';
import { Head, router } from '@inertiajs/react';
import OperatorModuleNavigation from '@/components/operator-module-navigation';
import CodeBridgeStageControl from '@/components/codebridge/codebridge-stage-control';
import {
    Activity,
    ArchiveRestore,
    Bot,
    CloudCog,
    Database,
    HardDrive,
    MemoryStick,
    RefreshCw,
    RotateCw,
    Server,
    ShieldCheck,
    ShieldEllipsis,
    TriangleAlert,
} from 'lucide-react';
import { useEffect, useState } from 'react';

type OpsSnapshot = {
    captured_at: string;
    environment: string;
    deployed_sha: string | null;
    cpu: {
        cores: number;
        load_1m: number;
        load_5m: number;
        load_15m: number;
        load_percent_estimate: number;
    };
    memory: {
        total_bytes: number;
        used_bytes: number;
        available_bytes: number;
        used_percent: number;
    };
    disk: {
        total_bytes: number;
        used_bytes: number;
        free_bytes: number;
        used_percent: number;
    };
    uptime_seconds: number | null;
    php: {
        memory_usage_bytes: number;
        memory_peak_bytes: number;
        memory_limit: string;
    };
    database: { status: string };
    failed_jobs: number;
    queue_restart_at: number | null;
};

type BackupStatus = {
    status: string;
    completed_at: string | null;
    age_hours: number | null;
    max_age_hours: number;
    git_sha: string | null;
};

type ComplianceSignal = {
    code: string;
    status: string;
    value: number | null;
    unit: string;
    warning_threshold?: number;
    critical_threshold?: number;
};

type OperationalReadiness = {
    deployment: {
        status: string;
        deployed_sha: string | null;
        database_status: string;
        evidence: string;
    };
    backups: Record<'daily' | 'weekly' | 'monthly', BackupStatus>;
    autonomous_worker: {
        status: string;
        source: string;
        execution_gate: string;
        write_gate: string;
        live_run_observed: boolean;
    };
    free_ai_router: {
        status: string;
        policy: string;
        configured_provider_count: number;
        configured_providers: string[];
        live_route_observed: boolean;
        paid_fallback: boolean;
    };
    compliance_guard: {
        status: string;
        mode: string;
        provider_policy_enforcement: string;
        legal_interpretation: boolean;
        signals: ComplianceSignal[];
    };
};

type ActionAudit = {
    id: number;
    actor_user_id: number;
    action: string;
    outcome: string;
    created_at: string | null;
};

type OutboxHealth = {
    status: string;
    max_attempts: number;
    pending: number;
    due: number;
    retrying: number;
    exhausted: number;
    published: number;
    recent_exhausted: Array<{
        id: string;
        event_type: string;
        aggregate_type: string;
        aggregate_id: string;
        organization_id: string | null;
        attempts: number;
        last_error: string | null;
        occurred_at: string | null;
        updated_at: string | null;
    }>;
};

type EliteRelease = {
    status: string;
    reason: string;
    captured_at_unix?: number | null;
    current_release?: string | null;
    approved_sha?: string | null;
    expected_current_release?: string | null;
    promoted_sha?: string | null;
    staging_origin_verified?: boolean;
    independent_dr_verified?: boolean;
    deploy_triggered?: boolean;
};

type ReleasePrepare = {
    main_head: string | null;
    status: {
        state: string;
        approved_sha: string;
        detail: string;
        updated_at_unix: number;
    } | null;
};

type Props = {
    releasePrepare: ReleasePrepare;
    codebridgeStage: {
        status: string;
        configured: boolean;
        workflow_url: string;
    };
    snapshot: OpsSnapshot;
    eliteRelease: EliteRelease;
    readiness: OperationalReadiness;
    outbox: OutboxHealth;
    recentActions: ActionAudit[];
};

function bytes(value: number): string {
    if (value <= 0) {
        return '0 B';
    }

    const units = ['B', 'KB', 'MB', 'GB', 'TB'];
    const index = Math.min(
        Math.floor(Math.log(value) / Math.log(1024)),
        units.length - 1,
    );

    return `${(value / 1024 ** index).toFixed(index >= 3 ? 1 : 0)} ${units[index]}`;
}

function uptime(seconds: number | null): string {
    if (seconds === null) {
        return 'Unavailable';
    }

    const days = Math.floor(seconds / 86400);
    const hours = Math.floor((seconds % 86400) / 3600);
    const minutes = Math.floor((seconds % 3600) / 60);

    return `${days}d ${hours}h ${minutes}m`;
}

function statusTone(status: string): string {
    const alreadyLive = status === 'already_live_observed';
    if (alreadyLive || ['healthy', 'fresh', 'enabled'].includes(status)) {
        return 'border-emerald-500/20 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300';
    }

    if (['critical', 'degraded', 'invalid'].includes(status)) {
        return 'border-red-500/20 bg-red-500/10 text-red-700 dark:text-red-300';
    }

    return 'border-amber-500/20 bg-amber-500/10 text-amber-700 dark:text-amber-300';
}

function StatusPill({ status }: { status: string }) {
    return (
        <span
            className={`inline-flex rounded-full border px-2.5 py-1 text-[10px] font-black tracking-wide uppercase ${statusTone(status)}`}
        >
            {status.replaceAll('_', ' ')}
        </span>
    );
}

function Gauge({ value }: { value: number }) {
    const width = Math.min(100, Math.max(0, value));

    return (
        <div className="bg-muted mt-4 h-2 overflow-hidden rounded-full">
            <div
                className="h-full rounded-full bg-red-500 transition-[width] duration-500"
                style={{ width: `${width}%` }}
            />
        </div>
    );
}

function MetricCard({
    icon: Icon,
    label,
    value,
    detail,
    gauge,
}: {
    icon: typeof Activity;
    label: string;
    value: string;
    detail: string;
    gauge?: number;
}) {
    return (
        <div className="kmj-admin-metric p-5">
            <div className="flex items-center justify-between gap-3">
                <span className="text-muted-foreground text-xs font-bold tracking-wide uppercase">
                    {label}
                </span>
                <Icon className="h-4 w-4 text-red-500" />
            </div>
            <div className="mt-3 text-3xl font-black tracking-tight">
                {value}
            </div>
            <div className="text-muted-foreground mt-1 text-xs">{detail}</div>
            {gauge !== undefined ? <Gauge value={gauge} /> : null}
        </div>
    );
}

function ReadinessCard({
    icon: Icon,
    label,
    status,
    detail,
    children,
}: {
    icon: typeof Activity;
    label: string;
    status: string;
    detail: string;
    children?: React.ReactNode;
}) {
    return (
        <div className="bg-card rounded-2xl border p-5">
            <div className="flex items-center justify-between gap-3">
                <div className="flex items-center gap-2">
                    <Icon className="h-4 w-4 text-red-500" />
                    <span className="text-xs font-black tracking-wide uppercase">
                        {label}
                    </span>
                </div>
                <StatusPill status={status} />
            </div>
            <p className="text-muted-foreground mt-3 text-xs leading-5">
                {detail}
            </p>
            {children}
        </div>
    );
}

function backupDetail(backup: BackupStatus): string {
    if (backup.age_hours === null) {
        return 'No verified success marker yet';
    }

    return `${backup.age_hours.toFixed(1)}h old · freshness window ${backup.max_age_hours}h`;
}

export default function OperatorOps({
    codebridgeStage,
    snapshot,
    readiness,
    recentActions,
    outbox,
    eliteRelease,
    releasePrepare,
}: Props) {
    const fragment = useOwnerSection();
    const active =
        operations.find(([id]) => id === fragment)?.[0] ?? 'owner-readiness';
    const [refreshing, setRefreshing] = useState(false);
    const [restarting, setRestarting] = useState(false);
    const [activationRequesting, setActivationRequesting] = useState(false);
    const [admissionRequesting, setAdmissionRequesting] = useState(false);
    const [intentError, setIntentError] = useState<string | null>(null);
    const [intentNotice, setIntentNotice] = useState<string | null>(null);
    const [qaAttested, setQaAttested] = useState(false);
    const [prepareRequesting, setPrepareRequesting] = useState(false);
    const [backupRollbackAttested, setBackupRollbackAttested] = useState(false);
    const [migrateAccepted, setMigrateAccepted] = useState(false);

    const clearIntentFeedback = () => {
        setIntentError(null);
        setIntentNotice(null);
    };

    const showIntentError = (errors: Record<string, string>) => {
        const fallback = 'Check release readiness before retrying.';
        setIntentError(errors.release_intent ?? fallback);
    };

    const showIntentQueued = () => {
        setIntentNotice('Request queued; check release readiness.');
    };

    const refresh = () => {
        clearIntentFeedback();
        setRefreshing(true);
        router.reload({
            only: [
                'snapshot',
                'readiness',
                'eliteRelease',
                'releasePrepare',
                'outbox',
                'recentActions',
            ],
            onFinish: () => setRefreshing(false),
        });
    };

    useEffect(() => {
        // Owner telemetry does not need to poll when this browser tab is
        // hidden. This reduces idle VPS load without stopping background jobs.
        const refreshVisible = () => {
            if (document.visibilityState !== 'visible') return;

            router.reload({
                only: [
                    'snapshot',
                    'readiness',
                    'eliteRelease',
                    'releasePrepare',
                    'outbox',
                    'recentActions',
                ],
            });
        };
        const resumeWhenVisible = () => {
            if (document.visibilityState === 'visible') refreshVisible();
        };
        const timer = window.setInterval(refreshVisible, 15_000);
        document.addEventListener('visibilitychange', resumeWhenVisible);

        return () => {
            window.clearInterval(timer);
            document.removeEventListener('visibilitychange', resumeWhenVisible);
        };
    }, []);

    const restartQueue = () => {
        if (
            !window.confirm(
                'Restart queue workers? Running jobs are allowed to finish before workers restart.',
            )
        ) {
            return;
        }

        setRestarting(true);
        router.post(
            '/operator/ops/actions/queue-restart',
            {},
            {
                preserveScroll: true,
                onFinish: () => setRestarting(false),
            },
        );
    };

    const canRequestActivation =
        eliteRelease.status === 'preflight_ready_only' &&
        eliteRelease.reason === 'READY_APPROVED_RELEASE' &&
        typeof eliteRelease.approved_sha === 'string' &&
        /^[a-f0-9]{40}$/.test(eliteRelease.approved_sha) &&
        typeof eliteRelease.current_release === 'string' &&
        /^platform-[a-f0-9]{12}$/.test(eliteRelease.current_release) &&
        eliteRelease.expected_current_release ===
            eliteRelease.current_release &&
        eliteRelease.promoted_sha === eliteRelease.approved_sha &&
        eliteRelease.deploy_triggered === false;

    const requestActivation = () => {
        if (
            !canRequestActivation ||
            !eliteRelease.approved_sha ||
            !eliteRelease.current_release
        ) {
            return;
        }

        if (
            !window.confirm(
                `Request the existing protected production-release unit for exact SHA ${eliteRelease.approved_sha} from ${eliteRelease.current_release}? This records an owner intent, not a successful deployment. All independent protected gates must still pass.`,
            )
        ) {
            return;
        }

        clearIntentFeedback();
        setActivationRequesting(true);
        router.post(
            '/operator/ops/actions/release-activation-intent',
            {
                approved_sha: eliteRelease.approved_sha,
                expected_current_release: eliteRelease.current_release,
                confirmation: 'REQUEST_APPROVED_PRODUCTION_RELEASE',
            },
            {
                preserveScroll: true,
                onError: showIntentError,
                onSuccess: showIntentQueued,
                onFinish: () => setActivationRequesting(false),
            },
        );
    };

    const canRequestAdmission =
        eliteRelease.status === 'blocked' &&
        eliteRelease.reason === 'BLOCKED_ACCEPTANCE_SCHEMA' &&
        typeof eliteRelease.approved_sha === 'string' &&
        /^[a-f0-9]{40}$/.test(eliteRelease.approved_sha) &&
        typeof eliteRelease.current_release === 'string' &&
        /^platform-[a-f0-9]{12}$/.test(eliteRelease.current_release) &&
        eliteRelease.expected_current_release ===
            eliteRelease.current_release &&
        eliteRelease.deploy_triggered === false;

    const requestAdmission = () => {
        if (
            !canRequestAdmission ||
            !qaAttested ||
            !eliteRelease.approved_sha ||
            !eliteRelease.current_release
        ) {
            return;
        }

        if (
            !window.confirm(
                `Ask the root broker to verify all evidence receipts and write the release admission for exact SHA ${eliteRelease.approved_sha}? This records an owner intent and your authenticated-QA attestation. It does not deploy anything.`,
            )
        ) {
            return;
        }

        clearIntentFeedback();
        setAdmissionRequesting(true);
        router.post(
            '/operator/ops/actions/release-admission-intent',
            {
                approved_sha: eliteRelease.approved_sha,
                expected_current_release: eliteRelease.current_release,
                confirmation: 'REQUEST_RELEASE_ADMISSION',
                owner_authenticated_qa_attested: true,
            },
            {
                preserveScroll: true,
                onError: showIntentError,
                onSuccess: showIntentQueued,
                onFinish: () => setAdmissionRequesting(false),
            },
        );
    };

    const prepareSha = releasePrepare.main_head;
    const prepareBusy =
        releasePrepare.status?.state === 'preparing' ||
        releasePrepare.status?.state === 'migrating';
    const canRequestPrepare =
        typeof prepareSha === 'string' &&
        /^[a-f0-9]{40}$/.test(prepareSha) &&
        eliteRelease.current_release !==
            `platform-${prepareSha.slice(0, 12)}` &&
        !prepareBusy;

    const requestPrepare = () => {
        if (
            !canRequestPrepare ||
            !backupRollbackAttested ||
            !migrateAccepted ||
            !prepareSha
        ) {
            return;
        }

        if (
            !window.confirm(
                `Ask the root broker to stage and approve exact main SHA ${prepareSha}? It re-checks main head, every CI check and the pinned helper, never activates, and runs migrations only after this SHA is live.`,
            )
        ) {
            return;
        }

        clearIntentFeedback();
        setPrepareRequesting(true);
        router.post(
            '/operator/ops/actions/release-prepare-intent',
            {
                approved_sha: prepareSha,
                confirmation: 'REQUEST_RELEASE_PREPARE',
                owner_backup_rollback_attested: true,
                migrate_after_activation_accepted: true,
            },
            {
                preserveScroll: true,
                onError: showIntentError,
                onSuccess: showIntentQueued,
                onFinish: () => setPrepareRequesting(false),
            },
        );
    };

    const databaseHealthy = snapshot.database.status === 'healthy';
    const providers = readiness.free_ai_router.configured_providers;

    return (
        <>
            <Head title="Ops Command Center" />
            <div className="owner-admin-page kmj-admin-shell flex h-full min-w-0 flex-1 flex-col gap-6 overflow-x-auto p-4 sm:p-6 lg:p-8">
                <OperatorModuleNavigation active="operations" />
                <section className="owner-admin-hero kmj-admin-hero rounded-[1.65rem] p-6 sm:p-8 lg:p-10">
                    <div className="flex flex-col justify-between gap-5 lg:flex-row lg:items-end">
                        <div className="max-w-3xl">
                            <div className="inline-flex items-center gap-2 rounded-full border border-emerald-500/20 bg-emerald-500/5 px-3 py-1 text-xs font-bold text-emerald-600 dark:text-emerald-400">
                                <ShieldCheck className="h-3.5 w-3.5" />
                                Platform Owner · passkey gated · safe actions
                                only
                            </div>
                            <h1 className="mt-4 text-3xl font-black tracking-tight sm:text-4xl">
                                KMJ Ops Command Center
                            </h1>
                            <p className="text-muted-foreground mt-3 max-w-2xl text-sm leading-6">
                                Real server telemetry, evidence-based readiness
                                and audited recovery controls. Unknown external
                                state stays explicitly unobserved instead of
                                being guessed.
                            </p>
                        </div>
                        <a
                            href="/operator/release-center"
                            className="hover:bg-muted inline-flex items-center justify-center gap-2 rounded-xl border px-4 py-3 text-xs font-bold transition"
                        >
                            Release Center
                        </a>
                        <button
                            type="button"
                            onClick={refresh}
                            disabled={refreshing}
                            className="hover:bg-muted inline-flex items-center justify-center gap-2 rounded-xl border px-4 py-3 text-xs font-bold transition disabled:opacity-50"
                        >
                            <RefreshCw
                                className={`h-4 w-4 ${refreshing ? 'animate-spin' : ''}`}
                            />
                            Refresh now
                        </button>
                    </div>
                </section>
                <OwnerSections
                    label="Operations views"
                    items={operations}
                    active={active}
                />
                <div
                    className="owner-section"
                    hidden={active !== 'elite-release-control'}
                >
                    {' '}
                    <section
                        id="elite-release-control"
                        className="bg-card scroll-mt-6 rounded-2xl border p-5 sm:p-6"
                        aria-label="KMJ Elite release preflight"
                    >
                        <div className="flex flex-wrap items-start justify-between gap-4">
                            <div>
                                <div className="flex items-center gap-2">
                                    <ShieldCheck className="h-4 w-4 text-red-500" />
                                    <h2 className="font-bold">
                                        Elite-only release control
                                    </h2>
                                </div>
                                <p className="text-muted-foreground mt-2 max-w-2xl text-xs leading-5">
                                    One server: KMJ-elite. Staging, restore and
                                    production each require independently
                                    verified evidence. This read-only receipt is
                                    not a deploy authorization.
                                </p>
                            </div>
                            <StatusPill status={eliteRelease.status} />
                        </div>
                        <div className="mt-5 grid gap-3 sm:grid-cols-3">
                            {[
                                {
                                    label: '1 · Stage',
                                    value: 'Requires exact staged-origin SHA',
                                },
                                {
                                    label: '2 · Verify',
                                    value: 'Owner QA, local restore, rollback and protected SHA',
                                },
                                {
                                    label: '3 · Deploy',
                                    value: 'Fixed privileged broker not connected to this page',
                                },
                            ].map((step) => (
                                <div
                                    key={step.label}
                                    className="bg-muted/20 rounded-xl border p-4"
                                >
                                    <div className="text-xs font-black">
                                        {step.label}
                                    </div>
                                    <p className="text-muted-foreground mt-2 text-xs leading-5">
                                        {step.value}
                                    </p>
                                </div>
                            ))}
                        </div>
                        <div className="mt-4 grid gap-3 text-xs sm:grid-cols-2">
                            <div className="rounded-xl border p-3">
                                <div className="text-muted-foreground font-semibold">
                                    Trusted root preflight
                                </div>
                                <div className="mt-1 font-mono break-all">
                                    {eliteRelease.reason}
                                </div>
                            </div>
                            <div className="rounded-xl border p-3">
                                <div className="text-muted-foreground font-semibold">
                                    Current release / approved SHA
                                </div>
                                <div className="mt-1 font-mono break-all">
                                    {eliteRelease.current_release ??
                                        'Not independently observed'}
                                </div>
                                <div className="text-muted-foreground mt-1 font-mono break-all">
                                    {eliteRelease.approved_sha ??
                                        'No trusted approval receipt'}
                                </div>
                            </div>
                        </div>
                        <p className="text-muted-foreground mt-3 text-[11px]">
                            {eliteRelease.captured_at_unix
                                ? `Root snapshot: ${formatIstStamp(eliteRelease.captured_at_unix * 1000)} · `
                                : 'No fresh root receipt · '}
                            {eliteRelease.status === 'already_live_observed'
                                ? 'The approved release is already live. No further activation is needed. '
                                : 'This snapshot does not trigger deployment. '}
                            Independent disaster recovery not verified. Google
                            VPS is not a Main Platform dependency.
                        </p>
                        <button
                            type="button"
                            onClick={refresh}
                            disabled={refreshing}
                            className="hover:bg-muted mt-4 inline-flex items-center gap-2 rounded-xl border px-4 py-3 text-xs font-bold disabled:opacity-50"
                        >
                            <RefreshCw
                                className={`size-4 ${refreshing ? 'animate-spin' : ''}`}
                            />
                            Check release readiness
                        </button>
                        {intentError && (
                            <p
                                role="alert"
                                className="mt-3 text-xs text-amber-600 dark:text-amber-300"
                                data-testid="release-intent-error"
                            >
                                {intentError}
                            </p>
                        )}
                        {intentNotice && (
                            <p
                                role="status"
                                className="text-muted-foreground mt-3 text-xs"
                                data-testid="release-intent-notice"
                            >
                                {intentNotice}
                            </p>
                        )}
                        <button
                            type="button"
                            onClick={requestActivation}
                            disabled={
                                !canRequestActivation || activationRequesting
                            }
                            className="mt-4 ml-2 inline-flex items-center justify-center gap-2 rounded-xl bg-red-600 px-4 py-3 text-xs font-bold text-white transition disabled:cursor-not-allowed disabled:opacity-40"
                        >
                            <ShieldCheck
                                className="size-4"
                                aria-hidden="true"
                            />
                            {activationRequesting
                                ? 'Submitting owner request...'
                                : 'Request approved activation'}
                        </button>
                        {!canRequestActivation && (
                            <p
                                className="text-muted-foreground mt-2 text-[11px]"
                                data-testid="activation-disabled-reason"
                            >
                                Disabled: this enables only when the release
                                state is preflight_ready_only with
                                READY_APPROVED_RELEASE for the approved SHA.
                                Current state: {String(eliteRelease.status)} /{' '}
                                {String(eliteRelease.reason)}.
                            </p>
                        )}
                        <label className="mt-4 flex max-w-xl items-start gap-2 text-xs">
                            <input
                                type="checkbox"
                                checked={qaAttested}
                                onChange={(event) =>
                                    setQaAttested(event.target.checked)
                                }
                                className="mt-0.5"
                            />
                            <span>
                                I personally signed in on staging and completed
                                authenticated QA for this exact SHA.
                            </span>
                        </label>
                        <button
                            type="button"
                            onClick={requestAdmission}
                            disabled={
                                !canRequestAdmission ||
                                !qaAttested ||
                                admissionRequesting
                            }
                            className="mt-2 inline-flex items-center justify-center gap-2 rounded-xl border px-4 py-3 text-xs font-bold transition disabled:cursor-not-allowed disabled:opacity-40"
                        >
                            <ShieldCheck
                                className="size-4"
                                aria-hidden="true"
                            />
                            {admissionRequesting
                                ? 'Submitting admission request...'
                                : 'Request release admission'}
                        </button>
                        {(!canRequestAdmission || !qaAttested) && (
                            <p
                                className="text-muted-foreground mt-2 text-[11px]"
                                data-testid="admission-disabled-reason"
                            >
                                Disabled:{' '}
                                {!canRequestAdmission
                                    ? 'this enables only while the release state is blocked with BLOCKED_ACCEPTANCE_SCHEMA.'
                                    : 'tick the staging QA confirmation above first.'}
                            </p>
                        )}
                        <p className="text-muted-foreground mt-2 text-[11px]">
                            Enabled only while the fixed root preflight is
                            waiting for admission evidence. The root broker
                            independently re-verifies every receipt; this never
                            writes the admission itself and never deploys.
                        </p>
                        <p className="text-muted-foreground mt-2 text-[11px]">
                            Enabled only for a fresh exact-SHA trusted
                            preflight. Requesting never supplies backup or
                            rollback approvals, never overwrites a pending
                            request, and never proves a production switch. The
                            fixed root broker must be independently installed
                            and verify every protected gate.
                        </p>
                    </section>
                    <section className="rounded-2xl border p-4">
                        <h2 className="text-sm font-bold">
                            Prepare release (stage and approve)
                        </h2>
                        <p className="text-muted-foreground mt-1 text-xs">
                            Candidate: current main{' '}
                            <code>{prepareSha ?? 'unverified'}</code>
                            {releasePrepare.status
                                ? ' | broker report below'
                                : ' | broker status: none reported'}
                        </p>
                        {releasePrepare.status && (
                            <p
                                className="text-muted-foreground mt-2 text-xs break-all"
                                data-test="release-prepare-broker-report"
                            >
                                Reported SHA:{' '}
                                <code>
                                    {releasePrepare.status.approved_sha}
                                </code>
                                {' | '}
                                {prepareSha === null
                                    ? 'Current main unavailable — comparison unknown'
                                    : releasePrepare.status.approved_sha ===
                                        prepareSha
                                      ? 'Matches current main'
                                      : 'Different candidate — historical report'}
                                {' | '}
                                {formatIstStamp(
                                    releasePrepare.status.updated_at_unix *
                                        1000,
                                )}
                                {' | '}
                                {releasePrepare.status.state} (
                                {releasePrepare.status.detail}). Report only,
                                not proof of deployment.
                            </p>
                        )}
                        <label className="mt-3 flex max-w-xl items-start gap-2 text-xs">
                            <input
                                type="checkbox"
                                checked={backupRollbackAttested}
                                onChange={(event) =>
                                    setBackupRollbackAttested(
                                        event.target.checked,
                                    )
                                }
                                className="mt-0.5"
                            />
                            <span>
                                I attest the backup and rollback checks the
                                release helper performs are my approval for this
                                exact SHA.
                            </span>
                        </label>
                        <label className="mt-2 flex max-w-xl items-start gap-2 text-xs">
                            <input
                                type="checkbox"
                                checked={migrateAccepted}
                                onChange={(event) =>
                                    setMigrateAccepted(event.target.checked)
                                }
                                className="mt-0.5"
                            />
                            <span>
                                Run database migrations automatically once this
                                SHA is live.
                            </span>
                        </label>
                        <button
                            type="button"
                            onClick={requestPrepare}
                            disabled={
                                !canRequestPrepare ||
                                !backupRollbackAttested ||
                                !migrateAccepted ||
                                prepareRequesting
                            }
                            className="mt-3 inline-flex items-center justify-center gap-2 rounded-xl border px-4 py-3 text-xs font-bold transition disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            <ShieldCheck
                                className="size-4"
                                aria-hidden="true"
                            />
                            {prepareRequesting
                                ? 'Submitting prepare request...'
                                : 'Request release prepare'}
                        </button>
                        {(!canRequestPrepare ||
                            !backupRollbackAttested ||
                            !migrateAccepted) && (
                            <p
                                className="text-muted-foreground mt-2 text-[11px]"
                                data-testid="prepare-disabled-reason"
                            >
                                Disabled:{' '}
                                {prepareBusy
                                    ? 'a prepare is already running.'
                                    : !canRequestPrepare
                                      ? 'the main head is unknown or is already the current release.'
                                      : 'tick both confirmations above first.'}
                            </p>
                        )}
                        <p className="text-muted-foreground mt-2 text-[11px]">
                            This only queues an intent. The root broker
                            re-verifies main head, exact-head CI and the pinned
                            helper, never activates production, and a status
                            here is a report, not proof of a release.
                        </p>
                    </section>
                </div>

                <div
                    className="owner-section"
                    hidden={active !== 'owner-readiness'}
                >
                    {' '}
                    <section className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                        <MetricCard
                            icon={Activity}
                            label="CPU load estimate"
                            value={`${snapshot.cpu.load_percent_estimate.toFixed(1)}%`}
                            detail={`${snapshot.cpu.cores} cores · load ${snapshot.cpu.load_1m} / ${snapshot.cpu.load_5m} / ${snapshot.cpu.load_15m}`}
                            gauge={snapshot.cpu.load_percent_estimate}
                        />
                        <MetricCard
                            icon={MemoryStick}
                            label="RAM allocation"
                            value={`${snapshot.memory.used_percent.toFixed(1)}%`}
                            detail={`${bytes(snapshot.memory.used_bytes)} / ${bytes(snapshot.memory.total_bytes)}`}
                            gauge={snapshot.memory.used_percent}
                        />
                        <MetricCard
                            icon={HardDrive}
                            label="Disk capacity"
                            value={`${snapshot.disk.used_percent.toFixed(1)}%`}
                            detail={`${bytes(snapshot.disk.used_bytes)} used · ${bytes(snapshot.disk.free_bytes)} free`}
                            gauge={snapshot.disk.used_percent}
                        />
                        <MetricCard
                            icon={Database}
                            label="Database"
                            value={databaseHealthy ? 'Healthy' : 'Degraded'}
                            detail={`${snapshot.failed_jobs} failed queue job${snapshot.failed_jobs === 1 ? '' : 's'}`}
                        />
                    </section>
                    <section id="owner-readiness" className="scroll-mt-6">
                        <div className="mb-3 flex items-end justify-between gap-3">
                            <div>
                                <h2 className="font-black">
                                    Readiness & guardrails
                                </h2>
                                <p className="text-muted-foreground mt-1 text-xs">
                                    Evidence only. External systems are never
                                    marked healthy unless this runtime can
                                    actually observe them.
                                </p>
                            </div>
                            <StatusPill
                                status={readiness.compliance_guard.status}
                            />
                        </div>
                        <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                            <ReadinessCard
                                icon={Server}
                                label="Deployment"
                                status={readiness.deployment.status}
                                detail="Local deployed SHA plus database health. GitHub workflow state is validated by the deployment pipeline, not fabricated here."
                            >
                                <div className="text-muted-foreground mt-3 font-mono text-[10px] break-all">
                                    {readiness.deployment.deployed_sha ??
                                        'SHA unavailable'}
                                </div>
                            </ReadinessCard>
                            <ReadinessCard
                                icon={Bot}
                                label="Autonomous worker"
                                status={readiness.autonomous_worker.status}
                                detail="Execution lives in GitHub Actions. This VPS reports only gates available to its own runtime."
                            >
                                <div className="text-muted-foreground mt-3 text-[11px]">
                                    execution{' '}
                                    {readiness.autonomous_worker.execution_gate}{' '}
                                    · write{' '}
                                    {readiness.autonomous_worker.write_gate}
                                </div>
                            </ReadinessCard>
                            <ReadinessCard
                                icon={CloudCog}
                                label="Free AI router"
                                status={readiness.free_ai_router.status}
                                detail="Strict verified-zero policy remains enforced. Credential presence is shown without revealing any credential value."
                            >
                                <div className="text-muted-foreground mt-3 text-[11px]">
                                    {providers.length > 0
                                        ? `${providers.length} configured: ${providers.join(', ')}`
                                        : 'No provider credential observed by this app'}
                                </div>
                            </ReadinessCard>
                            <ReadinessCard
                                icon={ShieldEllipsis}
                                label="Compliance guard"
                                status={readiness.compliance_guard.status}
                                detail="Internal operational thresholds only. Provider legal-policy enforcement stays off until approved policy rules exist."
                            >
                                <div className="text-muted-foreground mt-3 text-[11px]">
                                    provider rules:{' '}
                                    {
                                        readiness.compliance_guard
                                            .provider_policy_enforcement
                                    }
                                </div>
                            </ReadinessCard>
                        </div>
                    </section>
                </div>

                <div
                    className="owner-section"
                    hidden={active !== 'owner-outbox'}
                    id="owner-outbox"
                >
                    {' '}
                    <section className="bg-card rounded-2xl border p-5 sm:p-6">
                        <div className="flex flex-col justify-between gap-4 md:flex-row md:items-start">
                            <div>
                                <div className="flex items-center gap-2">
                                    <RotateCw className="h-4 w-4 text-red-500" />
                                    <h2 className="font-bold">
                                        Transactional outbox
                                    </h2>
                                </div>
                                <p className="text-muted-foreground mt-1 text-xs leading-5">
                                    Pending delivery, scheduled retry and
                                    exhausted-message state from the durable
                                    event outbox.
                                </p>
                            </div>
                            <StatusPill status={outbox.status} />
                        </div>

                        <div className="mt-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                            {[
                                ['Pending', outbox.pending],
                                ['Due now', outbox.due],
                                ['Retrying', outbox.retrying],
                                ['Exhausted', outbox.exhausted],
                                ['Published', outbox.published],
                            ].map(([label, value]) => (
                                <div
                                    key={String(label)}
                                    className="rounded-xl border p-4"
                                >
                                    <div className="text-muted-foreground text-[10px] font-black tracking-wide uppercase">
                                        {label}
                                    </div>
                                    <div className="mt-2 text-2xl font-black">
                                        {value}
                                    </div>
                                </div>
                            ))}
                        </div>

                        {outbox.recent_exhausted.length > 0 ? (
                            <div className="mt-5 overflow-hidden rounded-xl border">
                                <div className="border-b px-4 py-3 text-xs font-black">
                                    Recent exhausted messages
                                </div>
                                <div className="divide-y">
                                    {outbox.recent_exhausted.map((message) => (
                                        <div
                                            key={message.id}
                                            className="grid gap-1 px-4 py-3 text-xs md:grid-cols-[1fr_1fr_auto]"
                                        >
                                            <div>
                                                <div className="font-black">
                                                    {message.event_type}
                                                </div>
                                                <div className="text-muted-foreground mt-1 font-mono text-[10px]">
                                                    {message.aggregate_type}:
                                                    {message.aggregate_id}
                                                </div>
                                            </div>
                                            <div className="text-muted-foreground">
                                                {message.last_error ??
                                                    'No failure detail recorded'}
                                            </div>
                                            <div className="font-black">
                                                {message.attempts}/
                                                {outbox.max_attempts}
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            </div>
                        ) : null}
                    </section>
                </div>

                <div
                    className="owner-section"
                    hidden={active !== 'owner-stage'}
                    id="owner-stage"
                >
                    {' '}
                    <CodeBridgeStageControl stage={codebridgeStage} />
                </div>

                <div
                    className="owner-section"
                    hidden={active !== 'owner-backup-freshness'}
                >
                    {' '}
                    <section
                        id="owner-backup-freshness"
                        className="bg-card scroll-mt-6 rounded-2xl border p-5 sm:p-6"
                    >
                        <div className="flex items-center gap-2">
                            <ArchiveRestore className="h-4 w-4 text-red-500" />
                            <h2 className="font-bold">
                                Backup freshness evidence
                            </h2>
                        </div>
                        <p className="text-muted-foreground mt-1 text-xs leading-5">
                            A marker is written only after encrypted remote
                            upload succeeds. Missing markers are shown as
                            unknown/missing, never assumed healthy. Upload
                            freshness does not prove independent offsite
                            retrieval, PostgreSQL restore, or recovered
                            application acceptance.
                        </p>
                        <div className="mt-5 grid gap-3 md:grid-cols-3">
                            {(['daily', 'weekly', 'monthly'] as const).map(
                                (tier) => {
                                    const backup = readiness.backups[tier];

                                    return (
                                        <div
                                            key={tier}
                                            className="rounded-xl border p-4"
                                        >
                                            <div className="flex items-center justify-between gap-3">
                                                <span className="text-xs font-black tracking-wide uppercase">
                                                    {tier}
                                                </span>
                                                <StatusPill
                                                    status={backup.status}
                                                />
                                            </div>
                                            <p className="text-muted-foreground mt-3 text-[11px]">
                                                {backupDetail(backup)}
                                            </p>
                                            {backup.completed_at ? (
                                                <p className="text-muted-foreground mt-1 text-[10px]">
                                                    {formatIstStamp(
                                                        backup.completed_at,
                                                    )}
                                                </p>
                                            ) : null}
                                        </div>
                                    );
                                },
                            )}
                        </div>
                    </section>
                </div>

                <div
                    className="owner-section"
                    hidden={active !== 'owner-runtime'}
                    id="owner-runtime"
                >
                    {' '}
                    <section className="grid gap-4 lg:grid-cols-[1.2fr_1fr]">
                        <div className="bg-card rounded-2xl border p-5 sm:p-6">
                            <div className="flex items-center gap-2">
                                <Server className="h-4 w-4 text-red-500" />
                                <h2 className="font-bold">Runtime evidence</h2>
                            </div>
                            <div className="mt-5 grid gap-3 text-sm sm:grid-cols-2">
                                <div className="rounded-xl border p-4">
                                    <div className="text-muted-foreground text-xs">
                                        Environment
                                    </div>
                                    <div className="mt-1 font-bold">
                                        {snapshot.environment}
                                    </div>
                                </div>
                                <div className="rounded-xl border p-4">
                                    <div className="text-muted-foreground text-xs">
                                        Server uptime
                                    </div>
                                    <div className="mt-1 font-bold">
                                        {uptime(snapshot.uptime_seconds)}
                                    </div>
                                </div>
                                <div className="rounded-xl border p-4">
                                    <div className="text-muted-foreground text-xs">
                                        PHP memory
                                    </div>
                                    <div className="mt-1 font-bold">
                                        {bytes(snapshot.php.memory_usage_bytes)}{' '}
                                        · limit {snapshot.php.memory_limit}
                                    </div>
                                </div>
                                <div className="rounded-xl border p-4">
                                    <div className="text-muted-foreground text-xs">
                                        Deployed SHA
                                    </div>
                                    <div className="mt-1 font-mono text-xs font-bold break-all">
                                        {snapshot.deployed_sha ?? 'Unavailable'}
                                    </div>
                                </div>
                            </div>
                            <div className="text-muted-foreground mt-4 text-[11px]">
                                Snapshot {formatIstStamp(snapshot.captured_at)}{' '}
                                · auto-refresh every 15 seconds
                            </div>
                        </div>

                        <div className="bg-card rounded-2xl border p-5 sm:p-6">
                            <div className="flex items-center gap-2">
                                <RotateCw className="h-4 w-4 text-red-500" />
                                <h2 className="font-bold">
                                    Safe recovery actions
                                </h2>
                            </div>
                            <p className="text-muted-foreground mt-2 text-xs leading-5">
                                Only allow-listed, reversible or low-risk
                                actions belong here. Every action is audited.
                            </p>
                            <button
                                type="button"
                                onClick={restartQueue}
                                disabled={restarting}
                                className="mt-5 inline-flex w-full items-center justify-center gap-2 rounded-xl bg-red-600 px-4 py-3 text-sm font-bold text-white transition hover:bg-red-500 disabled:opacity-50"
                            >
                                <RotateCw
                                    className={`h-4 w-4 ${restarting ? 'animate-spin' : ''}`}
                                />
                                Restart queue workers
                            </button>
                            <div className="mt-3 flex items-start gap-2 rounded-xl border border-amber-500/15 bg-amber-500/5 p-3 text-xs text-amber-700 dark:text-amber-300">
                                <TriangleAlert className="mt-0.5 h-4 w-4 shrink-0" />
                                Production deploy, DNS, billing, destructive DB
                                and raw shell remain owner-approved outside this
                                console.
                            </div>
                        </div>
                    </section>
                </div>

                <div
                    className="owner-section"
                    hidden={active !== 'owner-guardrail-signals'}
                >
                    {' '}
                    <section
                        id="owner-guardrail-signals"
                        className="bg-card scroll-mt-6 rounded-2xl border p-5 sm:p-6"
                    >
                        <h2 className="font-bold">
                            Operational guardrail signals
                        </h2>
                        <p className="text-muted-foreground mt-1 text-xs">
                            These are KMJ internal warning thresholds, not
                            claims about a hosting provider&apos;s legal or
                            contractual limits.
                        </p>
                        <div className="mt-5 grid gap-2 lg:grid-cols-2">
                            {readiness.compliance_guard.signals.map(
                                (signal) => (
                                    <div
                                        key={signal.code}
                                        className="flex items-center justify-between gap-4 rounded-xl border px-4 py-3"
                                    >
                                        <div>
                                            <div className="text-xs font-bold">
                                                {signal.code}
                                            </div>
                                            <div className="text-muted-foreground mt-1 text-[10px]">
                                                value{' '}
                                                {signal.value === null
                                                    ? 'unavailable'
                                                    : `${signal.value} ${signal.unit}`}
                                            </div>
                                        </div>
                                        <StatusPill status={signal.status} />
                                    </div>
                                ),
                            )}
                        </div>
                    </section>
                </div>

                <div
                    className="owner-section"
                    hidden={active !== 'owner-action-audit'}
                >
                    {' '}
                    <section
                        id="owner-action-audit"
                        className="bg-card scroll-mt-6 rounded-2xl border p-5 sm:p-6"
                    >
                        <h2 className="font-bold">Operator action audit</h2>
                        <p className="text-muted-foreground mt-1 text-xs">
                            Latest privileged actions recorded by the control
                            plane.
                        </p>
                        {recentActions.length === 0 ? (
                            <div className="text-muted-foreground mt-5 rounded-xl border border-dashed p-8 text-center text-sm">
                                No operator actions recorded yet.
                            </div>
                        ) : (
                            <div className="mt-5 divide-y overflow-hidden rounded-xl border">
                                {recentActions.map((event) => (
                                    <div
                                        key={event.id}
                                        className="grid gap-2 px-4 py-3 text-xs sm:grid-cols-[1fr_auto_auto] sm:items-center"
                                    >
                                        <div className="font-semibold">
                                            {event.action}
                                        </div>
                                        <div
                                            className={
                                                event.outcome === 'success'
                                                    ? 'font-bold text-emerald-600 dark:text-emerald-400'
                                                    : 'font-bold text-red-500'
                                            }
                                        >
                                            {event.outcome}
                                        </div>
                                        <div className="text-muted-foreground">
                                            {event.created_at
                                                ? formatIstStamp(
                                                      event.created_at,
                                                  )
                                                : 'Unknown time'}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </section>
                </div>
            </div>
        </>
    );
}
