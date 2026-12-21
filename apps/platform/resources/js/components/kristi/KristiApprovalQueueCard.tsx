export interface KristiApprovalQueueProps {
    pendingCount: number;
    maxQueueDepth: number;
}

export function KristiApprovalQueueCard({
    pendingCount,
    maxQueueDepth,
}: KristiApprovalQueueProps) {
    const clear = pendingCount <= maxQueueDepth;
    const status = clear ? 'APPROVAL_QUEUE_CLEAR' : 'APPROVAL_BACKLOG';

    return (
        <section aria-label="Kristi Approval Queue">
            <h3>Kristi Approval Queue</h3>
            <p>Status: {status}</p>
            <p>Pending: {pendingCount}</p>
            <p>Max depth: {maxQueueDepth}</p>
        </section>
    );
}
