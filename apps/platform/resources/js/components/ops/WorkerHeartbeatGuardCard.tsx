export interface WorkerHeartbeatGuardProps {
    workerName: string;
    ageSeconds: number;
    maxAgeSeconds: number;
}

export function WorkerHeartbeatGuardCard({
    workerName,
    ageSeconds,
    maxAgeSeconds,
}: WorkerHeartbeatGuardProps) {
    const live = ageSeconds >= 0 && ageSeconds <= maxAgeSeconds;
    const statusCode = live
        ? 'WORKER_HEARTBEAT_LIVE'
        : 'WORKER_HEARTBEAT_STALE';

    return (
        <section aria-label="Worker heartbeat guard" data-status={statusCode}>
            <h3>Worker Heartbeat Guard</h3>
            <p>Worker: {workerName}</p>
            <p>Heartbeat Age: {ageSeconds}s</p>
            <p>Status: {statusCode}</p>
        </section>
    );
}
