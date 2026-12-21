export interface MailRelayQueueGuardProps {
    relayHost: string;
    deferredCount: number;
    activeCount: number;
}

export function MailRelayQueueGuardCard({
    relayHost,
    deferredCount,
    activeCount,
}: MailRelayQueueGuardProps) {
    const hasBacklog = deferredCount > 0 || activeCount > 25;
    const statusCode = hasBacklog
        ? 'MAIL_RELAY_QUEUE_BACKLOG'
        : 'MAIL_RELAY_QUEUE_CLEAR';

    return (
        <section aria-label="Mail relay queue guard" data-status={statusCode}>
            <h3>Mail Relay Queue Guard</h3>
            <p>Relay: {relayHost}</p>
            <p>Deferred: {deferredCount}</p>
            <p>Status: {statusCode}</p>
        </section>
    );
}
