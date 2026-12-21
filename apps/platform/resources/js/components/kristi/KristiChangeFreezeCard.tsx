export interface KristiChangeFreezeProps {
    readonly envLabel: string;
    readonly activeFreezes: number;
}

export function KristiChangeFreezeCard(props: KristiChangeFreezeProps) {
    const status =
        props.activeFreezes === 0
            ? 'CHANGE_WINDOW_OPEN'
            : 'CHANGE_FREEZE_ACTIVE';

    return (
        <section
            aria-label="Kristi change freeze"
            className="rounded-xl border border-slate-200 bg-white p-4"
        >
            <h3 className="text-sm font-semibold text-slate-900">
                Kristi Change Freeze
            </h3>
            <p className="mt-1 text-xs text-slate-600">{props.envLabel}</p>
            <p className="mt-2 text-xs text-slate-500">
                Freezes: {props.activeFreezes}
            </p>
            <p className="mt-1 text-xs font-medium text-slate-700">{status}</p>
        </section>
    );
}
