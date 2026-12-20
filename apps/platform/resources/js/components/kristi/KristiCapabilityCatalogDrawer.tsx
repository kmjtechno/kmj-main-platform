type CapabilityRiskTier = 'A' | 'B' | 'C' | 'D';

export interface KristiCapabilityEntry {
    capabilityKey: string;
    label: string;
    riskTier: CapabilityRiskTier;
    ownerPasskeyRequired: boolean;
    zeroCostEligible: boolean;
    enabled: boolean;
}

export interface KristiCapabilityCatalogDrawerProps {
    entries: KristiCapabilityEntry[];
    onSelectCapability?: (capabilityKey: string) => void;
}

export function countPasskeyGatedCapabilities(
    entries: KristiCapabilityEntry[],
): number {
    return entries.filter((item) => item.ownerPasskeyRequired).length;
}

export function KristiCapabilityCatalogDrawer({
    entries,
    onSelectCapability,
}: KristiCapabilityCatalogDrawerProps) {
    const gatedCount = countPasskeyGatedCapabilities(entries);

    return (
        <section
            aria-label="Kristi Capability Catalog Drawer"
            className="space-y-5 rounded-2xl border border-slate-800 bg-slate-950/90 p-6 text-slate-100"
            role="region"
        >
            <header className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-800 pb-4">
                <div>
                    <p className="text-xs font-semibold tracking-wider text-sky-400 uppercase">
                        Governed Capability Registry
                    </p>
                    <h2 className="text-lg font-semibold text-white">
                        Kristi Capability Catalog
                    </h2>
                </div>
                <span
                    aria-live="polite"
                    className="rounded-full border border-slate-700 bg-slate-900 px-3 py-1 text-xs font-medium text-slate-200"
                >
                    Passkey Gated: {gatedCount}
                </span>
            </header>

            <ul className="space-y-3">
                {entries.map((entry) => (
                    <li
                        className="rounded-xl border border-slate-800 bg-slate-900/70 p-4"
                        key={entry.capabilityKey}
                    >
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <p className="text-sm font-semibold text-white">
                                    {entry.label}
                                </p>
                                <p className="text-xs text-slate-400">
                                    {entry.capabilityKey} · Tier{' '}
                                    {entry.riskTier}
                                </p>
                            </div>
                            <span className="rounded-full border border-slate-700 px-2.5 py-0.5 text-xs text-slate-200 uppercase">
                                {entry.enabled ? 'Enabled' : 'Disabled'}
                            </span>
                        </div>

                        {onSelectCapability && (
                            <button
                                className="mt-3 min-h-11 rounded-xl border border-sky-400/50 bg-sky-500/15 px-4 py-2 text-xs font-medium text-sky-100 transition hover:bg-sky-500/25 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sky-400"
                                onClick={() =>
                                    onSelectCapability(entry.capabilityKey)
                                }
                                type="button"
                            >
                                Inspect Policy
                            </button>
                        )}
                    </li>
                ))}
            </ul>
        </section>
    );
}
