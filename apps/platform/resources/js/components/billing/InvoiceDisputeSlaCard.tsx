export interface InvoiceDisputeSlaProps {
    openHours: number;
    slaHours: number;
}

export function InvoiceDisputeSlaCard({
    openHours,
    slaHours,
}: InvoiceDisputeSlaProps) {
    const onTrack = openHours <= slaHours;
    const status = onTrack ? 'DISPUTE_SLA_HEALTHY' : 'DISPUTE_SLA_AT_RISK';

    return (
        <section aria-label="Invoice Dispute SLA">
            <h3>Invoice Dispute SLA</h3>
            <p>Status: {status}</p>
            <p>Open hours: {openHours}</p>
            <p>SLA limit: {slaHours}</p>
        </section>
    );
}
