export interface KristiOpsRunbookSlaProps {
    readonly runbookLabel: string;
    readonly ageDays: number;
    readonly maxAgeDays: number;
}

export function KristiOpsRunbookSlaCard(props: KristiOpsRunbookSlaProps) {
    const status =
        props.ageDays <= props.maxAgeDays ? 'RUNBOOK_CURRENT' : 'RUNBOOK_STALE';

    return (
        <section
            aria-label="Kristi ops runbook SLA"
            className="rounded-xl border border-slate-200 bg-white p-4"
        >
            <h3 className="text-sm font-semibold text-slate-900">
                Kristi Ops Runbook SLA
            </h3>
            <p className="mt-1 text-xs text-slate-600">{props.runbookLabel}</p>
            <p className="mt-2 text-xs text-slate-500">
                Age: {props.ageDays} days
            </p>
            <p className="mt-1 text-xs font-medium text-slate-700">{status}</p>
        </section>
    );
}
