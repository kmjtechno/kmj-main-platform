export interface KristiApprovalQueueProps {
    pendingApprovals: number;
    urgentApprovals: number;
    lastSyncedLabel: string;
}

export function KristiApprovalQueueCounter({
    pendingApprovals,
    urgentApprovals,
    lastSyncedLabel,
}: KristiApprovalQueueProps) {
    const hasPending = pendingApprovals > 0 || urgentApprovals > 0;
    const statusCode = hasPending
        ? 'PENDING_OWNER_APPROVALS'
        : 'APPROVAL_QUEUE_CLEAR';

    return (
        <section aria-label="Kristi approval queue" data-status={statusCode}>
            <h3>Kristi Approval Queue</h3>
            <p>Pending: {pendingApprovals}</p>
            <p>Urgent: {urgentApprovals}</p>
            <p>Synced: {lastSyncedLabel}</p>
            <p>Status: {statusCode}</p>
        </section>
    );
}
