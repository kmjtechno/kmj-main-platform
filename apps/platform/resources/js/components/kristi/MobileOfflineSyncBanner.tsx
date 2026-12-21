export type MobileSyncState = 'synced' | 'pending' | 'offline';

export interface MobileOfflineSyncSnapshot {
    pendingCount: number;
    lastSyncedAt: string | null;
    state: MobileSyncState;
}

export interface MobileOfflineSyncBannerProps {
    snapshot: MobileOfflineSyncSnapshot;
    onSyncNow?: () => void;
    className?: string;
}

export function hasPendingOfflineQueue(
    snapshot: MobileOfflineSyncSnapshot,
): boolean {
    return snapshot.pendingCount > 0 || snapshot.state !== 'synced';
}

function syncTone(state: MobileSyncState): string {
    if (state === 'synced') {
        return 'bg-emerald-100 text-emerald-800 border-emerald-200';
    }
    if (state === 'pending') {
        return 'bg-amber-100 text-amber-800 border-amber-200';
    }
    return 'bg-rose-100 text-rose-800 border-rose-200';
}

export function MobileOfflineSyncBanner({
    snapshot,
    onSyncNow,
    className = '',
}: MobileOfflineSyncBannerProps) {
    const pending = hasPendingOfflineQueue(snapshot);

    return (
        <section
            aria-label="Mobile offline sync"
            className={`rounded-xl border border-slate-200 bg-white p-4 ${className}`.trim()}
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h3 className="text-sm font-semibold text-slate-900">
                        Mobile Sync Status
                    </h3>
                    <p className="text-xs text-slate-500">
                        Last sync: {snapshot.lastSyncedAt ?? 'NEVER'}
                    </p>
                </div>
                {onSyncNow ? (
                    <button
                        type="button"
                        onClick={onSyncNow}
                        className="rounded-md border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50"
                    >
                        Sync Now
                    </button>
                ) : null}
            </div>

            {pending ? (
                <p
                    role="alert"
                    className="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-xs font-medium text-amber-800"
                >
                    OFFLINE_QUEUE_PENDING
                </p>
            ) : null}

            <div className="mt-3 flex items-center justify-between text-xs">
                <span className="text-slate-600">
                    Queued actions: {snapshot.pendingCount}
                </span>
                <span
                    className={`rounded border px-2 py-0.5 font-medium ${syncTone(snapshot.state)}`}
                >
                    {snapshot.state}
                </span>
            </div>
        </section>
    );
}
