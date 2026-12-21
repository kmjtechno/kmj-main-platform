export interface ReleaseEnvParityGuardProps {
    readonly stageLabel: string;
    readonly driftCount: number;
}

export function ReleaseEnvParityGuardCard(props: ReleaseEnvParityGuardProps) {
    const status =
        props.driftCount === 0 ? 'ENV_PARITY_OK' : 'ENV_PARITY_DRIFT';

    return (
        <section
            aria-label="Release env parity guard"
            className="rounded-xl border border-slate-200 bg-white p-4"
        >
            <h3 className="text-sm font-semibold text-slate-900">
                Release Env Parity Guard
            </h3>
            <p className="mt-1 text-xs text-slate-600">{props.stageLabel}</p>
            <p className="mt-2 text-xs text-slate-500">
                Drifts: {props.driftCount}
            </p>
            <p className="mt-1 text-xs font-medium text-slate-700">{status}</p>
        </section>
    );
}
