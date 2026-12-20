export interface InvoiceCreditNoteGuardProps {
    invoiceNumber: string;
    invoiceMinorUnits: number;
    creditMinorUnits: number;
}

export function InvoiceCreditNoteGuardCard({
    invoiceNumber,
    invoiceMinorUnits,
    creditMinorUnits,
}: InvoiceCreditNoteGuardProps) {
    const valid =
        creditMinorUnits >= 0 && creditMinorUnits <= invoiceMinorUnits;
    const statusCode = valid
        ? 'CREDIT_NOTE_VALID'
        : 'CREDIT_NOTE_EXCEEDS_INVOICE';

    return (
        <section aria-label="Invoice credit note" data-status={statusCode}>
            <h3>Invoice Credit Note Guard</h3>
            <p>Invoice: {invoiceNumber}</p>
            <p>Credit: {creditMinorUnits}</p>
            <p>Status: {statusCode}</p>
        </section>
    );
}
