export interface FdLimitGuardProps {
    readonly procLabel: string;
    readonly usedPercent: number;
    readonly maxPercent: number;
}

export function FdLimitGuardCard(props: FdLimitGuardProps) {
    const status =
        props.usedPercent <= props.maxPercent
            ? 'FD_USAGE_SAFE'
            : 'FD_LIMIT_NEAR';

    return (
        <section
            aria-label="FD limit guard"
            className="rounded-xl border border-slate-200 bg-white p-4"
        >
            <h3 className="text-sm font-semibold text-slate-900">
                FD Limit Guard
            </h3>
            <p className="mt-1 text-xs text-slate-600">{props.procLabel}</p>
            <p className="mt-2 text-xs text-slate-500">
                Open FDs: {props.usedPercent}%
            </p>
            <p className="mt-1 text-xs font-medium text-slate-700">{status}</p>
        </section>
    );
}
