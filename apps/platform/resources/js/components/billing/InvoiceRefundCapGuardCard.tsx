export interface InvoiceRefundCapGuardProps {
    readonly planLabel: string;
    readonly refundPct: number;
    readonly capPct: number;
}

export function InvoiceRefundCapGuardCard(props: InvoiceRefundCapGuardProps) {
    const status =
        props.refundPct <= props.capPct
            ? 'REFUND_WITHIN_CAP'
            : 'REFUND_OVER_CAP';

    return (
        <section
            aria-label="Invoice refund cap guard"
            className="rounded-xl border border-slate-200 bg-white p-4"
        >
            <h3 className="text-sm font-semibold text-slate-900">
                Invoice Refund Cap Guard
            </h3>
            <p className="mt-1 text-xs text-slate-600">{props.planLabel}</p>
            <p className="mt-2 text-xs text-slate-500">
                Refunds: {props.refundPct}%
            </p>
            <p className="mt-1 text-xs font-medium text-slate-700">{status}</p>
        </section>
    );
}
