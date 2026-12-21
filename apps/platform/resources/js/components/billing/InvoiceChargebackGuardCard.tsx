export interface InvoiceChargebackGuardProps {
    readonly gatewayLabel: string;
    readonly rateBps: number;
    readonly maxRateBps: number;
}

export function InvoiceChargebackGuardCard(props: InvoiceChargebackGuardProps) {
    const status =
        props.rateBps <= props.maxRateBps
            ? 'CHARGEBACK_RATE_LOW'
            : 'CHARGEBACK_RATE_HIGH';

    return (
        <section
            aria-label="Invoice chargeback guard"
            className="rounded-xl border border-slate-200 bg-white p-4"
        >
            <h3 className="text-sm font-semibold text-slate-900">
                Invoice Chargeback Guard
            </h3>
            <p className="mt-1 text-xs text-slate-600">{props.gatewayLabel}</p>
            <p className="mt-2 text-xs text-slate-500">
                Rate: {props.rateBps} bps
            </p>
            <p className="mt-1 text-xs font-medium text-slate-700">{status}</p>
        </section>
    );
}
