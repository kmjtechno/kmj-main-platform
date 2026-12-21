export interface DatabaseReplicaLagGuardProps {
    replicaName: string;
    lagSeconds: number;
    maxLagSeconds: number;
}

export function DatabaseReplicaLagGuardCard({
    replicaName,
    lagSeconds,
    maxLagSeconds,
}: DatabaseReplicaLagGuardProps) {
    const healthy = lagSeconds >= 0 && lagSeconds <= maxLagSeconds;
    const statusCode = healthy ? 'REPLICA_LAG_HEALTHY' : 'REPLICA_LAG_HIGH';

    return (
        <section aria-label="Database replica lag" data-status={statusCode}>
            <h3>Database Replica Lag Guard</h3>
            <p>Replica: {replicaName}</p>
            <p>Lag: {lagSeconds}s</p>
            <p>Status: {statusCode}</p>
        </section>
    );
}
