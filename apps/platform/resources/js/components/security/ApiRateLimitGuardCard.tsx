export type RateLimitState = 'healthy' | 'elevated' | 'throttled';

export interface ApiRateLimitSnapshot {
    tenantSlug: string;
    currentRps: number;
    limitRps: number;
    state: RateLimitState;
}

export interface ApiRateLimitGuardCardProps {
    snapshot: ApiRateLimitSnapshot;
    onInspectBurst?: () => void;
    className?: string;
}

export function isRateLimitThrottled(snapshot: ApiRateLimitSnapshot): boolean {
    return (
        snapshot.state === 'throttled' ||
        snapshot.currentRps >= snapshot.limitRps
    );
}

function limitTone(state: RateLimitState): string {
    if (state === 'healthy') {
        return 'bg-emerald-100 text-emerald-800 border-emerald-200';
    }
    if (state === 'elevated') {
        return 'bg-amber-100 text-amber-800 border-amber-200';
    }
    return 'bg-rose-100 text-rose-800 border-rose-200';
}

export function ApiRateLimitGuardCard({
    snapshot,
    onInspectBurst,
    className = '',
}: ApiRateLimitGuardCardProps) {
    const throttled = isRateLimitThrottled(snapshot);

    return (
        <section
            aria-label="API rate limit guard"
            className={`rounded-xl border border-slate-200 bg-white p-4 ${className}`.trim()}
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h3 className="text-sm font-semibold text-slate-900">
                        API Rate Limit Guard
                    </h3>
                    <p className="font-mono text-xs text-slate-500">
                        {snapshot.tenantSlug}
                    </p>
                </div>
                {onInspectBurst ? (
                    <button
                        type="button"
                        onClick={onInspectBurst}
                        className="rounded-md border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50"
                    >
                        Inspect Burst
                    </button>
                ) : null}
            </div>

            {throttled ? (
                <p
                    role="alert"
                    className="mt-3 rounded-lg bg-rose-50 px-3 py-2 text-xs font-medium text-rose-800"
                >
                    RATE_LIMIT_THROTTLE_ACTIVE
                </p>
            ) : null}

            <div className="mt-3 flex items-center justify-between text-xs">
                <span className="text-slate-600">
                    {snapshot.currentRps} / {snapshot.limitRps} req/s
                </span>
                <span
                    className={`rounded border px-2 py-0.5 font-medium ${limitTone(snapshot.state)}`}
                >
                    {snapshot.state}
                </span>
            </div>
        </section>
    );
}
