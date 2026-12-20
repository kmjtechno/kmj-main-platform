export interface InvoiceRefundCapGuardProps {
    invoiceId: string;
    refundMinorUnits: number;
    maxRefundMinorUnits: number;
}

export function InvoiceRefundCapGuardCard({
    invoiceId,
    refundMinorUnits,
    maxRefundMinorUnits,
}: InvoiceRefundCapGuardProps) {
    const allowed =
        refundMinorUnits >= 0 && refundMinorUnits <= maxRefundMinorUnits;
    const statusCode = allowed ? 'REFUND_WITHIN_CAP' : 'REFUND_OVER_CAP';

    return (
        <section aria-label="Invoice refund cap" data-status={statusCode}>
            <h3>Invoice Refund Cap Guard</h3>
            <p>Invoice: {invoiceId}</p>
            <p>Refund: {refundMinorUnits}</p>
            <p>Status: {statusCode}</p>
        </section>
    );
}
