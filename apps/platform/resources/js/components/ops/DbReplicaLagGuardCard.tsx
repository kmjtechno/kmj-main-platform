export interface DbReplicaLagGuardProps {
    lagSeconds: number;
    maxLagSeconds: number;
}

export function DbReplicaLagGuardCard({
    lagSeconds,
    maxLagSeconds,
}: DbReplicaLagGuardProps) {
    const nominal = lagSeconds <= maxLagSeconds;
    const status = nominal ? 'REPLICA_LAG_NOMINAL' : 'REPLICA_LAG_HIGH';

    return (
        <section aria-label="DB Replica Lag Guard">
            <h3>DB Replica Lag Guard</h3>
            <p>Status: {status}</p>
            <p>Lag: {lagSeconds} s</p>
            <p>Limit: {maxLagSeconds} s</p>
        </section>
    );
}
