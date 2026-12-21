export interface KristiOncallHandoffProps {
    readonly shiftLabel: string;
    readonly pendingCount: number;
}

export function KristiOncallHandoffCard(props: KristiOncallHandoffProps) {
    const status =
        props.pendingCount === 0 ? 'HANDOFF_ACKED' : 'HANDOFF_PENDING';

    return (
        <section
            aria-label="Kristi on-call handoff"
            className="rounded-xl border border-slate-200 bg-white p-4"
        >
            <h3 className="text-sm font-semibold text-slate-900">
                Kristi On-Call Handoff
            </h3>
            <p className="mt-1 text-xs text-slate-600">{props.shiftLabel}</p>
            <p className="mt-2 text-xs text-slate-500">
                Pending: {props.pendingCount}
            </p>
            <p className="mt-1 text-xs font-medium text-slate-700">{status}</p>
        </section>
    );
}
