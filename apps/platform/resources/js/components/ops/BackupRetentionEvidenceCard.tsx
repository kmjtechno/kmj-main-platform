export type BackupFreshness = 'fresh' | 'stale' | 'missing';

export interface BackupRetentionSnapshot {
    pgdmpCount: number;
    vaultPairCount: number;
    orphanCount: number;
    latestStamp: string | null;
    freshness: BackupFreshness;
}

export interface BackupRetentionEvidenceCardProps {
    snapshot: BackupRetentionSnapshot;
    onVerifyBackup?: () => void;
    className?: string;
}

export function isBackupRetentionHealthy(
    snapshot: BackupRetentionSnapshot,
): boolean {
    return (
        snapshot.freshness === 'fresh' &&
        snapshot.orphanCount === 0 &&
        snapshot.pgdmpCount > 0 &&
        snapshot.vaultPairCount > 0
    );
}

function freshnessTone(freshness: BackupFreshness): string {
    if (freshness === 'fresh') {
        return 'bg-emerald-100 text-emerald-800 border-emerald-200';
    }
    if (freshness === 'stale') {
        return 'bg-amber-100 text-amber-800 border-amber-200';
    }
    return 'bg-rose-100 text-rose-800 border-rose-200';
}

export function BackupRetentionEvidenceCard({
    snapshot,
    onVerifyBackup,
    className = '',
}: BackupRetentionEvidenceCardProps) {
    const healthy = isBackupRetentionHealthy(snapshot);

    return (
        <section
            aria-label="Backup retention evidence"
            className={`rounded-xl border border-slate-200 bg-white p-4 ${className}`.trim()}
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h3 className="text-sm font-semibold text-slate-900">
                        Backup Retention Evidence
                    </h3>
                    <p className="text-xs text-slate-500">
                        Latest: {snapshot.latestStamp ?? 'NONE'}
                    </p>
                </div>
                {onVerifyBackup ? (
                    <button
                        type="button"
                        onClick={onVerifyBackup}
                        className="rounded-md border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50"
                    >
                        Verify Backup
                    </button>
                ) : null}
            </div>

            {!healthy ? (
                <p
                    role="alert"
                    className="mt-3 rounded-lg bg-rose-50 px-3 py-2 text-xs font-medium text-rose-800"
                >
                    BACKUP_EVIDENCE_STALE
                </p>
            ) : null}

            <dl className="mt-3 grid grid-cols-3 gap-2 text-xs">
                <div className="rounded-lg bg-slate-50 p-2">
                    <dt className="text-slate-500">PGDMP</dt>
                    <dd className="font-semibold text-slate-900">
                        {snapshot.pgdmpCount}
                    </dd>
                </div>
                <div className="rounded-lg bg-slate-50 p-2">
                    <dt className="text-slate-500">Vault Pairs</dt>
                    <dd className="font-semibold text-slate-900">
                        {snapshot.vaultPairCount}
                    </dd>
                </div>
                <div className="rounded-lg bg-slate-50 p-2">
                    <dt className="text-slate-500">Orphans</dt>
                    <dd className="font-semibold text-slate-900">
                        {snapshot.orphanCount}
                    </dd>
                </div>
            </dl>

            <div className="mt-3 flex items-center justify-between text-xs">
                <span className="text-slate-500">Status</span>
                <span
                    className={`rounded border px-2 py-0.5 font-medium ${freshnessTone(snapshot.freshness)}`}
                >
                    {snapshot.freshness}
                </span>
            </div>
        </section>
    );
}
