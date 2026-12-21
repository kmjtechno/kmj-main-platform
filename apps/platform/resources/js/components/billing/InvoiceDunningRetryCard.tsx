export interface InvoiceDunningRetryProps {
    attemptCount: number;
    maxAttempts: number;
}

export function InvoiceDunningRetryCard({
    attemptCount,
    maxAttempts,
}: InvoiceDunningRetryProps) {
    const canRetry = attemptCount < maxAttempts;
    const status = canRetry ? 'DUNNING_RETRY_READY' : 'DUNNING_EXHAUSTED';

    return (
        <section aria-label="Invoice Dunning Retry">
            <h3>Invoice Dunning Retry</h3>
            <p>Status: {status}</p>
            <p>Attempts: {attemptCount}</p>
            <p>Max attempts: {maxAttempts}</p>
        </section>
    );
}
