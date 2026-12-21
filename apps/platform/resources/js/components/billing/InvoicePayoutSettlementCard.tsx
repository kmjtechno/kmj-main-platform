export interface InvoicePayoutSettlementProps {
    batchCode: string;
    settledMinorUnits: number;
    pendingMinorUnits: number;
}

export function InvoicePayoutSettlementCard({
    batchCode,
    settledMinorUnits,
    pendingMinorUnits,
}: InvoicePayoutSettlementProps) {
    const settled = pendingMinorUnits === 0 && settledMinorUnits > 0;
    const statusCode = settled ? 'PAYOUT_SETTLED' : 'PAYOUT_PENDING';

    return (
        <section aria-label="Payout settlement" data-status={statusCode}>
            <h3>Invoice Payout Settlement</h3>
            <p>Batch: {batchCode}</p>
            <p>Pending: {pendingMinorUnits}</p>
            <p>Status: {statusCode}</p>
        </section>
    );
}
