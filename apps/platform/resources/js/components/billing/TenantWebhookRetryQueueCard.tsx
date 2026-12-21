export interface TenantWebhookRetryQueueProps {
    tenantSlug: string;
    pendingCount: number;
    deadLetterCount: number;
}

export function TenantWebhookRetryQueueCard({
    tenantSlug,
    pendingCount,
    deadLetterCount,
}: TenantWebhookRetryQueueProps) {
    const hasBacklog = pendingCount > 0 || deadLetterCount > 0;
    const statusCode = hasBacklog
        ? 'WEBHOOK_RETRY_QUEUE_BACKLOG'
        : 'WEBHOOK_RETRY_QUEUE_CLEAR';

    return (
        <section aria-label="Webhook retry queue" data-status={statusCode}>
            <h3>Tenant Webhook Retry Queue</h3>
            <p>Tenant: {tenantSlug}</p>
            <p>Pending: {pendingCount}</p>
            <p>Dead-letter: {deadLetterCount}</p>
            <p>Status: {statusCode}</p>
        </section>
    );
}
