export interface InvoiceLateFeeCapProps {
    lateFeePercent: number;
    maxFeePercent: number;
}

export function InvoiceLateFeeCapCard({
    lateFeePercent,
    maxFeePercent,
}: InvoiceLateFeeCapProps) {
    const withinCap = lateFeePercent <= maxFeePercent;
    const status = withinCap ? 'LATE_FEE_WITHIN_CAP' : 'LATE_FEE_CAPPED';

    return (
        <section aria-label="Invoice Late Fee Cap">
            <h3>Invoice Late Fee Cap</h3>
            <p>Status: {status}</p>
            <p>Late fee: {lateFeePercent}%</p>
            <p>Cap limit: {maxFeePercent}%</p>
        </section>
    );
}
