export interface KristiOpsHealthProps {
    clusterName: string;
    healthyServices: number;
    totalServices: number;
}

export function KristiOpsHealthCard({
    clusterName,
    healthyServices,
    totalServices,
}: KristiOpsHealthProps) {
    const allHealthy = totalServices > 0 && healthyServices >= totalServices;
    const statusCode = allHealthy ? 'OPS_HEALTH_GREEN' : 'OPS_HEALTH_DEGRADED';

    return (
        <section aria-label="Kristi ops health" data-status={statusCode}>
            <h3>Kristi Ops Health</h3>
            <p>Cluster: {clusterName}</p>
            <p>Healthy: {healthyServices}</p>
            <p>Status: {statusCode}</p>
        </section>
    );
}
