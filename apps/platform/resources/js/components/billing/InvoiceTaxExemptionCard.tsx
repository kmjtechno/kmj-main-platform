export interface InvoiceTaxExemptionProps {
    certificateId: string;
    jurisdiction: string;
    verified: boolean;
}

export function InvoiceTaxExemptionCard({
    certificateId,
    jurisdiction,
    verified,
}: InvoiceTaxExemptionProps) {
    const status = verified
        ? 'TAX_EXEMPTION_VERIFIED'
        : 'TAX_EXEMPTION_PENDING';

    return (
        <section aria-label="Invoice Tax Exemption">
            <h3>Invoice Tax Exemption</h3>
            <p>Status: {status}</p>
            <p>Certificate: {certificateId}</p>
            <p>Jurisdiction: {jurisdiction}</p>
        </section>
    );
}
