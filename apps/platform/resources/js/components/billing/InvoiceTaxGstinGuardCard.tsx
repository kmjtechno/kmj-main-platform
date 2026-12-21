export interface InvoiceTaxGstinGuardProps {
    gstinNumber: string;
    taxVerified: boolean;
    stateCode: string;
}

export function InvoiceTaxGstinGuardCard({
    gstinNumber,
    taxVerified,
    stateCode,
}: InvoiceTaxGstinGuardProps) {
    const valid = taxVerified && gstinNumber.trim().length === 15;
    const statusCode = valid ? 'GSTIN_TAX_VERIFIED' : 'GSTIN_TAX_PENDING';

    return (
        <section aria-label="Invoice GSTIN guard" data-status={statusCode}>
            <h3>Invoice Tax GSTIN Guard</h3>
            <p>GSTIN: {gstinNumber}</p>
            <p>State Code: {stateCode}</p>
            <p>Status: {statusCode}</p>
        </section>
    );
}
