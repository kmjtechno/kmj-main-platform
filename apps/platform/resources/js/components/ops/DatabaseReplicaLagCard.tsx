export type ReplicaHealthState = 'in-sync' | 'lagging' | 'disconnected';

export interface DatabaseReplicaSnapshot {
    replicaName: string;
    lagMs: number;
    maxLagMs: number;
    state: ReplicaHealthState;
}

export interface DatabaseReplicaLagCardProps {
    snapshot: DatabaseReplicaSnapshot;
    onCheckReplication?: () => void;
    className?: string;
}

export function isReplicaLagExceeded(
    snapshot: DatabaseReplicaSnapshot,
): boolean {
    return snapshot.state !== 'in-sync' || snapshot.lagMs > snapshot.maxLagMs;
}

function replicaTone(state: ReplicaHealthState): string {
    if (state === 'in-sync') {
        return 'bg-emerald-100 text-emerald-800 border-emerald-200';
    }
    if (state === 'lagging') {
        return 'bg-amber-100 text-amber-800 border-amber-200';
    }
    return 'bg-rose-100 text-rose-800 border-rose-200';
}

export function DatabaseReplicaLagCard({
    snapshot,
    onCheckReplication,
    className = '',
}: DatabaseReplicaLagCardProps) {
    const exceeded = isReplicaLagExceeded(snapshot);

    return (
        <section
            aria-label="Database replica lag"
            className={`rounded-xl border border-slate-200 bg-white p-4 ${className}`.trim()}
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h3 className="text-sm font-semibold text-slate-900">
                        Database Replica Lag
                    </h3>
                    <p className="font-mono text-xs text-slate-500">
                        {snapshot.replicaName}
                    </p>
                </div>
                {onCheckReplication ? (
                    <button
                        type="button"
                        onClick={onCheckReplication}
                        className="rounded-md border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50"
                    >
                        Check Replication
                    </button>
                ) : null}
            </div>

            {exceeded ? (
                <p
                    role="alert"
                    className="mt-3 rounded-lg bg-rose-50 px-3 py-2 text-xs font-medium text-rose-800"
                >
                    REPLICA_LAG_THRESHOLD_EXCEEDED
                </p>
            ) : null}

            <div className="mt-3 flex items-center justify-between text-xs">
                <span className="text-slate-600">
                    {snapshot.lagMs} ms (max {snapshot.maxLagMs} ms)
                </span>
                <span
                    className={`rounded border px-2 py-0.5 font-medium ${replicaTone(snapshot.state)}`}
                >
                    {snapshot.state}
                </span>
            </div>
        </section>
    );
}
