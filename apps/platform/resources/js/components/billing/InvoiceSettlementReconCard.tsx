export interface InvoiceSettlementReconProps {
    ledgerTotalCents: number;
    bankTotalCents: number;
}

export function InvoiceSettlementReconCard({
    ledgerTotalCents,
    bankTotalCents,
}: InvoiceSettlementReconProps) {
    const matched = ledgerTotalCents === bankTotalCents;
    const status = matched ? 'SETTLEMENT_RECONCILED' : 'SETTLEMENT_UNMATCHED';

    return (
        <section aria-label="Invoice Settlement Recon">
            <h3>Invoice Settlement Recon</h3>
            <p>Status: {status}</p>
            <p>Ledger: {ledgerTotalCents} cents</p>
            <p>Bank: {bankTotalCents} cents</p>
        </section>
    );
}
