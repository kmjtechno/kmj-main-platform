export interface ReleaseBundleBudgetProps {
    readonly bundleLabel: string;
    readonly sizeKb: number;
    readonly budgetKb: number;
}

export function ReleaseBundleBudgetCard(props: ReleaseBundleBudgetProps) {
    const status =
        props.sizeKb <= props.budgetKb
            ? 'BUNDLE_WITHIN_BUDGET'
            : 'BUNDLE_OVER_BUDGET';

    return (
        <section
            aria-label="Release bundle budget"
            className="rounded-xl border border-slate-200 bg-white p-4"
        >
            <h3 className="text-sm font-semibold text-slate-900">
                Release Bundle Budget
            </h3>
            <p className="mt-1 text-xs text-slate-600">{props.bundleLabel}</p>
            <p className="mt-2 text-xs text-slate-500">
                Bundle: {props.sizeKb} KB
            </p>
            <p className="mt-1 text-xs font-medium text-slate-700">{status}</p>
        </section>
    );
}
