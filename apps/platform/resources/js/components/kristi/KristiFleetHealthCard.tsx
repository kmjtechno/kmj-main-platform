import {
    formatReleaseLabel,
    summarizeFleetHealth,
    type FleetProjectHealthState,
    type KristiFleetHealthSnapshot,
} from '@/lib/kristi-fleet-health';

type KristiFleetHealthCardProps = {
    snapshot: KristiFleetHealthSnapshot;
    onRefresh?: () => void;
    refreshing?: boolean;
};

const stateBadgeStyles: Record<FleetProjectHealthState, string> = {
    ready: 'border-emerald-500/40 bg-emerald-500/15 text-emerald-200',
    degraded: 'border-amber-500/40 bg-amber-500/15 text-amber-200',
    offline: 'border-rose-500/40 bg-rose-500/15 text-rose-200',
    unknown: 'border-slate-500/40 bg-slate-500/15 text-slate-300',
};

export function KristiFleetHealthCard({
    snapshot,
    onRefresh,
    refreshing = false,
}: KristiFleetHealthCardProps) {
    const summary = summarizeFleetHealth(snapshot);

    return (
        <section
            aria-label="Kristi fleet and release health"
            className="rounded-2xl border border-slate-800 bg-slate-950/90 p-4 text-slate-100 shadow-lg"
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <p className="text-xs font-semibold tracking-wider text-cyan-300 uppercase">
                        Mission Control Fleet
                    </p>
                    <h2 className="text-base font-semibold text-white">
                        {summary.readyCount}/{summary.totalProjects} Projects
                        Ready
                    </h2>
                </div>
                {onRefresh ? (
                    <button
                        type="button"
                        disabled={refreshing}
                        onClick={onRefresh}
                        className="rounded-lg border border-slate-700 bg-slate-900 px-3 py-1.5 text-xs font-medium text-slate-200 hover:border-cyan-400 disabled:opacity-50"
                    >
                        {refreshing ? 'Refreshing...' : 'Refresh'}
                    </button>
                ) : null}
            </div>

            <div className="mt-3 grid grid-cols-3 gap-2 text-center">
                <div className="rounded-xl border border-slate-800 bg-slate-900/70 p-2.5">
                    <p className="text-[11px] text-slate-400">Queued</p>
                    <p className="text-sm font-semibold text-white">
                        {summary.totalQueued}
                    </p>
                </div>
                <div className="rounded-xl border border-slate-800 bg-slate-900/70 p-2.5">
                    <p className="text-[11px] text-slate-400">Slots</p>
                    <p className="text-sm font-semibold text-cyan-300">
                        {summary.totalSlots}
                    </p>
                </div>
                <div className="rounded-xl border border-slate-800 bg-slate-900/70 p-2.5">
                    <p className="text-[11px] text-slate-400">Attention</p>
                    <p className="text-sm font-semibold text-amber-300">
                        {summary.attentionCount}
                    </p>
                </div>
            </div>

            {snapshot.releases.length > 0 ? (
                <div className="mt-3 space-y-1.5">
                    {snapshot.releases.map((release) => (
                        <div
                            key={release.environment}
                            className="flex items-center justify-between rounded-xl border border-slate-800/80 bg-slate-900/50 px-3 py-2 text-xs"
                        >
                            <span className="font-medium text-slate-300 capitalize">
                                {release.environment}
                            </span>
                            <span className="font-mono text-slate-100">
                                {formatReleaseLabel(release)}
                            </span>
                        </div>
                    ))}
                </div>
            ) : null}

            <div className="mt-3 space-y-1.5">
                {snapshot.projects.length === 0 ? (
                    <p className="rounded-xl border border-slate-800 bg-slate-900/50 p-3 text-xs text-slate-400">
                        No verified fleet project snapshots loaded yet.
                    </p>
                ) : (
                    snapshot.projects.map((row) => (
                        <div
                            key={`${row.device}:${row.project}`}
                            className="flex items-center justify-between gap-2 rounded-xl border border-slate-800/80 bg-slate-900/50 px-3 py-2"
                        >
                            <div className="min-w-0">
                                <p className="truncate text-xs font-semibold text-white">
                                    {row.project}
                                </p>
                                <p className="truncate text-[11px] text-slate-400">
                                    {row.device} · {row.queued} queued ·{' '}
                                    {row.availableSlots} slots
                                </p>
                            </div>
                            <span
                                className={`shrink-0 rounded-full border px-2 py-0.5 text-[10px] font-semibold uppercase ${stateBadgeStyles[row.state]}`}
                            >
                                {row.state}
                            </span>
                        </div>
                    ))
                )}
            </div>
        </section>
    );
}
