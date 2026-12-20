type ProviderHealthState = 'healthy' | 'degraded' | 'offline';

export interface ModelFabricProviderHealthRow {
    providerKey: string;
    displayName: string;
    state: ProviderHealthState;
    latencyMs: number;
    zeroCostAttested: boolean;
}

export interface ModelFabricProviderHealthMatrixProps {
    rows: ModelFabricProviderHealthRow[];
    onRunProbe?: () => void;
}

export function hasHealthyFreeProvider(
    rows: ModelFabricProviderHealthRow[],
): boolean {
    return rows.some(
        (row) => row.state === 'healthy' && row.zeroCostAttested,
    );
}

export function ModelFabricProviderHealthMatrix({
    rows,
    onRunProbe,
}: ModelFabricProviderHealthMatrixProps) {
    const healthy = hasHealthyFreeProvider(rows);

    return (
        <section
            aria-label="ModelFabric Provider Health Matrix"
            className="space-y-5 rounded-2xl border border-slate-800 bg-slate-950/90 p-6 text-slate-100"
            role="region"
        >
            <header className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-800 pb-4">
                <div>
                    <p className="text-xs font-semibold tracking-wider text-cyan-400 uppercase">
                        Zero-Cost Health Telemetry
                    </p>
                    <h2 className="text-lg font-semibold text-white">
                        Provider Health Matrix
                    </h2>
                </div>
                <span
                    aria-live="polite"
                    className="rounded-full border border-slate-700 bg-slate-900 px-3 py-1 text-xs font-medium text-slate-200"
                >
                    {healthy
                        ? 'HEALTHY_FREE_PROVIDER_READY'
                        : 'NO_HEALTHY_FREE_PROVIDER'}
                </span>
            </header>

            <ul className="space-y-3">
                {rows.map((row) => (
                    <li
                        className="rounded-xl border border-slate-800 bg-slate-900/70 p-4"
                        key={row.providerKey}
                    >
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <p className="text-sm font-semibold text-white">
                                {row.displayName}
                            </p>
                            <span className="text-xs text-slate-300 uppercase">
                                {row.state} · {row.latencyMs}ms
                            </span>
                        </div>
                    </li>
                ))}
            </ul>

            {onRunProbe && (
                <button
                    className="min-h-11 rounded-xl border border-cyan-400/50 bg-cyan-500/15 px-4 py-2 text-xs font-medium text-cyan-100 transition hover:bg-cyan-500/25 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-cyan-400"
                    onClick={onRunProbe}
                    type="button"
                >
                    Run Health Probe
                </button>
            )}
        </section>
    );
}
