export type UpgradeGateState = 'ready' | 'rehearsal' | 'blocked';

export interface PostgresUpgradeSnapshot {
    currentVersion: string;
    targetVersion: string;
    backupVerified: boolean;
    state: UpgradeGateState;
}

export interface PostgresUpgradeReadinessCardProps {
    snapshot: PostgresUpgradeSnapshot;
    onRunRehearsal?: () => void;
    className?: string;
}

export function isPostgresUpgradeReady(
    snapshot: PostgresUpgradeSnapshot,
): boolean {
    return snapshot.backupVerified && snapshot.state === 'ready';
}

function upgradeTone(state: UpgradeGateState): string {
    if (state === 'ready') {
        return 'bg-emerald-100 text-emerald-800 border-emerald-200';
    }
    if (state === 'rehearsal') {
        return 'bg-amber-100 text-amber-800 border-amber-200';
    }
    return 'bg-rose-100 text-rose-800 border-rose-200';
}

export function PostgresUpgradeReadinessCard({
    snapshot,
    onRunRehearsal,
    className = '',
}: PostgresUpgradeReadinessCardProps) {
    const ready = isPostgresUpgradeReady(snapshot);

    return (
        <section
            aria-label="PostgreSQL upgrade readiness"
            className={`rounded-xl border border-slate-200 bg-white p-4 ${className}`.trim()}
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h3 className="text-sm font-semibold text-slate-900">
                        PostgreSQL Upgrade Gate
                    </h3>
                    <p className="font-mono text-xs text-slate-500">
                        {snapshot.currentVersion} to {snapshot.targetVersion}
                    </p>
                </div>
                {onRunRehearsal ? (
                    <button
                        type="button"
                        onClick={onRunRehearsal}
                        className="rounded-md border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50"
                    >
                        Run Rehearsal
                    </button>
                ) : null}
            </div>

            {!ready ? (
                <p
                    role="alert"
                    className="mt-3 rounded-lg bg-rose-50 px-3 py-2 text-xs font-medium text-rose-800"
                >
                    PG_UPGRADE_BACKUP_UNVERIFIED
                </p>
            ) : null}

            <div className="mt-3 flex items-center justify-between text-xs">
                <span className="text-slate-600">
                    Backup: {snapshot.backupVerified ? 'Verified' : 'Pending'}
                </span>
                <span
                    className={`rounded border px-2 py-0.5 font-medium ${upgradeTone(snapshot.state)}`}
                >
                    {snapshot.state}
                </span>
            </div>
        </section>
    );
}
