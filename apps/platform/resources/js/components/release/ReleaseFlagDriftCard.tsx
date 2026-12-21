export interface ReleaseFlagDriftProps {
    readonly envLabel: string;
    readonly mismatchCount: number;
}

export function ReleaseFlagDriftCard(props: ReleaseFlagDriftProps) {
    const status =
        props.mismatchCount === 0 ? 'FLAGS_IN_SYNC' : 'FLAGS_DRIFTED';

    return (
        <section
            aria-label="Release flag drift"
            className="rounded-xl border border-slate-200 bg-white p-4"
        >
            <h3 className="text-sm font-semibold text-slate-900">
                Release Flag Drift
            </h3>
            <p className="mt-1 text-xs text-slate-600">{props.envLabel}</p>
            <p className="mt-2 text-xs text-slate-500">
                Drifted: {props.mismatchCount}
            </p>
            <p className="mt-1 text-xs font-medium text-slate-700">{status}</p>
        </section>
    );
}
