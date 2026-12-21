export interface InvoiceCurrencyLockProps {
    invoiceCode: string;
    currencyCode: string;
    rateLocked: boolean;
}

export function InvoiceCurrencyLockCard({
    invoiceCode,
    currencyCode,
    rateLocked,
}: InvoiceCurrencyLockProps) {
    const valid = rateLocked && currencyCode.trim().length === 3;
    const statusCode = valid ? 'CURRENCY_LOCKED' : 'CURRENCY_UNVERIFIED';

    return (
        <section aria-label="Invoice currency lock" data-status={statusCode}>
            <h3>Invoice Currency Lock</h3>
            <p>Invoice: {invoiceCode}</p>
            <p>Currency: {currencyCode}</p>
            <p>Status: {statusCode}</p>
        </section>
    );
}
