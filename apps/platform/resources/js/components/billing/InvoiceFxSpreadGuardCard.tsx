export interface InvoiceFxSpreadGuardProps {
    readonly currencyPair: string;
    readonly spreadBps: number;
    readonly maxSpreadBps: number;
}

export function InvoiceFxSpreadGuardCard(props: InvoiceFxSpreadGuardProps) {
    const status =
        props.spreadBps <= props.maxSpreadBps
            ? 'FX_SPREAD_NOMINAL'
            : 'FX_SPREAD_WIDE';

    return (
        <section
            aria-label="Invoice FX spread guard"
            className="rounded-xl border border-slate-200 bg-white p-4"
        >
            <h3 className="text-sm font-semibold text-slate-900">
                Invoice FX Spread Guard
            </h3>
            <p className="mt-1 text-xs text-slate-600">{props.currencyPair}</p>
            <p className="mt-2 text-xs text-slate-500">
                Spread: {props.spreadBps} bps
            </p>
            <p className="mt-1 text-xs font-medium text-slate-700">{status}</p>
        </section>
    );
}
