export type MailTransportState = 'healthy' | 'degraded' | 'offline';

export interface MailQueueHealthSnapshot {
    engine: string;
    activeCount: number;
    deferredCount: number;
    state: MailTransportState;
    checkedAt: string | null;
}

export interface MailQueueHealthCardProps {
    snapshot: MailQueueHealthSnapshot;
    onInspectQueue?: () => void;
    className?: string;
}

export function isMailTransportHealthy(
    snapshot: MailQueueHealthSnapshot,
): boolean {
    return snapshot.state === 'healthy' && snapshot.deferredCount === 0;
}

function transportTone(state: MailTransportState): string {
    if (state === 'healthy') {
        return 'bg-emerald-100 text-emerald-800 border-emerald-200';
    }
    if (state === 'degraded') {
        return 'bg-amber-100 text-amber-800 border-amber-200';
    }
    return 'bg-rose-100 text-rose-800 border-rose-200';
}

export function MailQueueHealthCard({
    snapshot,
    onInspectQueue,
    className = '',
}: MailQueueHealthCardProps) {
    const healthy = isMailTransportHealthy(snapshot);

    return (
        <section
            aria-label="Mail queue health"
            className={`rounded-xl border border-slate-200 bg-white p-4 ${className}`.trim()}
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h3 className="text-sm font-semibold text-slate-900">
                        {snapshot.engine} Queue Health
                    </h3>
                    <p className="text-xs text-slate-500">
                        Checked: {snapshot.checkedAt ?? 'UNVERIFIED'}
                    </p>
                </div>
                {onInspectQueue ? (
                    <button
                        type="button"
                        onClick={onInspectQueue}
                        className="rounded-md border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50"
                    >
                        Inspect Queue
                    </button>
                ) : null}
            </div>

            {!healthy ? (
                <p
                    role="alert"
                    className="mt-3 rounded-lg bg-rose-50 px-3 py-2 text-xs font-medium text-rose-800"
                >
                    MAIL_TRANSPORT_DEGRADED
                </p>
            ) : null}

            <div className="mt-3 flex items-center justify-between text-xs">
                <span className="text-slate-600">
                    Active {snapshot.activeCount} / Deferred{' '}
                    {snapshot.deferredCount}
                </span>
                <span
                    className={`rounded border px-2 py-0.5 font-medium ${transportTone(snapshot.state)}`}
                >
                    {snapshot.state}
                </span>
            </div>
        </section>
    );
}
