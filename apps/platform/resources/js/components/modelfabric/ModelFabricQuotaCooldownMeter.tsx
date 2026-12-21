export interface FreeQuotaSlot {
    providerKey: string;
    usedRequests: number;
    limitRequests: number;
    cooldownSeconds: number;
}

export interface ModelFabricQuotaCooldownMeterProps {
    slots: FreeQuotaSlot[];
    onRefreshQuota?: () => void;
}

export function hasActiveFreeQuota(slots: FreeQuotaSlot[]): boolean {
    return slots.some(
        (slot) =>
            slot.cooldownSeconds === 0 &&
            slot.usedRequests < slot.limitRequests,
    );
}

export function ModelFabricQuotaCooldownMeter({
    slots,
    onRefreshQuota,
}: ModelFabricQuotaCooldownMeterProps) {
    const quotaReady = hasActiveFreeQuota(slots);

    return (
        <section
            aria-label="ModelFabric Free Quota Cooldown Meter"
            className="space-y-5 rounded-2xl border border-slate-800 bg-slate-950/90 p-6 text-slate-100"
            role="region"
        >
            <header className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-800 pb-4">
                <div>
                    <p className="text-xs font-semibold tracking-wider text-teal-400 uppercase">
                        NO_PAID_FALLBACK
                    </p>
                    <h2 className="text-lg font-semibold text-white">
                        Free Quota & Cooldown Meter
                    </h2>
                </div>
                <span
                    aria-live="polite"
                    className="rounded-full border border-slate-700 bg-slate-900 px-3 py-1 text-xs font-medium text-slate-200"
                >
                    {quotaReady ? 'FREE_QUOTA_READY' : 'COOLDOWN_ACTIVE'}
                </span>
            </header>

            <ul className="space-y-3">
                {slots.map((slot) => (
                    <li
                        className="rounded-xl border border-slate-800 bg-slate-900/70 p-4"
                        key={slot.providerKey}
                    >
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <p className="text-sm font-semibold text-white">
                                {slot.providerKey}
                            </p>
                            <span className="text-xs text-slate-300">
                                {slot.usedRequests}/{slot.limitRequests} ·{' '}
                                {slot.cooldownSeconds}s
                            </span>
                        </div>
                    </li>
                ))}
            </ul>

            {onRefreshQuota && (
                <button
                    className="min-h-11 rounded-xl border border-teal-400/50 bg-teal-500/15 px-4 py-2 text-xs font-medium text-teal-100 transition hover:bg-teal-500/25 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-teal-400"
                    onClick={onRefreshQuota}
                    type="button"
                >
                    Refresh Quota
                </button>
            )}
        </section>
    );
}
