export interface QueueRetryBackoffProps {
    baseDelaySec: number;
    maxRetries: number;
}

export function QueueRetryBackoffCard({
    baseDelaySec,
    maxRetries,
}: QueueRetryBackoffProps) {
    const valid = baseDelaySec >= 5 && maxRetries >= 3;
    const status = valid ? 'BACKOFF_POLICY_VALID' : 'BACKOFF_POLICY_WEAK';

    return (
        <section aria-label="Queue Retry Backoff">
            <h3>Queue Retry Backoff</h3>
            <p>Status: {status}</p>
            <p>Base delay: {baseDelaySec} s</p>
            <p>Max retries: {maxRetries}</p>
        </section>
    );
}
