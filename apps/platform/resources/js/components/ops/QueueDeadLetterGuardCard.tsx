export interface QueueDeadLetterGuardProps {
    queueName: string;
    failedJobsCount: number;
}

export function QueueDeadLetterGuardCard({
    queueName,
    failedJobsCount,
}: QueueDeadLetterGuardProps) {
    const statusCode =
        failedJobsCount === 0 ? 'DLQ_EMPTY' : 'DLQ_ACTION_REQUIRED';

    return (
        <section aria-label="Queue dead letter guard" data-status={statusCode}>
            <h3>Queue Dead Letter Guard</h3>
            <p>Queue: {queueName}</p>
            <p>Failed Jobs: {failedJobsCount}</p>
            <p>Status: {statusCode}</p>
        </section>
    );
}
