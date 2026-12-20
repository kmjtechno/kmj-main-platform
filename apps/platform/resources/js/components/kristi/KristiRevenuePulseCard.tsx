import {
    calculateNetRevenueInr,
    formatInrAmount,
    listRevenueBlockers,
    type KristiRevenueSnapshot,
} from '@/lib/kristi-revenue-pulse';

interface KristiRevenuePulseCardProps {
    snapshot: KristiRevenueSnapshot;
}

export function KristiRevenuePulseCard({
    snapshot,
}: KristiRevenuePulseCardProps) {
    const netInr = calculateNetRevenueInr(snapshot);
    const blockers = listRevenueBlockers(snapshot);

    return (
        <section
            aria-label="Kristi Revenue Pulse"
            className="rounded-xl border border-slate-800 bg-slate-950/90 p-4 text-slate-100"
        >
            <div className="flex items-center justify-between gap-2">
                <div>
                    <h2 className="text-base font-semibold tracking-tight">
                        Revenue &amp; Checkout Pulse
                    </h2>
                    <p className="text-xs text-slate-400">
                        Live INR net revenue and gateway readiness on mobile
                    </p>
                </div>
                <span className="rounded-full border border-emerald-500/40 bg-emerald-500/10 px-2.5 py-0.5 text-xs font-medium text-emerald-200">
                    {formatInrAmount(netInr)}
                </span>
            </div>

            <div className="mt-3 grid grid-cols-2 gap-2">
                <div className="rounded-lg border border-slate-800 bg-slate-900/70 p-2.5">
                    <p className="text-[11px] text-slate-400">Active Plans</p>
                    <p className="mt-0.5 text-sm font-semibold text-slate-100">
                        {snapshot.activePaidPlansCount}
                    </p>
                </div>
                <div className="rounded-lg border border-slate-800 bg-slate-900/70 p-2.5">
                    <p className="text-[11px] text-slate-400">
                        Ready Fulfillment
                    </p>
                    <p className="mt-0.5 text-sm font-semibold text-slate-100">
                        {snapshot.pendingFulfillmentCount}
                    </p>
                </div>
            </div>

            <div className="mt-3 flex flex-wrap gap-2">
                {snapshot.gateways.map((gateway) => (
                    <span
                        key={gateway.provider}
                        className="rounded border border-slate-700 bg-slate-900 px-2 py-0.5 font-mono text-[11px] text-slate-300"
                    >
                        {gateway.provider}: {gateway.mode}
                        {gateway.webhookVerified ? ' (webhook ok)' : ''}
                    </span>
                ))}
            </div>

            {blockers.length > 0 ? (
                <ul className="mt-3 space-y-1 rounded-lg border border-amber-500/30 bg-amber-500/10 p-2.5 text-xs text-amber-200">
                    {blockers.map((blocker) => (
                        <li key={blocker}>{blocker}</li>
                    ))}
                </ul>
            ) : (
                <p className="mt-3 rounded-lg border border-emerald-500/30 bg-emerald-500/10 p-2.5 text-xs text-emerald-200">
                    Live checkout and webhook pipeline ready for revenue.
                </p>
            )}
        </section>
    );
}
