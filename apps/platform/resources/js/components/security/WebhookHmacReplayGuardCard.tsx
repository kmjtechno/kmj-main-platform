export interface WebhookHmacReplayGuardProps {
    providerName: string;
    skewSeconds: number;
    maxSkewSeconds: number;
}

export function WebhookHmacReplayGuardCard({
    providerName,
    skewSeconds,
    maxSkewSeconds,
}: WebhookHmacReplayGuardProps) {
    const valid = Math.abs(skewSeconds) <= maxSkewSeconds;
    const statusCode = valid ? 'REPLAY_WINDOW_VALID' : 'REPLAY_WINDOW_EXPIRED';

    return (
        <section aria-label="Webhook replay guard" data-status={statusCode}>
            <h3>Webhook HMAC Replay Guard</h3>
            <p>Provider: {providerName}</p>
            <p>Skew: {skewSeconds}s</p>
            <p>Status: {statusCode}</p>
        </section>
    );
}
