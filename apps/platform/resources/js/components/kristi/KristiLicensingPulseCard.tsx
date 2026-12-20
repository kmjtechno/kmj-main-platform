import {
    summarizeLicensingPulse,
    type KristiLicensingSnapshot,
} from '@/lib/kristi-licensing-pulse';

type KristiLicensingPulseCardProps = {
    snapshot: KristiLicensingSnapshot;
};

export function KristiLicensingPulseCard({
    snapshot,
}: KristiLicensingPulseCardProps) {
    const summary = summarizeLicensingPulse(snapshot);

    return (
        <section
            aria-label="Kristi mobile licensing hub pulse"
            className="rounded-2xl border border-slate-800 bg-slate-950/90 p-4 text-slate-100 shadow-lg"
        >
            <div className="flex items-center justify-between gap-2">
                <div>
                    <p className="text-xs font-semibold tracking-wider text-cyan-300 uppercase">
                        Licensing Hub
                    </p>
                    <h2 className="text-base font-semibold text-white">
                        KSLP Entitlement Pulse
                    </h2>
                </div>
                <span className="rounded-full border border-slate-700 bg-slate-900 px-2.5 py-0.5 text-[11px] font-medium text-slate-300">
                    {summary.readySigners}/{snapshot.products.length} signers
                </span>
            </div>

            <div className="mt-3 grid grid-cols-3 gap-2 text-center">
                <div className="rounded-xl border border-slate-800 bg-slate-900/70 p-2.5">
                    <p className="text-[11px] text-slate-400">Licenses</p>
                    <p className="text-sm font-semibold text-white">
                        {summary.totalLicenses}
                    </p>
                </div>
                <div className="rounded-xl border border-slate-800 bg-slate-900/70 p-2.5">
                    <p className="text-[11px] text-slate-400">Devices</p>
                    <p className="text-sm font-semibold text-cyan-300">
                        {summary.totalDevices}
                    </p>
                </div>
                <div className="rounded-xl border border-slate-800 bg-slate-900/70 p-2.5">
                    <p className="text-[11px] text-slate-400">Expiring</p>
                    <p className="text-sm font-semibold text-amber-300">
                        {summary.totalExpiringSoon}
                    </p>
                </div>
            </div>

            <div className="mt-3 space-y-1.5">
                {snapshot.products.length === 0 ? (
                    <p className="rounded-xl border border-slate-800 bg-slate-900/50 p-3 text-xs text-slate-400">
                        No verified licensing summaries loaded yet.
                    </p>
                ) : (
                    snapshot.products.map((product) => (
                        <div
                            key={product.slug}
                            className="flex items-center justify-between gap-2 rounded-xl border border-slate-800/80 bg-slate-900/50 px-3 py-2"
                        >
                            <div className="min-w-0">
                                <p className="truncate text-xs font-semibold text-white">
                                    {product.name}
                                </p>
                                <p className="truncate text-[11px] text-slate-400">
                                    {product.activeLicenses} active ·{' '}
                                    {product.activeDevices} devices
                                </p>
                            </div>
                            <span
                                className={`shrink-0 rounded-full border px-2 py-0.5 text-[10px] font-semibold uppercase ${
                                    product.signerReady
                                        ? 'border-emerald-500/40 bg-emerald-500/15 text-emerald-200'
                                        : 'border-amber-500/40 bg-amber-500/15 text-amber-200'
                                }`}
                            >
                                {product.signerReady ? 'Signed' : 'Pending'}
                            </span>
                        </div>
                    ))
                )}
            </div>
        </section>
    );
}
