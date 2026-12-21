export interface InvoiceTaxJurisdictionProps {
    countryCode: string;
    taxRateBps: number;
}

export function InvoiceTaxJurisdictionCard({
    countryCode,
    taxRateBps,
}: InvoiceTaxJurisdictionProps) {
    const mapped = countryCode.length === 2 && taxRateBps >= 0;
    const status = mapped ? 'JURISDICTION_MAPPED' : 'JURISDICTION_MISSING';

    return (
        <section aria-label="Invoice Tax Jurisdiction">
            <h3>Invoice Tax Jurisdiction</h3>
            <p>Status: {status}</p>
            <p>Country: {countryCode}</p>
            <p>Rate: {taxRateBps} bps</p>
        </section>
    );
}
