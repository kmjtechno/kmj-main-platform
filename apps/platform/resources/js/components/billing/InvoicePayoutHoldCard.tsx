export interface InvoicePayoutHoldProps {
    holdActive: boolean;
    holdReason: string;
}

export function InvoicePayoutHoldCard({
    holdActive,
    holdReason,
}: InvoicePayoutHoldProps) {
    const status = holdActive ? 'PAYOUT_HELD' : 'PAYOUT_RELEASED';

    return (
        <section aria-label="Invoice Payout Hold">
            <h3>Invoice Payout Hold</h3>
            <p>Status: {status}</p>
            <p>Reason: {holdReason}</p>
        </section>
    );
}
