export interface InvoiceChargebackGuardProps {
    chargebackBps: number;
    maxChargebackBps: number;
}

export function InvoiceChargebackGuardCard({
    chargebackBps,
    maxChargebackBps,
}: InvoiceChargebackGuardProps) {
    const safe = chargebackBps <= maxChargebackBps;
    const status = safe ? 'CHARGEBACK_RATE_SAFE' : 'CHARGEBACK_RATE_HIGH';

    return (
        <section aria-label="Invoice Chargeback Guard">
            <h3>Invoice Chargeback Guard</h3>
            <p>Status: {status}</p>
            <p>Rate: {chargebackBps} bps</p>
            <p>Limit: {maxChargebackBps} bps</p>
        </section>
    );
}
