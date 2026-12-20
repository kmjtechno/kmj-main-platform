export type RollbackReadinessState = 'verified' | 'stale' | 'missing';

export interface ReleaseRollbackSnapshot {
    previousRelease: string | null;
    backupWitnessed: boolean;
    state: RollbackReadinessState;
}

export interface ReleaseRollbackReadinessCardProps {
    snapshot: ReleaseRollbackSnapshot;
    onVerifyTarget?: () => void;
    className?: string;
}

export function isRollbackTargetVerified(
    snapshot: ReleaseRollbackSnapshot,
): boolean {
    return (
        snapshot.previousRelease !== null &&
        snapshot.backupWitnessed &&
        snapshot.state === 'verified'
    );
}

function rollbackTone(state: RollbackReadinessState): string {
    if (state === 'verified') {
        return 'bg-emerald-100 text-emerald-800 border-emerald-200';
    }
    if (state === 'stale') {
        return 'bg-amber-100 text-amber-800 border-amber-200';
    }
    return 'bg-rose-100 text-rose-800 border-rose-200';
}

export function ReleaseRollbackReadinessCard({
    snapshot,
    onVerifyTarget,
    className = '',
}: ReleaseRollbackReadinessCardProps) {
    const verified = isRollbackTargetVerified(snapshot);

    return (
        <section
            aria-label="Release rollback readiness"
            className={`rounded-xl border border-slate-200 bg-white p-4 ${className}`.trim()}
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h3 className="text-sm font-semibold text-slate-900">
                        Rollback Target Readiness
                    </h3>
                    <p className="font-mono text-xs text-slate-500">
                        {snapshot.previousRelease ?? 'NO_ROLLBACK_TARGET'}
                    </p>
                </div>
                {onVerifyTarget ? (
                    <button
                        type="button"
                        onClick={onVerifyTarget}
                        className="rounded-md border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50"
                    >
                        Verify Target
                    </button>
                ) : null}
            </div>

            {!verified ? (
                <p
                    role="alert"
                    className="mt-3 rounded-lg bg-rose-50 px-3 py-2 text-xs font-medium text-rose-800"
                >
                    ROLLBACK_TARGET_UNVERIFIED
                </p>
            ) : null}

            <div className="mt-3 flex items-center justify-between text-xs">
                <span className="text-slate-600">
                    Witness: {snapshot.backupWitnessed ? 'Verified' : 'Missing'}
                </span>
                <span
                    className={`rounded border px-2 py-0.5 font-medium ${rollbackTone(snapshot.state)}`}
                >
                    {snapshot.state}
                </span>
            </div>
        </section>
    );
}
