export interface KristiPostmortemSlaProps {
    readonly incidentId: string;
    readonly elapsedHours: number;
    readonly slaHours: number;
}

export function KristiPostmortemSlaCard(props: KristiPostmortemSlaProps) {
    const status =
        props.elapsedHours <= props.slaHours
            ? 'POSTMORTEM_ON_TIME'
            : 'POSTMORTEM_OVERDUE';

    return (
        <section
            aria-label="Kristi postmortem SLA"
            className="rounded-xl border border-slate-200 bg-white p-4"
        >
            <h3 className="text-sm font-semibold text-slate-900">
                Kristi Postmortem SLA
            </h3>
            <p className="mt-1 text-xs text-slate-600">{props.incidentId}</p>
            <p className="mt-2 text-xs text-slate-500">
                Elapsed: {props.elapsedHours}h
            </p>
            <p className="mt-1 text-xs font-medium text-slate-700">{status}</p>
        </section>
    );
}
