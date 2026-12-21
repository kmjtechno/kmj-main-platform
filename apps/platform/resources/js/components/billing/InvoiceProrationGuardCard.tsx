export interface InvoiceProrationGuardProps {
    expectedCents: number;
    billedCents: number;
}

export function InvoiceProrationGuardCard({
    expectedCents,
    billedCents,
}: InvoiceProrationGuardProps) {
    const balanced = expectedCents === billedCents;
    const status = balanced ? 'PRORATION_BALANCED' : 'PRORATION_DRIFT';

    return (
        <section aria-label="Invoice Proration Guard">
            <h3>Invoice Proration Guard</h3>
            <p>Status: {status}</p>
            <p>Expected: {expectedCents} cents</p>
            <p>Billed: {billedCents} cents</p>
        </section>
    );
}
