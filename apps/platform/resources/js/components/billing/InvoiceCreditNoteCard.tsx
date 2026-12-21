export interface InvoiceCreditNoteProps {
    readonly ledgerLabel: string;
    readonly mismatchCount: number;
}

export function InvoiceCreditNoteCard(props: InvoiceCreditNoteProps) {
    const status =
        props.mismatchCount === 0
            ? 'CREDIT_NOTES_BALANCED'
            : 'CREDIT_NOTE_MISMATCH';

    return (
        <section
            aria-label="Invoice credit note guard"
            className="rounded-xl border border-slate-200 bg-white p-4"
        >
            <h3 className="text-sm font-semibold text-slate-900">
                Invoice Credit Note Guard
            </h3>
            <p className="mt-1 text-xs text-slate-600">{props.ledgerLabel}</p>
            <p className="mt-2 text-xs text-slate-500">
                Mismatches: {props.mismatchCount}
            </p>
            <p className="mt-1 text-xs font-medium text-slate-700">{status}</p>
        </section>
    );
}
