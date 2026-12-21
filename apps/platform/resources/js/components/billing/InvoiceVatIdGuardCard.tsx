export interface InvoiceVatIdGuardProps {
    readonly regionLabel: string;
    readonly unverifiedCount: number;
}

export function InvoiceVatIdGuardCard(props: InvoiceVatIdGuardProps) {
    const status =
        props.unverifiedCount === 0 ? 'VAT_ID_VERIFIED' : 'VAT_ID_UNVERIFIED';

    return (
        <section
            aria-label="Invoice VAT ID guard"
            className="rounded-xl border border-slate-200 bg-white p-4"
        >
            <h3 className="text-sm font-semibold text-slate-900">
                Invoice VAT ID Guard
            </h3>
            <p className="mt-1 text-xs text-slate-600">{props.regionLabel}</p>
            <p className="mt-2 text-xs text-slate-500">
                Unverified: {props.unverifiedCount}
            </p>
            <p className="mt-1 text-xs font-medium text-slate-700">{status}</p>
        </section>
    );
}
